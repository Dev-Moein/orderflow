import { api } from './api'
import type {
  OrderCreatePayload,
  OrderListQuery,
  OrderListResponse,
  OrderResponse,
  OrderUpdateStatusPayload,
} from '../types/order'

export async function listOrders(
  query?: OrderListQuery,
  options?: { signal?: AbortSignal },
): Promise<OrderListResponse> {
  const { data } = await api.get<OrderListResponse>('/orders', {
    params: query,
    signal: options?.signal,
  })
  return data
}

export async function createOrder(payload: OrderCreatePayload): Promise<OrderResponse> {
  const { data } = await api.post<OrderResponse>('/orders', payload)
  return data
}

export async function getOrder(
  id: number,
  options?: { signal?: AbortSignal },
): Promise<OrderResponse> {
  const { data } = await api.get<OrderResponse>(`/orders/${id}`, {
    signal: options?.signal,
  })
  return data
}

export async function updateOrderStatus(
  id: number,
  payload: OrderUpdateStatusPayload,
): Promise<OrderResponse> {
  const { data } = await api.patch<OrderResponse>(`/orders/${id}/status`, payload)
  return data
}
