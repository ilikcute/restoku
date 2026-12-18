<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\ExpenseCategory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Purchase;
use App\Models\Shift;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\Unit;
use App\Models\User;
use App\Repositories\InventoryRepository;
use App\Repositories\ReportRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ShiftRepository;
use App\Services\OrderService;
use App\Services\ProductImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('order checkout accepts qris and transfer, enforces promo max_discount, rounds fractional totals, and nets split cash_amount', function () {
    $tenant = Tenant::factory()->create();
    $cashier = User::factory()->cashier()->create(['tenant_id' => $tenant->id]);
    Permission::findOrCreate('create-orders');
    $cashier->givePermissionTo('create-orders');

    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $cashier->id,
        'status' => 'open',
    ]);
    $account = Account::factory()->create(['tenant_id' => $tenant->id, 'balance' => 0]);
    $product = Product::factory()->create([
        'tenant_id' => $tenant->id,
        'price' => 100000,
        'tax_rate' => 0,
        'service_charge_rate' => 0,
        'stock_type' => 'untrackable',
    ]);

    // 1. Rounding fractional amounts cleanly (12000.50 -> +999.50 = 13000)
    expect(OrderService::calculateRounding(12000.50))->toBe(999.5)
        ->and(OrderService::calculateRounding(12000.00))->toBe(0.0);

    // 2. Promotion max_discount cap
    Promotion::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => 'discount_percentage',
        'discount_value' => 50,
        'max_discount' => 15000,
        'applicable_type' => 'all',
        'is_active' => true,
    ]);

    $totals = app(OrderService::class)->calculateOrderTotals(
        [['product_id' => $product->id, 'quantity' => 1]],
        'regular',
        $tenant->id
    );
    expect($totals['discount_total'])->toBe(15000.0)
        ->and($totals['grand_total'])->toBe(85000.0)
        ->and($totals['promotion_id'])->not->toBeNull();

    // 3. QRIS payment accepted
    $qrisResponse = $this->actingAs($cashier, 'sanctum')->postJson('/api/v1/orders', [
        'idempotency_key' => (string) Str::uuid(),
        'account_id' => $account->id,
        'payment_method' => 'qris',
        'paid_amount' => 85000,
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ]);
    $qrisResponse->assertCreated()->assertJsonPath('data.payment_method', 'qris');

    // 4. Transfer payment accepted
    $transferResponse = $this->actingAs($cashier, 'sanctum')->postJson('/api/v1/orders', [
        'idempotency_key' => (string) Str::uuid(),
        'account_id' => $account->id,
        'payment_method' => 'transfer',
        'paid_amount' => 85000,
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ]);
    $transferResponse->assertCreated()->assertJsonPath('data.payment_method', 'transfer');

    // 5. Split payment nets change from cash_amount (tagihan 85k, non-cash 50k, cash 50k -> change 15k, net cash 35k)
    $splitResponse = $this->actingAs($cashier, 'sanctum')->postJson('/api/v1/orders', [
        'idempotency_key' => (string) Str::uuid(),
        'account_id' => $account->id,
        'payment_method' => 'split',
        'paid_amount' => 100000,
        'cash_amount' => 50000,
        'non_cash_amount' => 50000,
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ]);
    $splitResponse->assertCreated();
    $splitOrder = Order::find($splitResponse->json('data.id'));
    expect((float) $splitOrder->change_amount)->toBe(15000.0)
        ->and((float) $splitOrder->cash_amount)->toBe(35000.0)
        ->and((float) $splitOrder->non_cash_amount)->toBe(50000.0);
});

test('cancelling a completed order restores stock and account balance, and closeShift counts split cash and excludes cancelled orders', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    Permission::findOrCreate('create-orders');
    Permission::findOrCreate('edit-order');
    $user->givePermissionTo(['create-orders', 'edit-order']);

    $shift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'starting_cash' => 100000,
        'status' => 'open',
    ]);
    $account = Account::factory()->create(['tenant_id' => $tenant->id, 'balance' => 500000]);
    $product = Product::factory()->create([
        'tenant_id' => $tenant->id,
        'price' => 50000,
        'tax_rate' => 0,
        'service_charge_rate' => 0,
        'stock_type' => 'trackable',
    ]);
    Stock::create(['tenant_id' => $tenant->id, 'product_id' => $product->id, 'current_stock' => 10]);

    // Order 1: Split payment (total 100k: 40k cash + 60k non-cash)
    $order1Res = $this->actingAs($user, 'sanctum')->postJson('/api/v1/orders', [
        'idempotency_key' => (string) Str::uuid(),
        'account_id' => $account->id,
        'payment_method' => 'split',
        'paid_amount' => 100000,
        'cash_amount' => 40000,
        'non_cash_amount' => 60000,
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
    ]);
    $order1Res->assertCreated();

    // Order 2: Cash 50k -> then cancelled
    $order2Res = $this->actingAs($user, 'sanctum')->postJson('/api/v1/orders', [
        'idempotency_key' => (string) Str::uuid(),
        'account_id' => $account->id,
        'payment_method' => 'cash',
        'paid_amount' => 50000,
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ]);
    $order2Res->assertCreated();
    $order2Id = $order2Res->json('data.id');

    expect((float) Stock::where('product_id', $product->id)->value('current_stock'))->toBe(7.0)
        ->and((float) $account->fresh()->balance)->toBe(650000.0);

    // Cancel Order 2
    $this->actingAs($user, 'sanctum')
        ->patchJson("/api/v1/orders/{$order2Id}/status", ['status' => 'cancelled'])
        ->assertOk();

    // Cannot mutate already cancelled order
    $this->actingAs($user, 'sanctum')
        ->patchJson("/api/v1/orders/{$order2Id}/status", ['status' => 'completed'])
        ->assertStatus(422);

    expect((float) Stock::where('product_id', $product->id)->value('current_stock'))->toBe(8.0)
        ->and((float) $account->fresh()->balance)->toBe(600000.0);

    // Close shift: only Order 1 counts -> cash_sales=40k, non_cash_sales=60k, expected=100k+40k=140k
    $closedShift = app(ShiftRepository::class)->closeShift($tenant->id, $user->id, ['ending_cash' => 140000]);
    expect((float) $closedShift->cash_sales)->toBe(40000.0)
        ->and((float) $closedShift->non_cash_sales)->toBe(60000.0)
        ->and((float) $closedShift->total_expected)->toBe(140000.0)
        ->and((float) $closedShift->difference)->toBe(0.0);
});

test('printer settings reject arbitrary file paths and loopback or metadata hosts while allowing safe printer targets', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    Permission::findOrCreate('manage-tenant-settings');
    $admin->givePermissionTo('manage-tenant-settings');

    // Reject LFI paths
    $this->actingAs($admin, 'sanctum')->putJson('/api/v1/settings/printer', [
        'use_default' => false,
        'connection_type' => 'file',
        'address' => '/etc/passwd',
    ])->assertUnprocessable()->assertJsonValidationErrors(['address']);

    $this->actingAs($admin, 'sanctum')->putJson('/api/v1/settings/printer/kitchen', [
        'kitchen_connection_type' => 'file',
        'kitchen_address' => '../../.env',
    ])->assertUnprocessable()->assertJsonValidationErrors(['kitchen_address']);

    // Reject SSRF targets
    foreach (['127.0.0.1', '169.254.169.254', 'localhost', '0.0.0.0'] as $blockedHost) {
        $this->actingAs($admin, 'sanctum')->putJson('/api/v1/settings/printer', [
            'use_default' => false,
            'connection_type' => 'network',
            'address' => $blockedHost,
            'port' => 9100,
        ])->assertUnprocessable()->assertJsonValidationErrors(['address']);
    }

    // Allow safe device & LAN IP
    $this->actingAs($admin, 'sanctum')->putJson('/api/v1/settings/printer', [
        'use_default' => false,
        'connection_type' => 'file',
        'address' => 'LPT1',
    ])->assertOk();

    $this->actingAs($admin, 'sanctum')->putJson('/api/v1/settings/printer', [
        'use_default' => false,
        'connection_type' => 'network',
        'address' => '192.168.1.50',
        'port' => 9100,
    ])->assertOk();
});

test('enforces cross-tenant isolation on DPKAD sync, promotions, admin role protection, and write RBAC', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);
    $adminB = User::factory()->admin()->create(['tenant_id' => $tenantB->id]);

    foreach (['view-reports', 'sync-dpkad', 'create-promotions', 'view-products'] as $perm) {
        Permission::findOrCreate($perm);
    }
    $adminA->givePermissionTo(['view-reports', 'sync-dpkad', 'create-promotions']);

    // Cross-tenant DPKAD sync ignores Tenant B orders
    $shiftB = Shift::factory()->create(['tenant_id' => $tenantB->id, 'user_id' => $adminB->id]);
    $orderB = Order::factory()->create([
        'tenant_id' => $tenantB->id,
        'shift_id' => $shiftB->id,
        'user_id' => $adminB->id,
        'status' => 'completed',
    ]);

    $this->actingAs($adminA, 'sanctum')
        ->postJson('/api/v1/reports/sync-dpkad', ['order_ids' => [$orderB->id]])
        ->assertOk()
        ->assertJsonPath('data.synced_count', 0);

    // Cross-tenant promotion product_ids rejected
    $productB = Product::factory()->create(['tenant_id' => $tenantB->id]);
    $this->actingAs($adminA, 'sanctum')
        ->postJson('/api/v1/promotions', [
            'title' => 'Cross Tenant Promo',
            'type' => 'discount_fixed',
            'discount_value' => 5000,
            'applicable_type' => 'products',
            'product_ids' => [$productB->id],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['product_ids.0']);

    // Admin role permissions cannot be wiped/modified
    $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
    expect(fn () => app(RoleRepository::class)->update($adminRole->id, ['permissions' => []]))
        ->toThrow(Exception::class, 'Cannot modify admin role permissions.');

    // Read-only user with only view-products gets 403 on write endpoints
    $viewer = User::factory()->cashier()->create(['tenant_id' => $tenantA->id]);
    $viewer->givePermissionTo('view-products');
    $categoryA = Category::factory()->create(['tenant_id' => $tenantA->id]);
    $unitA = Unit::factory()->create(['tenant_id' => $tenantA->id]);
    $productA = Product::factory()->create(['tenant_id' => $tenantA->id, 'category_id' => $categoryA->id, 'unit_id' => $unitA->id]);

    $this->actingAs($viewer, 'sanctum')
        ->postJson('/api/v1/products', [
            'name' => 'Unauthorized',
            'category_id' => $categoryA->id,
            'unit_id' => $unitA->id,
            'price' => 10000,
        ])
        ->assertForbidden();

    $this->actingAs($viewer, 'sanctum')
        ->deleteJson("/api/v1/products/{$productA->id}")
        ->assertForbidden();
});

test('credit purchase does not deduct account balance, backdated finance transaction preserves date, and P&L excludes purchase and order expenses', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    foreach (['create-purchases', 'create-finance-transactions'] as $perm) {
        Permission::findOrCreate($perm);
    }
    $admin->givePermissionTo(['create-purchases', 'create-finance-transactions']);

    $account = Account::factory()->create(['tenant_id' => $tenant->id, 'balance' => 1000000]);
    $supplier = Supplier::factory()->create(['tenant_id' => $tenant->id]);
    $product = Product::factory()->create(['tenant_id' => $tenant->id, 'cost_price' => 10000]);
    $expCat = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id]);

    // 1. Credit purchase with account_id still supplied must NOT deduct account balance
    $this->actingAs($admin, 'sanctum')->postJson('/api/v1/purchases', [
        'supplier_id' => $supplier->id,
        'payment_method' => 'credit',
        'account_id' => $account->id,
        'purchase_date' => now()->toDateString(),
        'items' => [['product_id' => $product->id, 'quantity' => 5, 'cost_price' => 10000]],
    ])->assertCreated();

    expect((float) $account->fresh()->balance)->toBe(1000000.0);

    // 2. Backdated operational expense preserves transaction_date
    $backdate = now()->subDays(3)->toDateString();
    $txRes = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/finance/transactions', [
        'account_id' => $account->id,
        'expense_category_id' => $expCat->id,
        'type' => 'expense',
        'amount' => 25000,
        'description' => 'Listrik bulan lalu',
        'transaction_date' => $backdate,
    ]);
    $txRes->assertCreated();
    expect(Transaction::find($txRes->json('data.id'))->transaction_date->toDateString())->toBe($backdate);

    // 3. P&L report excludes Purchase & Order expenses from operational expenses
    $today = now()->toDateString();
    Transaction::create([
        'tenant_id' => $tenant->id,
        'account_id' => $account->id,
        'user_id' => $admin->id,
        'transaction_number' => 'TRX-PUR-1',
        'transaction_date' => $today,
        'type' => 'expense',
        'amount' => 200000,
        'description' => 'Purchase payment',
        'reference_type' => Purchase::class,
        'reference_id' => 1,
    ]);
    Transaction::create([
        'tenant_id' => $tenant->id,
        'account_id' => $account->id,
        'user_id' => $admin->id,
        'transaction_number' => 'TRX-OP-1',
        'transaction_date' => $today,
        'type' => 'expense',
        'amount' => 30000,
        'description' => 'Operational expense',
    ]);

    $report = app(ReportRepository::class)->getReportData($tenant->id, $today, $today);
    expect($report['expenses'])->toBe(30000.0);
});

test('product import preserves stock_type, decimal price, and alphanumeric SKU', function () {
    $tenant = Tenant::factory()->create();

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray([
        ['code', 'name', 'category', 'unit', 'price', 'cost_price', 'stock_type', 'is_active'],
        ['100-AB', 'Kopi Susu', 'Minuman', 'Cup', '15000.00', '15.000,50', 'trackable', 'true'],
    ], null, 'A1');

    $tmpPath = tempnam(sys_get_temp_dir(), 'prod_import_').'.xlsx';
    (new Xlsx($spreadsheet))->save($tmpPath);

    try {
        $uploaded = new UploadedFile($tmpPath, 'products.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $result = app(ProductImportService::class)->import($uploaded, $tenant->id);

        expect($result['success_count'])->toBe(1)
            ->and($result['errors'])->toBeEmpty();

        $product = Product::where('tenant_id', $tenant->id)->where('code', '100-AB')->first();
        expect($product)->not->toBeNull()
            ->and((float) $product->price)->toBe(15000.0)
            ->and((float) $product->cost_price)->toBe(15000.5)
            ->and($product->stock_type)->toBe('trackable')
            ->and((bool) $product->is_active)->toBeTrue();
    } finally {
        @unlink($tmpPath);
    }
});

test('stock adjustment persists reason, debits account with expense category on loss, and movements include initial stock', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    Permission::findOrCreate('process-inventory-adjustments');
    $admin->givePermissionTo('process-inventory-adjustments');

    $account = Account::factory()->create(['tenant_id' => $tenant->id, 'balance' => 500000, 'is_active' => true]);
    $product = Product::factory()->create([
        'tenant_id' => $tenant->id,
        'cost_price' => 10000,
        'stock_type' => 'trackable',
    ]);
    Stock::create(['tenant_id' => $tenant->id, 'product_id' => $product->id, 'current_stock' => 10]);
    StockMovement::create([
        'tenant_id' => $tenant->id,
        'product_id' => $product->id,
        'user_id' => $admin->id,
        'type' => 'initial',
        'quantity' => 10,
        'previous_stock' => 0,
        'new_stock' => 10,
        'notes' => 'Stok awal',
    ]);

    $response = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/inventory/adjustments', [
        'status' => 'A',
        'notes' => 'Opname bulanan',
        'items' => [
            ['product_id' => $product->id, 'actual_stock' => 7, 'reason' => 'Barang rusak'],
        ],
    ]);

    $response->assertCreated();
    $this->assertDatabaseHas('stock_adjustment_items', [
        'product_id' => $product->id,
        'reason' => 'Barang rusak',
    ]);

    // Loss = 3 * 10000 = 30000 -> account balance 470000, expense_category_id populated
    expect((float) $account->fresh()->balance)->toBe(470000.0);
    $lossTx = Transaction::where('tenant_id', $tenant->id)->where('type', 'expense')->first();
    expect($lossTx)->not->toBeNull()
        ->and($lossTx->expense_category_id)->not->toBeNull();

    // Movement summary counts initial stock (10) minus adjustment_out (3) = final_balance 7
    $today = now()->toDateString();
    $movements = app(InventoryRepository::class)->getMovements($tenant->id, $today, $today, null, null);
    $row = $movements->firstWhere('product_id', $product->id);
    expect($row['initial_balance'])->toBe(10.0)
        ->and($row['adjustment'])->toBe(-3.0)
        ->and($row['final_balance'])->toBe(7.0);
});

test('order search q, product unit_id filter, duplicate tenant registration, forgot-password, and malformed backup import work safely', function () {
    $tenant = Tenant::factory()->create(['name' => 'Warung Nusantara', 'slug' => 'warung-nusantara']);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    foreach (['view-orders', 'view-products', 'manage-tenant-settings'] as $perm) {
        Permission::findOrCreate($perm);
    }
    $admin->givePermissionTo(['view-orders', 'view-products', 'manage-tenant-settings']);

    // 1. Order search q filter
    $shift = Shift::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $admin->id]);
    Order::factory()->create(['tenant_id' => $tenant->id, 'shift_id' => $shift->id, 'user_id' => $admin->id, 'order_number' => 'ORD-FIND-999', 'customer_name' => 'Budi Santoso']);
    Order::factory()->create(['tenant_id' => $tenant->id, 'shift_id' => $shift->id, 'user_id' => $admin->id, 'order_number' => 'ORD-OTHER-111', 'customer_name' => 'Siti Aminah']);

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/orders?q=Budi')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.order_number', 'ORD-FIND-999');

    // 2. Product unit_id filter
    $unitPcs = Unit::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Pcs']);
    $unitBox = Unit::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Box']);
    Product::factory()->create(['tenant_id' => $tenant->id, 'unit_id' => $unitPcs->id, 'name' => 'Item Pcs']);
    Product::factory()->create(['tenant_id' => $tenant->id, 'unit_id' => $unitBox->id, 'name' => 'Item Box']);

    $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/products?unit_id='.$unitBox->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.name', 'Item Box');

    // 3. Duplicate tenant name registration generates unique slug
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $this->postJson('/api/v1/auth/register', [
        'tenant_name' => 'Warung Nusantara',
        'name' => 'Owner Dua',
        'email' => 'owner2@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'device_name' => 'Test Device',
    ])->assertCreated();
    expect(Tenant::where('slug', 'warung-nusantara-1')->exists())->toBeTrue();

    // 4. Forgot password does not crash with RouteNotFoundException
    Notification::fake();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => $admin->email])
        ->assertOk();

    // 5. Malformed backup JSON returns 422 without leaking stack/internal errors
    $badFile = UploadedFile::fake()->createWithContent('bad.json', json_encode([
        'tenant' => ['name' => 'Test'],
        'products' => [['price' => 1000]], // missing code & name
    ]));
    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/v1/database/import', ['file' => $badFile])
        ->assertStatus(422);
});
