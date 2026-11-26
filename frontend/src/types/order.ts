import type { PaginatedResponse, PaginationQuery } from './pagination'

export type OrderStatus =
  | 'pending'
  | 'confirmed'
  | 'processing'
  | 'shipped'
  | 'delivered'
  | 'cancelled'

export interface OrderCustomer {
  id: number
  name: string
  phone: string
  email: string | null
  address: string | null
  notes: string | null
  deleted_at: string | null
  created_at: string | null
  updated_at: string | null
}

export interface OrderItem {
  id: number
  product_id: number | null
  product_name: string
  product_sku: string | null
  unit_price: number
  quantity: number
  line_total: number
  created_at: string | null
  updated_at: string | null
}

export interface OrderStatusHistoryActor {
  id: number
  name: string
}

export interface OrderStatusHistory {
  id: number
  old_status: OrderStatus | null
  new_status: OrderStatus
  changed_by?: OrderStatusHistoryActor | null
  note: string | null
  created_at: string | null
}

export interface Order {
  id: number
  order_number: string
  status: OrderStatus
  subtotal: number
  discount: number
  total: number
  notes: string | null
  customer?: OrderCustomer
  items?: OrderItem[]
  status_histories?: OrderStatusHistory[]
  created_at: string | null
  updated_at: string | null
}

export interface OrderListQuery extends PaginationQuery {
  status?: OrderStatus
  search?: string
}

export interface OrderCreateCustomerPayload {
  name: string
  phone: string
  email?: string | null
  address?: string | null
  notes?: string | null
}

export interface OrderCreateItemPayload {
  product_id: number
  quantity: number
  unit_price?: number | null
}

interface OrderCreateBasePayload {
  items: OrderCreateItemPayload[]
  discount?: number | null
  notes?: string | null
}

export type OrderCreatePayload =
  | (OrderCreateBasePayload & {
      customer_id: number
      new_customer?: never
    })
  | (OrderCreateBasePayload & {
      customer_id?: never
      new_customer: OrderCreateCustomerPayload
    })

export interface OrderUpdateStatusPayload {
  status: OrderStatus
  note?: string | null
}

export type OrderListResponse = PaginatedResponse<Order>

export interface OrderResponse {
  order: Order
}
