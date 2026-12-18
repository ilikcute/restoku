<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cache permissions agar tidak ada data lama
        app()->make('cache')->forget('spatie.permission.cache');

        // ==================== PERMISSIONS ====================
        $permissions = [
            // Dashboard
            'view-dashboard',
            'view-dashboard-stats',

            // Master Data
            'view-master-data',
            'create-master-data',
            'edit-master-data',
            'delete-master-data',
            'view-products',
            'create-products',
            'edit-products',
            'delete-products',
            'view-categories',
            'create-categories',
            'edit-categories',
            'delete-categories',
            'view-units',
            'create-units',
            'edit-units',
            'delete-units',
            'view-suppliers',
            'create-suppliers',
            'edit-suppliers',
            'delete-suppliers',
            'view-customers',
            'create-customers',
            'edit-customers',
            'delete-customers',
            'view-promotions',
            'create-promotions',
            'edit-promotions',
            'delete-promotions',

            // POS & Sales
            'view-pos',
            'create-order',
            'create-orders',
            'edit-order',
            'delete-order',
            'view-orders',
            'view-order-receipt',
            'view-sales',
            'view-sales-returns',
            'view-shifts',
            'manage-shifts',

            // Inventory & Stok
            'view-inventory',
            'view-stocks',
            'view-stock-adjustments',
            'create-stock-adjustment',
            'process-inventory-adjustments',
            'view-stock-movements',
            'view-procurement',
            'view-inventory-recommendations',
            'view-inventory-alerts',
            'view-purchasing',
            'view-purchases',
            'create-purchases',
            'view-purchase-pdf',
            'view-purchase-returns',
            'process-returns',

            // Finance & Closing
            'view-finance',
            'view-accounts',
            'manage-accounts',
            'view-transactions',
            'view-finance-transactions',
            'create-finance-transactions',
            'view-finance-categories',
            'view-closings',
            'manage-daily-closings',
            'create-expense',
            'create-income',
            'view-reports',
            'view-report-sales',
            'view-report-purchases',
            'view-report-returns',
            'view-report-tax',
            'view-report-inventory',
            'export-reports',
            'view-audit-logs',

            // Settings & User Management
            'view-settings',
            'view-business-profile',
            'manage-tenant-settings',
            'view-users',
            'create-users',
            'edit-users',
            'delete-users',
            'manage-users',
            'manage-roles',
            'manage-roles-permissions',
            'view-profile',
            'edit-profile',
            'sync-dpkad',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // ==================== ROLES ====================
        // Admin - Full Access
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->syncPermissions(Permission::all());

        // Manager
        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions([
            'view-dashboard',
            'view-master-data',
            'view-products',
            'view-categories',
            'view-suppliers',
            'view-customers',
            'view-pos',
            'create-order',
            'view-orders',
            'view-sales',
            'view-inventory',
            'view-stocks',
            'view-purchases',
            'view-finance',
            'view-closings',
            'view-reports',
            'view-report-sales',
            'view-settings',
            'view-profile',
            'edit-profile',
        ]);

        // Cashier - Operasional kasir harian (POS, Shift, Pesanan, Retur Penjualan & Profil)
        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions([
            'view-dashboard',
            'view-dashboard-stats',
            'view-pos',
            'view-shifts',
            'manage-shifts',
            'view-sales',
            'view-orders',
            'create-order',
            'create-orders',
            'view-order-receipt',
            'view-sales-returns',
            'view-products',
            'view-customers',
            'create-customers',
            'view-profile',
            'edit-profile',
        ]);

        $this->command->info('✅ Role & Permission berhasil dibuat!');
    }
}
