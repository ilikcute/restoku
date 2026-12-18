import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { shiftApi } from '@/api/sales';

const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/Login.vue'),
      meta: { guest: true }
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('@/views/Register.vue'),
      meta: { guest: true }
    },
    {
      path: '/menu',
      name: 'public-menu',
      component: () => import('@/views/PublicMenu.vue')
    },
    {
      path: '/',
      component: () => import('@/layouts/AppLayout.vue'),
      meta: { auth: true },
      children: [
        { path: '', redirect: () => getDefaultHomeRoute(useAuthStore().user) },
        { path: 'dashboard', name: 'dashboard', component: () => import('@/views/Dashboard.vue'), meta: { auth: true, permission: 'view-dashboard' } },
        
        // Master Data
        { path: 'master/products', name: 'products', component: () => import('@/views/master/Products.vue'), meta: { auth: true, permission: 'view-products' } },
        { path: 'master/categories', name: 'categories', component: () => import('@/views/master/Categories.vue'), meta: { auth: true, permission: 'view-categories' } },
        { path: 'master/units', name: 'units', component: () => import('@/views/master/Units.vue'), meta: { auth: true, permission: 'view-units' } },
        { path: 'master/suppliers', name: 'suppliers', component: () => import('@/views/master/Suppliers.vue'), meta: { auth: true, permission: 'view-suppliers' } },
        { path: 'master/customers', name: 'customers', component: () => import('@/views/master/Customers.vue'), meta: { auth: true, permission: 'view-customers' } },
        
        // Inventory
        { path: 'inventory/stocks', name: 'stock-levels', component: () => import('@/views/inventory/StockLevels.vue'), meta: { auth: true, permission: 'view-stocks' } },
        { path: 'inventory/movements', name: 'stock-movements', component: () => import('@/views/inventory/StockMovements.vue'), meta: { auth: true, permission: 'view-stock-movements' } },
        { path: 'inventory/adjustments', name: 'stock-adjustments', component: () => import('@/views/inventory/StockAdjustments.vue'), meta: { auth: true, permission: 'view-stock-adjustments' } },
        { path: 'inventory/alerts', name: 'inventory-alerts', component: () => import('@/views/inventory/InventoryAlerts.vue'), meta: { auth: true, permission: 'view-inventory-alerts' } },
        
        // Sales
        { path: 'sales/shifts', name: 'shifts', component: () => import('@/views/sales/ShiftManager.vue'), meta: { auth: true, permission: 'view-shifts' } },
        { path: 'sales/import', name: 'import-transactions', component: () => import('@/views/sales/ImportTransactions.vue'), meta: { auth: true, permission: ['create-orders', 'create-order'] } },
        { path: 'sales/orders', name: 'orders', component: () => import('@/views/sales/Orders.vue'), meta: { auth: true, permission: 'view-orders' } },
        { path: 'sales/orders/:id', name: 'order-detail', component: () => import('@/views/sales/OrderDetail.vue'), meta: { auth: true, permission: 'view-orders' } },
        { path: 'sales/returns', name: 'sales-returns', component: () => import('@/views/shared/Returns.vue'), meta: { auth: true, permission: 'view-sales-returns' }, props: { type: 'order' } },
        
        // Purchasing
        { path: 'purchasing/purchases', name: 'purchases', component: () => import('@/views/purchasing/Purchases.vue'), meta: { auth: true, permission: 'view-purchases' } },
        { path: 'purchasing/purchases/:id', name: 'purchase-detail', component: () => import('@/views/purchasing/PurchaseDetail.vue'), meta: { auth: true, permission: 'view-purchases' } },
        { path: 'purchasing/returns', name: 'purchase-returns', component: () => import('@/views/shared/Returns.vue'), meta: { auth: true, permission: 'view-purchase-returns' }, props: { type: 'purchase' } },
        { path: 'purchasing/procurement', name: 'purchasing-procurement', component: () => import('@/views/inventory/ProcurementRecommendations.vue'), meta: { auth: true, permission: 'view-procurement' } },
        
        // Finance
        { path: 'finance/accounts', name: 'accounts', component: () => import('@/views/finance/Accounts.vue'), meta: { auth: true, permission: 'view-accounts' } },
        { path: 'finance/transactions', name: 'transactions', component: () => import('@/views/finance/Transactions.vue'), meta: { auth: true, permission: 'view-transactions' } },
        { path: 'finance/closings', name: 'daily-closings', component: () => import('@/views/finance/DailyClosings.vue'), meta: { auth: true, permission: 'view-closings' } },
        
        // Reports
        { path: 'reports/recap', name: 'reports-recap', component: () => import('@/views/reports/Reports.vue'), meta: { auth: true, permission: 'view-reports' } },
        { path: 'reports/sales', name: 'reports-sales', component: () => import('@/views/reports/SalesDetailReport.vue'), meta: { auth: true, permission: 'view-report-sales' } },
        { path: 'reports/purchases', name: 'reports-purchases', component: () => import('@/views/reports/PurchaseReport.vue'), meta: { auth: true, permission: 'view-report-purchases' } },
        { path: 'reports/sales-returns', name: 'reports-sales-returns', component: () => import('@/views/reports/SalesReturnReport.vue'), meta: { auth: true, permission: 'view-report-returns' } },
        { path: 'reports/purchase-returns', name: 'reports-purchase-returns', component: () => import('@/views/reports/PurchaseReturnReport.vue'), meta: { auth: true, permission: 'view-report-returns' } },
        { path: 'reports/tax', name: 'reports-tax', component: () => import('@/views/reports/TaxReport.vue'), meta: { auth: true, permission: 'view-report-tax' } },
        { path: 'reports/tax-fixed', redirect: { name: 'reports-tax', query: { mode: 'fixed' } } },
        { path: 'reports/reconciliation', name: 'reports-reconciliation', component: () => import('@/views/reports/DpkadReconciliation.vue'), meta: { auth: true, permission: 'sync-dpkad' } },
        { path: 'reports/audit-logs', name: 'reports-audit', component: () => import('@/views/reports/AuditLog.vue'), meta: { auth: true, permission: 'view-audit-logs' } },
        
        // Settings
        { path: 'settings/profile', name: 'profile', component: () => import('@/views/settings/Profile.vue'), meta: { auth: true, permission: 'view-profile' } },
        { path: 'settings/tenant', name: 'business-profile', component: () => import('@/views/settings/BusinessProfile.vue'), meta: { auth: true, permission: 'view-business-profile' } },
        { path: 'settings/printer', name: 'printer-settings', component: () => import('@/views/settings/PrinterSettings.vue'), meta: { auth: true, permission: 'view-business-profile' } },
        { path: 'settings/users', name: 'users', component: () => import('@/views/settings/Users.vue'), meta: { auth: true, permission: 'manage-users' } },
        { path: 'settings/roles', name: 'roles', component: () => import('@/views/settings/Roles.vue'), meta: { auth: true, permission: 'manage-roles' } },
        { path: 'settings/promotions', name: 'promotions', component: () => import('@/views/settings/Promotions.vue'), meta: { auth: true, permission: 'view-promotions' } },
        { path: 'settings/database', name: 'database', component: () => import('@/views/settings/Database.vue'), meta: { auth: true, permission: 'manage-tenant-settings' } }
      ]
    },
    {
      path: '/sales/pos',
      name: 'pos',
      component: () => import('@/views/sales/POS.vue'),
      meta: { auth: true, permission: 'view-pos' }
    },
    {
      path: '/sales/pos/display',
      name: 'pos-display',
      component: () => import('@/views/sales/CustomerDisplay.vue')
    }
  ]
});

export function isCashierUser(user) {
  return (
    user?.attributes?.role === 'cashier' ||
    user?.attributes?.roles?.includes('cashier') ||
    user?.roles?.includes('cashier')
  );
}

export function getDefaultHomeRoute(user) {
  const perms = user?.attributes?.permissions || [];
  if (isCashierUser(user)) {
    if (perms.includes('view-pos')) return '/sales/pos';
    if (perms.includes('view-shifts')) return '/sales/shifts';
  }
  return '/dashboard';
}

function hasRoutePermission(permissions, required) {
  if (!required) return true;
  if (Array.isArray(required)) {
    return required.some((perm) => permissions.includes(perm));
  }
  return permissions.includes(required);
}

router.beforeEach(async (to) => {
  const authStore = useAuthStore();
  if (authStore.token && !authStore.user) {
    try {
      await authStore.fetchUser();
    } catch (error) {
      // invalid token is handled in auth store
    }
  }

  if (to.meta.auth && !authStore.isAuthenticated) {
    return '/login';
  }

  if (to.meta.guest && authStore.isAuthenticated) {
    return getDefaultHomeRoute(authStore.user);
  }

  if (to.meta.permission) {
    const permissions = authStore.user?.attributes?.permissions ?? null;

    if (permissions !== null && !hasRoutePermission(permissions, to.meta.permission)) {
      const fallback = getDefaultHomeRoute(authStore.user);
      if (to.path !== fallback) {
        return fallback;
      }
    }
  }

  // Guard: Kasir harus punya shift aktif sebelum masuk POS
  if (to.name === 'pos' && authStore.isAuthenticated && isCashierUser(authStore.user)) {
    try {
      const res = await shiftApi.getCurrent();
      const shift = res?.data?.data;
      if (!shift || shift.is_expired) {
        return { name: 'shifts' };
      }
    } catch (e) {
      // Jika gagal fetch (offline), biarkan masuk — POS punya mode offline
    }
  }

  return true;
});

export default router;
