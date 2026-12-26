import { AxiosError, AxiosHeaders } from 'axios'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '../src/i18n'
import * as customersApi from '../src/services/customers'
import * as ordersApi from '../src/services/orders'
import * as productsApi from '../src/services/products'
import { useAuthStore } from '../src/stores/auth'
import { normalizeDigits } from '../src/utils/formatters'
import { parseStrictPositiveInt } from '../src/utils/productForm'
import OrderCreateView from '../src/views/OrderCreateView.vue'

const replaceMock = vi.fn()

vi.mock('vue-router', async () => {
  const actual = await vi.importActual<typeof import('vue-router')>('vue-router')
  return {
    ...actual,
    useRouter: () => ({ replace: replaceMock }),
  }
})

vi.mock('../src/services/customers', () => ({
  searchCustomers: vi.fn(),
}))

vi.mock('../src/services/products', () => ({
  searchActiveProducts: vi.fn(),
}))

vi.mock('../src/services/orders', () => ({
  createOrder: vi.fn(),
  parseOrderText: vi.fn(),
}))

describe('Order form normalization and validation', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.clearAllMocks()

    const authStore = useAuthStore()
    authStore.token = 'valid-token'
    authStore.user = {
      id: 1,
      name: 'Admin',
      email: 'admin@example.com',
      shop: { id: 1, name: 'Test Shop' },
    }

    vi.mocked(customersApi.searchCustomers).mockResolvedValue({
      data: [{ id: 10, name: 'Customer A', phone: '09120000001' }],
      links: { first: null, last: null, prev: null, next: null },
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
    })

    vi.mocked(productsApi.searchActiveProducts).mockResolvedValue({
      data: [
        { id: 1, name: 'Prod 1', sku: 'P1', price: 10000, description: null, is_active: true, created_at: '', updated_at: '', deleted_at: null },
        { id: 2, name: 'Prod 2', sku: 'P2', price: 20000, description: null, is_active: true, created_at: '', updated_at: '', deleted_at: null },
        { id: 3, name: 'Prod 3', sku: 'P3', price: 30000, description: null, is_active: true, created_at: '', updated_at: '', deleted_at: null },
      ],
      links: { first: null, last: null, prev: null, next: null },
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 3 },
    })
  })

  it('normalizes Persian and Arabic digits correctly in helpers', () => {
    expect(normalizeDigits('۱۲۳۴۵۶۷۸۹۰')).toBe('1234567890')
    expect(normalizeDigits('٠١٢٣٤٥٦٧٨٩')).toBe('0123456789')
    expect(parseStrictPositiveInt('۲۵۰۰۰')).toBe(25000)
    expect(parseStrictPositiveInt('٣٠٠')).toBe(300)
  })

  it('re-indexes item errors when removing the middle item and preserves non-item errors', async () => {
    const validation422 = new AxiosError(
      'Unprocessable',
      'ERR_BAD_REQUEST',
      undefined,
      undefined,
      {
        status: 422,
        statusText: 'Unprocessable',
        headers: new AxiosHeaders(),
        config: { headers: new AxiosHeaders() },
        data: {
          message: 'Validation error',
          errors: {
            'items.0.quantity': ['Error row 0'],
            'items.1.quantity': ['Error row 1'],
            'items.1.unit_price': ['Error price row 1'],
            'items.2.quantity': ['Error row 2'],
            notes: ['Order note error'],
          },
        },
      },
    )
    vi.mocked(ordersApi.createOrder).mockRejectedValueOnce(validation422)

    const wrapper = mount(OrderCreateView, {
      global: {
        plugins: [i18n],
        stubs: {
          DashboardLayout: { template: '<div><slot /></div>' },
          RouterLink: { template: '<a><slot /></a>' },
        },
      },
    })

    await flushPromises()

    // Select customer and add 3 products
    const customerItem = wrapper.findAll('li').find((li) => li.text().includes('Customer A'))
    await customerItem!.find('button').trigger('click')

    for (const prodName of ['Prod 1', 'Prod 2', 'Prod 3']) {
      const prodItem = wrapper.findAll('li').find((li) => li.text().includes(prodName))
      await prodItem!.find('button').trigger('click')
    }

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('Error row 0')
    expect(wrapper.text()).toContain('Error row 1')
    expect(wrapper.text()).toContain('Error price row 1')
    expect(wrapper.text()).toContain('Error row 2')
    expect(wrapper.text()).toContain('Order note error')

    // Remove the middle item (index 1: Prod 2)
    const removeButtons = wrapper
      .findAll('button')
      .filter((b) => b.text().includes(i18n.global.t('orders.create.removeItem')))
    expect(removeButtons).toHaveLength(3)
    await removeButtons[1].trigger('click')

    // Removed row errors disappear, row 0 and shifted row 2 errors + non-item error remain
    expect(wrapper.text()).toContain('Error row 0')
    expect(wrapper.text()).not.toContain('Error row 1')
    expect(wrapper.text()).not.toContain('Error price row 1')
    expect(wrapper.text()).toContain('Error row 2')
    expect(wrapper.text()).toContain('Order note error')
    expect(wrapper.find('#item-qty-3').attributes('aria-invalid')).toBe('true')
  })

  it('enforces 255-character email limit for new_customer.email and submits normalized Persian digits', async () => {
    vi.mocked(ordersApi.createOrder).mockResolvedValueOnce({
      order: {
        id: 99,
        order_number: 'ORD-000099',
        status: 'pending',
        subtotal: 20000,
        discount: 5000,
        total: 15000,
        notes: null,
        customer_id: 1,
        customer: null,
        items: [],
        status_histories: [],
        created_at: '',
        updated_at: '',
      },
    })

    const wrapper = mount(OrderCreateView, {
      global: {
        plugins: [i18n],
        stubs: {
          DashboardLayout: { template: '<div><slot /></div>' },
          RouterLink: { template: '<a><slot /></a>' },
        },
      },
    })

    await flushPromises()

    // Switch to new customer tab
    const newCustomerTab = wrapper
      .findAll('button')
      .find((b) => b.text().includes(i18n.global.t('orders.create.newCustomerTab')))
    await newCustomerTab!.trigger('click')

    await wrapper.find('#new-customer-name').setValue('علی')
    await wrapper.find('#new-customer-phone').setValue('09120000000')
    await wrapper.find('#new-customer-email').setValue(`${'a'.repeat(250)}@example.com`)

    const prodItem = wrapper.findAll('li').find((li) => li.text().includes('Prod 1'))
    await prodItem!.find('button').trigger('click')

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(ordersApi.createOrder).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain(i18n.global.t('customers.validation.emailMax'))

    // Fix email and use Persian/Arabic digits for qty & discount
    await wrapper.find('#new-customer-email').setValue('ali@example.com')
    await wrapper.find('#item-qty-1').setValue('۲')
    await wrapper.find('#order-discount').setValue('٥٠٠٠')

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(ordersApi.createOrder).toHaveBeenCalledWith(
      expect.objectContaining({
        discount: 5000,
        items: [expect.objectContaining({ product_id: 1, quantity: 2 })],
      }),
    )
  })
})
