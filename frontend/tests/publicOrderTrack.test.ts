import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '../src/i18n'
import * as ordersApi from '../src/services/orders'
import * as customersApi from '../src/services/customers'
import * as productsApi from '../src/services/products'
import { useAuthStore } from '../src/stores/auth'
import OrderCreateView from '../src/views/OrderCreateView.vue'
import OrderDetailView from '../src/views/OrderDetailView.vue'
import PublicOrderTrackView from '../src/views/PublicOrderTrackView.vue'

let mockRouteParams: Record<string, string> = {}

vi.mock('vue-router', async () => {
  const actual = await vi.importActual<typeof import('vue-router')>('vue-router')
  return {
    ...actual,
    useRoute: () => ({
      params: mockRouteParams,
      query: {},
    }),
    useRouter: () => ({
      replace: vi.fn(),
    }),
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
  getOrder: vi.fn(),
  updateOrderStatus: vi.fn(),
  updateOrderTracking: vi.fn(),
  getPublicOrder: vi.fn(),
}))

const RouterLinkStub = {
  template: '<a><slot /></a>',
}

describe('AI Paste-to-Order, Tracking Update & Public Order Track View', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.clearAllMocks()
    mockRouteParams = {}

    const authStore = useAuthStore()
    authStore.token = 'valid-token'
    authStore.user = {
      id: 1,
      name: 'مدیر تست',
      email: 'owner@example.com',
      shop: { id: 1, name: 'فروشگاه تست' },
    }

    vi.mocked(customersApi.searchCustomers).mockResolvedValue({
      data: [],
      links: { first: null, last: null, prev: null, next: null },
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
    })

    vi.mocked(productsApi.searchActiveProducts).mockResolvedValue({
      data: [],
      links: { first: null, last: null, prev: null, next: null },
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
    })
  })

  it('extracts customer and matched items via AI Paste-to-Order in OrderCreateView', async () => {
    vi.mocked(ordersApi.parseOrderText).mockResolvedValue({
      parsed: {
        customer_name: 'سارا کریمی',
        customer_phone: '09123456789',
        shipping_address: 'تهران، ولیعصر',
        notes: 'ارسال با پیک',
        items: [
          {
            product_id: 5,
            product_name: 'شال نخی بهاره',
            product_sku: 'SHAWL-01',
            unit_price: 250000,
            quantity: 2,
            matched: true,
          },
          {
            product_id: null,
            product_name: 'کالای ناموجود',
            product_sku: null,
            unit_price: null,
            quantity: 1,
            matched: false,
          },
        ],
      },
    })

    const wrapper = mount(OrderCreateView, {
      global: {
        plugins: [i18n],
        stubs: { DashboardLayout: { template: '<div><slot /></div>' }, RouterLink: RouterLinkStub },
      },
    })
    await flushPromises()

    await wrapper.find('#ai-order-raw-text').setValue('سارا کریمی ۰۹۱۲۳۴۵۶۷۸۹ دو عدد شال نخی')
    const extractButton = wrapper.findAll('button').find((b) => b.text().includes('استخراج خودکار'))
    expect(extractButton).toBeTruthy()
    await extractButton!.trigger('click')
    await flushPromises()

    expect(ordersApi.parseOrderText).toHaveBeenCalledWith('سارا کریمی ۰۹۱۲۳۴۵۶۷۸۹ دو عدد شال نخی')
    expect((wrapper.find('#new-customer-name').element as HTMLInputElement).value).toBe('سارا کریمی')
    expect((wrapper.find('#new-customer-phone').element as HTMLInputElement).value).toBe('09123456789')
    expect((wrapper.find('#new-customer-address').element as HTMLTextAreaElement).value).toBe('تهران، ولیعصر')
    expect((wrapper.find('#order-notes').element as HTMLTextAreaElement).value).toBe('ارسال با پیک')
    expect(wrapper.text()).toContain('شال نخی بهاره')
    expect(wrapper.text()).toContain('کالای ناموجود')
  })

  it('shows warning instead of success banner when AI extracts no data', async () => {
    vi.mocked(ordersApi.parseOrderText).mockResolvedValue({
      parsed: {
        customer_name: null,
        customer_phone: null,
        shipping_address: null,
        notes: null,
        items: [],
      },
    })

    const wrapper = mount(OrderCreateView, {
      global: {
        plugins: [i18n],
        stubs: { DashboardLayout: { template: '<div><slot /></div>' }, RouterLink: RouterLinkStub },
      },
    })
    await flushPromises()

    await wrapper.find('#ai-order-raw-text').setValue('سلام خوبی؟')
    const extractButton = wrapper.findAll('button').find((b) => b.text().includes('استخراج خودکار'))
    await extractButton!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('اطلاعات قابل استخراجی در متن یافت نشد.')
    expect(wrapper.text()).not.toContain('اطلاعات سفارش استخراج و در فرم قرار گرفت.')
  })

  it('selects existing customer when AI-extracted phone matches an existing shop customer', async () => {
    vi.mocked(customersApi.searchCustomers).mockResolvedValue({
      data: [
        {
          id: 77,
          name: 'مشتری قدیمی',
          phone: '09123456789',
          email: 'old@example.com',
          address: 'تهران، جردن',
        },
      ],
      links: { first: null, last: null, prev: null, next: null },
      meta: { current_page: 1, last_page: 1, per_page: 10, total: 1 },
    })

    vi.mocked(ordersApi.parseOrderText).mockResolvedValue({
      parsed: {
        customer_name: 'نام دیگر',
        customer_phone: '09123456789',
        shipping_address: null,
        notes: null,
        items: [],
      },
    })

    const wrapper = mount(OrderCreateView, {
      global: {
        plugins: [i18n],
        stubs: { DashboardLayout: { template: '<div><slot /></div>' }, RouterLink: RouterLinkStub },
      },
    })
    await flushPromises()

    await wrapper.find('#ai-order-raw-text').setValue('۰۹۱۲۳۴۵۶۷۸۹ یک سفارش')
    const extractButton = wrapper.findAll('button').find((b) => b.text().includes('استخراج خودکار'))
    await extractButton!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('مشتری انتخاب‌شده')
    expect(wrapper.text()).toContain('مشتری قدیمی')
    expect(wrapper.find('#new-customer-name').exists()).toBe(false)
  })

  it('saves tracking code, renders shipping address, and provides public link in OrderDetailView', async () => {
    mockRouteParams = { id: '42' }

    const baseOrder = {
      id: 42,
      order_number: 'ORD-000042',
      status: 'shipped' as const,
      subtotal: 500000,
      discount: 0,
      total: 500000,
      notes: null,
      tracking_code: null,
      shipping_address: 'تهران، خیابان ولیعصر، پلاک ۱۰',
      public_token: 'PublicToken1234567890',
      customer: { id: 10, name: 'مشتری نمونه', phone: '09120000000' },
      items: [],
      status_histories: [],
      created_at: '2026-12-20T10:00:00Z',
      updated_at: '2026-12-20T10:00:00Z',
    }

    vi.mocked(ordersApi.getOrder).mockResolvedValue({ order: baseOrder })
    vi.mocked(ordersApi.updateOrderTracking).mockResolvedValue({
      order: { ...baseOrder, tracking_code: 'POST-112233' },
    })

    const wrapper = mount(OrderDetailView, {
      global: {
        plugins: [i18n],
        stubs: { DashboardLayout: { template: '<div><slot /></div>' }, RouterLink: RouterLinkStub },
      },
    })
    await flushPromises()

    expect(wrapper.text()).toContain('نشانی ارسال سفارش')
    expect(wrapper.text()).toContain('تهران، خیابان ولیعصر، پلاک ۱۰')
    expect(wrapper.text()).toContain('/track/PublicToken1234567890')
    expect(wrapper.text()).toContain('کپی لینک پیگیری برای مشتری')

    await wrapper.find('#order-tracking-code').setValue('POST-112233')
    await wrapper.find('#order-tracking-code').element.closest('form')!.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(ordersApi.updateOrderTracking).toHaveBeenCalledWith(42, { tracking_code: 'POST-112233' })
    expect(wrapper.text()).toContain('کد رهگیری پستی با موفقیت ذخیره شد.')
  })

  it('renders public order invoice, progress steps, tracking code, and print button in PublicOrderTrackView', async () => {
    mockRouteParams = { token: 'PublicToken1234567890' }

    vi.mocked(ordersApi.getPublicOrder).mockResolvedValue({
      order: {
        shop_name: 'بوتیک بهار',
        logo_url: '/api/public/logos/11111111-1111-1111-1111-111111111111.png',
        order_number: 'ORD-000099',
        status: 'shipped',
        jalali_date: '۱۴۰۵/۱۰/۰۵',
        created_at: '2026-12-26T10:00:00Z',
        tracking_code: 'POST-778899',
        subtotal: 600000,
        discount: 50000,
        total: 550000,
        items: [
          {
            product_name: 'کیف دوشی',
            product_sku: 'BAG-01',
            unit_price: 300000,
            quantity: 2,
            line_total: 600000,
          },
        ],
      },
    })

    const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {})

    const wrapper = mount(PublicOrderTrackView, {
      global: {
        plugins: [i18n],
        stubs: { RouterLink: RouterLinkStub },
      },
    })
    await flushPromises()

    expect(wrapper.text()).toContain('بوتیک بهار')
    expect(wrapper.text()).toContain('ORD-000099')
    expect(wrapper.text()).toContain('۱۴۰۵/۱۰/۰۵')
    expect(wrapper.text()).toContain('POST-778899')
    expect(wrapper.text()).toContain('کیف دوشی')

    const printButton = wrapper.findAll('button').find((b) => b.text().includes('چاپ / ذخیره PDF'))
    expect(printButton).toBeTruthy()
    await printButton!.trigger('click')
    expect(printSpy).toHaveBeenCalledTimes(1)

    printSpy.mockRestore()
  })
})
