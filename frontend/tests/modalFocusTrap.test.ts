import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '../src/i18n'
import * as customersApi from '../src/services/customers'
import { useAuthStore } from '../src/stores/auth'
import { handleDialogTabKey } from '../src/utils/focusTrap'
import CustomerDetailsView from '../src/views/CustomerDetailsView.vue'

vi.mock('vue-router', async () => {
  const actual = await vi.importActual<typeof import('vue-router')>('vue-router')
  return {
    ...actual,
    useRoute: () => ({ params: { id: '5' }, query: {} }),
    useRouter: () => ({ replace: vi.fn() }),
  }
})

vi.mock('../src/services/customers', () => ({
  getCustomer: vi.fn(),
  archiveCustomer: vi.fn(),
  restoreCustomer: vi.fn(),
}))

describe('Modal accessibility and focus trapping', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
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

    vi.mocked(customersApi.getCustomer).mockResolvedValue({
      customer: {
        id: 5,
        name: 'فاطمه احمدی',
        phone: '09120000005',
        email: null,
        address: null,
        notes: null,
        orders_count: 0,
        created_at: '2026-11-26T10:00:00Z',
        updated_at: '2026-11-26T10:00:00Z',
        deleted_at: null,
      },
    })
  })

  it('wraps Tab and Shift+Tab within dialog and prevents escape when no focusable elements exist', () => {
    const dialog = document.createElement('div')
    const btn1 = document.createElement('button')
    const btn2 = document.createElement('button')
    dialog.append(btn1, btn2)
    document.body.appendChild(dialog)

    // jsdom offsetParent is null unless mocked; mark visible
    Object.defineProperty(btn1, 'offsetParent', { value: dialog })
    Object.defineProperty(btn2, 'offsetParent', { value: dialog })

    // Tab from last wraps to first
    btn2.focus()
    const tabEvent = new KeyboardEvent('keydown', { key: 'Tab', cancelable: true })
    handleDialogTabKey(tabEvent, dialog)
    expect(tabEvent.defaultPrevented).toBe(true)
    expect(document.activeElement).toBe(btn1)

    // Shift+Tab from first wraps to last
    const shiftTabEvent = new KeyboardEvent('keydown', {
      key: 'Tab',
      shiftKey: true,
      cancelable: true,
    })
    handleDialogTabKey(shiftTabEvent, dialog)
    expect(shiftTabEvent.defaultPrevented).toBe(true)
    expect(document.activeElement).toBe(btn2)

    // Disabled / empty focusables still prevent Tab escape
    btn1.disabled = true
    btn2.disabled = true
    const disabledTab = new KeyboardEvent('keydown', { key: 'Tab', cancelable: true })
    handleDialogTabKey(disabledTab, dialog)
    expect(disabledTab.defaultPrevented).toBe(true)
  })

  it('focuses cancel button on modal open and restores trigger focus on close', async () => {
    const wrapper = mount(CustomerDetailsView, {
      attachTo: document.body,
      global: {
        plugins: [i18n],
        stubs: {
          DashboardLayout: { template: '<div><slot /></div>' },
          RouterLink: { template: '<a><slot /></a>' },
        },
      },
    })

    await flushPromises()

    const archiveButton = wrapper
      .findAll('button')
      .find((b) => b.text().includes(i18n.global.t('customers.lifecycle.archiveAction')))
    expect(archiveButton).toBeDefined()

    ;(archiveButton!.element as HTMLButtonElement).focus()
    await archiveButton!.trigger('click')
    await flushPromises()

    const dialog = wrapper.find('[role="dialog"]')
    expect(dialog.exists()).toBe(true)

    const cancelBtn = dialog
      .findAll('button')
      .find((b) => b.text().includes(i18n.global.t('customers.lifecycle.dialogClose')))
    expect(document.activeElement).toBe(cancelBtn!.element)

    // Close via Escape restores focus to the archive button
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await flushPromises()

    expect(wrapper.find('[role="dialog"]').exists()).toBe(false)
    expect(document.activeElement).toBe(archiveButton!.element)

    wrapper.unmount()
  })
})
