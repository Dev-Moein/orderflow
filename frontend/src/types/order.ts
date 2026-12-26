import type { Customer } from './customer'
import type { PaginatedResponse, PaginationQuery } from './pagination'

export type OrderStatus =
  | 'pending'
  | 'confirmed'
  | 'processing'
  | 'shipped'
  | 'delivered'
  | 'cancelled'

export type OrderCustomer = Customer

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
  tracking_code: string | null
  shipping_address: string | null
  public_token: string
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
  tracking_code?: string | null
  shipping_address?: string | null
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

export interface OrderUpdateTrackingPayload {
  tracking_code: string | null
  shipping_address?: string | null
}

export interface ParsedOrderItem {
  product_id: number | null
  product_name: string
  product_sku: string | null
  unit_price: number | null
  quantity: number
  matched: boolean
}

export interface ParsedOrderTextResult {
  customer_name: string | null
  customer_phone: string | null
  shipping_address: string | null
  notes: string | null
  items: ParsedOrderItem[]
}

export interface ParsedOrderTextResponse {
  parsed: ParsedOrderTextResult
}

export interface PublicOrderItem {
  product_name: string
  product_sku: string | null
  unit_price: number
  quantity: number
  line_total: number
}

export interface PublicOrder {
  shop_name: string | null
  logo_url: string | null
  order_number: string
  status: OrderStatus
  jalali_date: string | null
  created_at: string | null
  tracking_code: string | null
  subtotal: number
  discount: number
  total: number
  items: PublicOrderItem[]
}

export interface PublicOrderResponse {
  order: PublicOrder
}

export type OrderListResponse = PaginatedResponse<Order>

export interface OrderResponse {
  order: Order
}
