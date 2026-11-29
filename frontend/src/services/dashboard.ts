import { api } from './api'
import type { DashboardResponse } from '../types/dashboard'

export async function getDashboard(options?: { signal?: AbortSignal }): Promise<DashboardResponse> {
  const { data } = await api.get<DashboardResponse>('/dashboard', {
    signal: options?.signal,
  })
  return data
}
