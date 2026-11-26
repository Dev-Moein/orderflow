import type { PaginatedResponse, PaginationQuery } from './pagination'

export interface Customer {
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

export interface CustomerListQuery extends PaginationQuery {
  search?: string
  archived?: 0 | 1
}

export interface CustomerPayload {
  name: string
  phone: string
  email?: string | null
  address?: string | null
  notes?: string | null
}

export type CustomerListResponse = PaginatedResponse<Customer>

export interface CustomerResponse {
  customer: Customer
}

export interface CustomerArchiveResponse {
  message: string
}
