import type { OrderStatus } from './order'

export interface DashboardSummary {
  today_sales: number
  today_orders_count: number
  current_month_sales: number
  current_month_orders_count: number
  previous_month_sales: number
  pending_orders_count: number
  delivered_orders_count: number
  cancelled_orders_count: number
}

export interface DashboardChartPoint {
  date: string
  orders_count: number
  sales: number
}

export interface DashboardTopProduct {
  product_id: number | null
  product_name: string
  total_quantity: number
  total_sales: number
}

export interface DashboardResponse {
  summary: DashboardSummary
  order_status_breakdown: Record<OrderStatus, number>
  sales_chart: DashboardChartPoint[]
  top_products: DashboardTopProduct[]
}
