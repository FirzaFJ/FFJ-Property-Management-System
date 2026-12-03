import { createRouter, createWebHistory } from 'vue-router';

// Import Views & Layouts Landlord
import LoginView from '../views/LoginView.vue';
import DashboardView from '../views/lanlord/DashboardView.vue';
import SidebarLayout from '../components/landlord/SidebarLayout.vue';
import InvoiceReceiptView from '../components/landlord/InvoiceReceiptView.vue';
import PropertyManager from '../views/lanlord/PropertyManager.vue';
import TenantManager from '../views/lanlord/TenantManager.vue';
import InvoiceTable from '../views/lanlord/InvoiceTable.vue';
import MaintenanceView from '../views/lanlord/MaintenanceView.vue';
import SettingsView from '../views/lanlord/SettingsView.vue';
import FinancialReportsView from '../views/lanlord/FinancialReportsView.vue';

// Import Views & Layouts Tenant (Penyewa)
import TenantSidebarLayout from '../components/tenant/TenantSidebarLayout.vue';
import TenantDashboardView from '../views/tenant/TenantDashboardView.vue';
import TenantInvoiceView from '../views/tenant/TenantInvoiceView.vue';
import TenantMaintenanceView from '../views/tenant/TenantMaintenanceView.vue';

const routes = [
  // 1. Route Publik / Guest (Hanya bisa diakses jika BELUM login)
  {
    path: '/login',
    name: 'login',
    component: LoginView,
    meta: { guest: true }
  },

  // 2. Route Panel Landlord / Pengelola (Wajib login & khusus role landlord)
  {
    path: '/',
    component: SidebarLayout,
    meta: { requiresAuth: true, role: 'landlord' },
    children: [
      { path: '', redirect: '/dashboard' },
      { path: 'dashboard', name: 'dashboard', component: DashboardView },
      { path: 'properties', name: 'properties', component: PropertyManager },
      { path: 'tenants', name: 'tenants', component: TenantManager },
      { path: 'invoices', name: 'invoices', component: InvoiceTable },
      { path: 'reports', name: 'financial-reports', component: FinancialReportsView },
      { path: 'invoices/:id/receipt', name: 'invoice-receipt', component: InvoiceReceiptView },
      { path: 'maintenance', name: 'maintenance', component: MaintenanceView },
      { path: 'settings', name: 'settings', component: SettingsView }
    ]
  },

  // 3. Route Panel Tenant / Penyewa (Wajib login & khusus role tenant)
  {
    path: '/tenant',
    component: TenantSidebarLayout,
    meta: { requiresAuth: true, role: 'tenant' },
    children: [
      { path: '', redirect: '/tenant/dashboard' },
      { path: 'dashboard', name: 'tenant-dashboard', component: TenantDashboardView },
      { path: 'invoices', name: 'tenant-invoices', component: TenantInvoiceView },
      { path: 'maintenance', name: 'tenant-maintenance', component: TenantMaintenanceView },
    ]
  },

  // Fallback jika rute tidak ditemukan -> arahkan ke login
  {
    path: '/:catchAll(.*)',
    redirect: '/login'
  }
];

const router = createRouter({
  history: createWebHistory(),
  routes,
});

const clearStoredSession = () => {
  localStorage.removeItem('token');
  localStorage.removeItem('user');
};

// Navigation Guard untuk kontrol navigasi; akses API tetap divalidasi backend.
router.beforeEach((to) => {
  const token = localStorage.getItem('token');
  const userStr = localStorage.getItem('user');
  let user = null;

  try {
    user = userStr ? JSON.parse(userStr) : null;
  } catch {
    clearStoredSession();
  }

  const requiresAuth = to.matched.some(record => record.meta.requiresAuth);
  const isGuest = to.matched.some(record => record.meta.guest);
  const requiredRole = to.meta.role;
  const isKnownRole = user?.role === 'landlord' || user?.role === 'tenant';

  if (!token || !isKnownRole) {
    if (token || userStr) clearStoredSession();
    return requiresAuth ? { name: 'login' } : undefined;
  }

  const homeRoute = user.role === 'tenant' ? 'tenant-dashboard' : 'dashboard';

  if (isGuest) return { name: homeRoute };

  if (requiresAuth && requiredRole && user.role !== requiredRole) {
    return { name: homeRoute };
  }

  return undefined;
});

export default router;
