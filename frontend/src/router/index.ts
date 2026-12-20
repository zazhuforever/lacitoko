import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'
import { useAuth } from '../stores/auth'

export interface NavItem { to: string; label: string; perm: string }

/** Menu admin; hanya tampil bila user punya izin. Halaman baru cukup menambah entri di sini dan di routes. */
export const adminNav: NavItem[] = [
  { to: '/admin/dashboard', label: 'Dashboard', perm: 'dashboard.view' },
  { to: '/admin/pos', label: 'Kasir', perm: 'sale.create' },
  { to: '/admin/products', label: 'Produk', perm: 'product.read' },
  { to: '/admin/stock', label: 'Stok & Pembelian', perm: 'stock.manage' },
  { to: '/admin/orders', label: 'Pesanan', perm: 'order.manage' },
  { to: '/admin/sales', label: 'Penjualan', perm: 'report.view' },
  { to: '/admin/reports', label: 'Laporan', perm: 'report.view' },
  { to: '/admin/expenses', label: 'Pengeluaran', perm: 'expense.manage' },
  { to: '/admin/coupons', label: 'Kupon', perm: 'coupon.manage' },
  { to: '/admin/settings', label: 'Pengaturan', perm: 'settings.manage' },
  { to: '/admin/users', label: 'Pengguna', perm: 'user.manage' },
]

const routes: RouteRecordRaw[] = [
  { path: '/login', component: () => import('../views/LoginView.vue'), meta: { public: true } },
  {
    path: '/admin',
    component: () => import('../views/admin/AdminLayout.vue'),
    children: [
      { path: '', redirect: '/admin/home' },
      { path: 'home', component: () => import('../views/admin/HomeRedirect.vue') },
      { path: 'dashboard', component: () => import('../views/admin/DashboardView.vue'), meta: { perm: 'dashboard.view' } },
      { path: 'products', component: () => import('../views/admin/ProductsView.vue'), meta: { perm: 'product.read' } },
      { path: 'stock', component: () => import('../views/admin/StockView.vue'), meta: { perm: 'stock.manage' } },
      { path: 'orders', component: () => import('../views/admin/OrdersView.vue'), meta: { perm: 'order.manage' } },
      { path: 'sales', component: () => import('../views/admin/SalesView.vue'), meta: { perm: 'report.view' } },
      { path: 'reports', component: () => import('../views/admin/ReportsView.vue'), meta: { perm: 'report.view' } },
      { path: 'expenses', component: () => import('../views/admin/ExpensesView.vue'), meta: { perm: 'expense.manage' } },
      { path: 'coupons', component: () => import('../views/admin/CouponsView.vue'), meta: { perm: 'coupon.manage' } },
      { path: 'settings', component: () => import('../views/admin/SettingsView.vue'), meta: { perm: 'settings.manage' } },
      { path: 'users', component: () => import('../views/admin/UsersView.vue'), meta: { perm: 'user.manage' } },
      { path: 'pos', component: () => import('../views/admin/PosView.vue'), meta: { perm: 'sale.create' } },
    ],
  },
  {
    path: '/',
    component: () => import('../views/shop/ShopLayout.vue'),
    meta: { shop: true },
    children: [
      { path: '', component: () => import('../views/shop/ShopHome.vue') },
      { path: 'keranjang', component: () => import('../views/shop/CartView.vue') },
      { path: 'checkout', component: () => import('../views/shop/CheckoutView.vue') },
      { path: 'pesanan', component: () => import('../views/shop/OrdersListView.vue') },
      { path: 'pesanan/:code', component: () => import('../views/shop/OrderTrackView.vue') },
      { path: 'akun', component: () => import('../views/shop/AccountView.vue') },
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

export const router = createRouter({ history: createWebHistory(), routes })

router.beforeEach(async (to) => {
  if (to.matched.some((r) => r.meta.shop)) return true // toko online terbuka untuk umum (guest)
  const auth = useAuth()
  if (!auth.loaded) await auth.fetchMe()
  if (to.meta.public) return auth.isStaff ? '/admin' : true
  if (!auth.isStaff) return { path: '/login', query: { next: to.fullPath } }
  const perm = to.meta.perm as string | undefined
  if (perm && !auth.can(perm)) return '/admin/home'
  return true
})
