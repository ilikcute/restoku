import Dexie from 'dexie';

export const db = new Dexie('RestokuV2');

// Skema Database Lokal
db.version(1).stores({
  products: 'id, category_id, code, name, is_active',
  categories: 'id, name, is_active',
  orders_queue: '++id, order_number, total_amount, synced, created_at',
  settings: 'key, value'
});

db.version(2).stores({
  products: 'id, category_id, code, name, is_active',
  categories: 'id, name, is_active',
  orders_queue: '++id, tenant_id, order_number, total_amount, synced, created_at',
  settings: 'key, value'
});

/**
 * Helper untuk menyimpan produk ke lokal
 */
export async function syncProductsToLocal(products) {
  const rawData = JSON.parse(JSON.stringify(products));
  return await db.products.bulkPut(rawData);
}

/**
 * Helper untuk menyimpan kategori ke lokal
 */
export async function syncCategoriesToLocal(categories) {
  const rawData = JSON.parse(JSON.stringify(categories));
  return await db.categories.bulkPut(rawData);
}

/**
 * Simpan pesanan ke queue offline (terikat pada tenant)
 */
export async function saveOrderOffline(orderData, tenantId = null) {
  return await db.orders_queue.add({
    ...orderData,
    tenant_id: tenantId,
    synced: 0,
    sync_error: null,
    created_at: new Date().toISOString()
  });
}

/**
 * Ambil semua pesanan yang belum disinkronkan untuk tenant aktif
 */
export async function getPendingOrders(tenantId = null) {
  const pending = await db.orders_queue.where('synced').equals(0).toArray();
  if (tenantId == null) {
    return pending;
  }
  return pending.filter((order) => order.tenant_id == null || String(order.tenant_id) === String(tenantId));
}

/**
 * Tandai pesanan sebagai sudah tersinkron
 */
export async function markOrderSynced(id) {
  return await db.orders_queue.update(id, { synced: 1, sync_error: null });
}

/**
 * Tandai pesanan offline gagal permanen (mis. ditolak validasi server) agar tidak hilang diam-diam
 */
export async function markOrderFailed(id, reason = '') {
  return await db.orders_queue.update(id, { synced: -1, sync_error: reason });
}

/**
 * Bersihkan cache produk/kategori lokal saat logout agar data antar tenant tidak bocor
 */
export async function clearLocalCache() {
  await Promise.all([
    db.products.clear(),
    db.categories.clear(),
    db.settings.clear()
  ]);
}
