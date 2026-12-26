import axios from 'axios'
import { api } from './api'
import type {
  OrderCreatePayload,
  OrderListQuery,
  OrderListResponse,
  OrderResponse,
  OrderUpdateStatusPayload,
  OrderUpdateTrackingPayload,
  ParsedOrderTextResponse,
  PublicOrderResponse,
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

export async function parseOrderText(text: string): Promise<ParsedOrderTextResponse> {
  const { data } = await api.post<ParsedOrderTextResponse>('/orders/parse-text', { text })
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

export async function updateOrderTracking(
  id: number,
  payload: OrderUpdateTrackingPayload,
): Promise<OrderResponse> {
  const { data } = await api.patch<OrderResponse>(`/orders/${id}/tracking`, payload)
  return data
}

export async function getPublicOrder(
  publicToken: string,
  options?: { signal?: AbortSignal },
): Promise<PublicOrderResponse> {
  const { data } = await axios.get<PublicOrderResponse>(
    `/api/public/orders/${encodeURIComponent(publicToken)}`,
    {
      headers: { Accept: 'application/json' },
      signal: options?.signal,
    },
  )
  return data
}
