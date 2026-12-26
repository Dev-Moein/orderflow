import { api } from './api'
import type { ShopResponse, UpdateShopPayload } from '../types/auth'

export async function getShop(options?: { signal?: AbortSignal }): Promise<ShopResponse> {
  const { data } = await api.get<ShopResponse>('/shop', {
    signal: options?.signal,
  })
  return data
}

export async function updateShop(payload: UpdateShopPayload): Promise<ShopResponse> {
  const { data } = await api.put<ShopResponse>('/shop', payload)
  return data
}

export async function uploadShopLogo(file: File): Promise<ShopResponse> {
  const formData = new FormData()
  formData.append('logo', file)

  const { data } = await api.post<ShopResponse>('/shop/logo', formData, {
    headers: {
      'Content-Type': 'multipart/form-data',
    },
  })
  return data
}

export async function deleteShopLogo(): Promise<ShopResponse> {
  const { data } = await api.delete<ShopResponse>('/shop/logo')
  return data
}
