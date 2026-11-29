import axios from 'axios'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { i18n } from '../src/i18n'
import * as ordersApi from '../src/services/orders'
import { useAuthStore } from '../src/stores/auth'
import type { OrderListResponse } from '../src/types/order'
import OrdersListView from '../src/views/OrdersListView.vue'

vi.mock('vue-router', async () => {
  const actual = await vi.importActual<typeof import('vue-router')>('vue-router')
  return {
    ...actual,
    useRoute: () => ({ query: {} }),
    useRouter: () => ({ replace: vi.fn() }),
  }
})

vi.mock('../src/services/orders', () => ({
  listOrders: vi.fn(),
}))

function makeOrderListResponse(orderNumber: string): OrderListResponse {
  return {
    data: [
      {
        id: 1,
        order_number: orderNumber,
        status: 'pending',
        subtotal: 10000,
        discount: 0,
        total: 10000,
        notes: null,
        customer_id: 1,
        customer: { id: 1, name: 'Test Customer', phone: '09120000000' },
        items_count: 1,
        created_at: '2026-11-26T10:00:00Z',
        updated_at: '2026-11-26T10:00:00Z',
      },
    ],
    links: { first: null, last: null, prev: null, next: null },
    meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
  }
}

describe('Request cancellation and stale response protection', () => {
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
  })

  it('aborts superseded requests, ignores cancel errors, prevents stale overwrites, and aborts on unmount', async () => {
    const signals: AbortSignal[] = []
    let resolveFirst!: (val: OrderListResponse) => void
    let rejectFirst!: (err: unknown) => void
    let resolveSecond!: (val: OrderListResponse) => void

    vi.mocked(ordersApi.listOrders)
      .mockImplementationOnce((_q, opts) => {
        if (opts?.signal) signals.push(opts.signal)
        return new Promise((res, rej) => {
          resolveFirst = res
          rejectFirst = rej
        })
      })
      .mockImplementationOnce((_q, opts) => {
        if (opts?.signal) signals.push(opts.signal)
        return new Promise((res) => {
          resolveSecond = res
        })
      })
      .mockImplementationOnce((_q, opts) => {
        if (opts?.signal) signals.push(opts.signal)
        return new Promise(() => {})
      })

    const wrapper = mount(OrdersListView, {
      global: {
        plugins: [i18n],
        stubs: {
          DashboardLayout: { template: '<div><slot /></div>' },
          RouterLink: { template: '<a><slot /></a>' },
        },
      },
    })

    expect(ordersApi.listOrders).toHaveBeenCalledTimes(1)
    expect(signals[0].aborted).toBe(false)

    // Trigger a second request via status filter tab (Pending)
    const pendingTab = wrapper
      .findAll('button')
      .find((b) => b.text().includes(i18n.global.t('orders.status.pending')))
    await pendingTab!.trigger('click')

    expect(ordersApi.listOrders).toHaveBeenCalledTimes(2)
    expect(signals[0].aborted).toBe(true)
    expect(signals[1].aborted).toBe(false)

    // Reject first request as canceled -> no alert error shown
    rejectFirst(new axios.Cancel('canceled'))
    await flushPromises()
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)

    // Resolve second request with newer data
    resolveSecond(makeOrderListResponse('ORD-NEW-002'))
    await flushPromises()
    expect(wrapper.text()).toContain('ORD-NEW-002')

    // Even if first promise somehow resolved late, it cannot overwrite newer results
    resolveFirst(makeOrderListResponse('ORD-OLD-001'))
    await flushPromises()
    expect(wrapper.text()).toContain('ORD-NEW-002')
    expect(wrapper.text()).not.toContain('ORD-OLD-001')

    // Trigger a third pending request and unmount -> must abort
    const allTab = wrapper
      .findAll('button')
      .find((b) => b.text().includes(i18n.global.t('orders.list.allStatuses')))
    await allTab!.trigger('click')
    expect(signals[2].aborted).toBe(false)

    wrapper.unmount()
    expect(signals[2].aborted).toBe(true)
  })
})
