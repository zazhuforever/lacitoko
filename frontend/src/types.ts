export interface User { id: number; name: string; email: string; role: string; permissions: string[] }
export interface ShopUnit { id: number; name: string; price: number; available: boolean }
export interface ShopProduct { id: number; name: string; description?: string | null; image_path: string | null; category_name: string | null; in_stock: boolean; units: ShopUnit[] }
export interface Paged<T> { items: T[]; total: number; page: number; per_page: number }
export interface Category { id: number; name: string }
export interface ReceiptItem { product_name: string; unit_name: string; qty: string; unit_price: number; discount: number; line_total: number }
export interface Receipt {
  id: number; invoice_no: string; sold_at: string; payment_method: string; subtotal: number; discount_total: number
  total: number; paid_amount: number; change_amount: number; cashier: string; items: ReceiptItem[]
}
export interface Summary {
  transactions: number; gross_sales: number; refunds: number; discounts: number; revenue: number; cogs: number
  gross_profit: number; expenses: number; net_profit: number; avg_transaction: number
}
export interface DayPoint { date: string; revenue: number; cogs: number; profit: number }
export interface ProductProfit { product_id: number; name: string; revenue: number; cogs: number; profit: number }
export interface StockRow { id: number; name: string; stock_base: string; min_stock_base: string; base_unit: string }
export interface Dashboard {
  current: Summary; previous: Summary; previous_range: [string, string]; range: [string, string]; daily: DayPoint[]
  top_profit: ProductProfit[]; top_selling: { product_id: number; name: string; transactions: number }[]
  payment_methods: { method: string; count: number; total: number }[]; stock_alerts: { low: StockRow[]; out: StockRow[] }
}

export interface AdminProductRow {
  id: number; sku: string; barcode: string | null; name: string; image_path: string | null; base_unit: string; stock_base: string
  min_stock_base: string; avg_cost_base?: string; is_active: number; category_name: string | null
  unit_name: string | null; price: number | null; profit?: number | null
}
export interface UnitRule { min_qty: string; price: number }
export interface AdminUnit { id: number; name: string; base_qty: string; price: number; is_default: number; is_active: number; rules: UnitRule[] }
export interface AdminProduct {
  id: number; sku: string; barcode: string | null; name: string; description: string | null; image_path: string | null; base_unit: string
  stock_base: string; min_stock_base: string; avg_cost_base?: string; is_active: number; category_id: number | null; units: AdminUnit[]
}
export interface CategoryRow { id: number; name: string; product_count: number }
export interface Supplier { id: number; name: string; phone: string | null; address: string | null }
export interface Movement { id: number; type: string; qty_base: string; unit_cost_base: string; balance_after: string; reason: string | null; user_name: string | null; created_at: string }
export interface PurchaseRow { id: number; purchased_at: string; total: number; note: string | null; supplier: string | null; item_count: number }
export interface OrderRow { id: number; order_code: string; recipient_name: string; recipient_phone: string; total: number; payment_method: string; payment_status: string; order_status: string; created_at: string }
export interface OrderDetail extends OrderRow {
  address: string; note: string | null; latitude: string | null; longitude: string | null; subtotal: number; discount_total: number; shipping_fee: number
  items: { product_name: string; unit_name: string; qty: string; unit_price: number; line_total: number }[]
  proofs: { id: number; mime: string; uploaded_at: string }[]
}
export interface NotificationRow { id: number; type: string; title: string; body: string | null; ref_type: string | null; ref_id: number | null; read_at: string | null; created_at: string }

export interface SaleRow { id: number; invoice_no: string; sold_at: string; channel: string; status: string; payment_method: string; total: number; cogs_total: number; cashier: string | null }
export interface SaleItem { id: number; product_name: string; unit_name: string; qty: string; base_qty: string; returned_base_qty: string; unit_price: number; discount: number; line_total: number; cogs_total: number }
export interface SaleDetail extends SaleRow {
  subtotal: number; discount_total: number; paid_amount: number; change_amount: number; void_reason: string | null
  items: SaleItem[]; returns: { id: number; refund_total: number; cogs_reversed: number; reason: string; created_at: string }[]
}
export interface ExpenseRow { id: number; spent_at: string; amount: number; note: string | null; category: string | null; expense_category_id: number | null }
export interface Zone { id: number; name: string; fee: number; free_shipping: number; min_order: number; is_active: number }
export interface UserRow { id: number; name: string; email: string; role: string; is_active: number; last_login_at: string | null }
export interface ActivityRow { id: number; action: string; entity_type: string | null; entity_id: number | null; detail: string | null; created_at: string; user_name: string | null }
export interface CouponRow {
  id: number; code: string; type: 'fixed' | 'percent'; value: number; max_discount: number | null; min_order: number; usage_limit: number | null
  per_customer_limit: number | null; members_only: number; starts_at: string | null; ends_at: string | null; is_active: number; used: number
}

export interface PublicZone { id: number; name: string; fee: number; free_shipping: number; min_order: number }
export interface ShopSettings { settings: Record<string, string>; zones: PublicZone[] }
export interface QuoteLine { product_id: number; unit_id: number; product_name: string; unit_name: string; qty: string; unit_price: number; line_total: number; available: boolean }
export interface Quote { lines: QuoteLine[]; subtotal: number; discount: number; shipping_fee: number; total: number; coupon_applied: boolean; all_available: boolean }
export interface PublicCoupon { code: string; type: 'fixed' | 'percent'; value: number; max_discount: number | null; min_order: number; members_only: number; ends_at: string | null }
export interface Address { id: number; label: string | null; recipient_name: string; phone: string; address: string; latitude: string | null; longitude: string | null; is_default: number }
export interface Customer { id: number; name: string; email: string; phone: string | null }
export interface TrackedOrder {
  order_code: string; recipient_name: string; address: string; subtotal: number; discount_total: number; shipping_fee: number; total: number
  payment_method: 'qris' | 'cod'; payment_status: string; order_status: string; created_at: string
  items: { product_name: string; unit_name: string; qty: string; unit_price: number; line_total: number }[]
}
export interface MyOrder { id: number; order_code: string; total: number; payment_method: string; payment_status: string; order_status: string; created_at: string; tracking_token: string }
