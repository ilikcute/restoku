<?php

use App\Models\Account;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Repositories\ReportRepository;
use App\Repositories\ShiftRepository;
use App\Services\DpkadSyncService;
use App\Services\InventoryService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('finding 1 & 2: order and purchase number generation extract sequence safely', function () {
    $tenant1 = Tenant::factory()->create();
    $tenant2 = Tenant::factory()->create();

    $orderService = app(OrderService::class);
    $inventoryService = app(InventoryService::class);

    $ord1 = $orderService->generateOrderNumber($tenant1->id);
    $ord2 = $orderService->generateOrderNumber($tenant2->id);
    expect($ord1)->toBe('ORD-'.date('ymd').'-0001')
        ->and($ord2)->toBe('ORD-'.date('ymd').'-0001');

    $pur1 = $inventoryService->generatePurchaseNumber($tenant1->id);
    $pur2 = $inventoryService->generatePurchaseNumber($tenant2->id);
    expect($pur1)->toBe('PUR-'.date('ymd').'-0001')
        ->and($pur2)->toBe('PUR-'.date('ymd').'-0001');
});

test('finding 3: profit calculation in report repository subtracts discount from net sales', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $shift = Shift::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $user->id]);

    // Order gross: 100.000, discount: 20.000, net: 80.000
    $order = Order::create([
        'tenant_id' => $tenant->id,
        'shift_id' => $shift->id,
        'user_id' => $user->id,
        'order_number' => 'ORD-DISC-01',
        'subtotal' => 100000,
        'discount_amount' => 20000,
        'tax_amount' => 0,
        'service_charge' => 0,
        'total_amount' => 80000,
        'paid_amount' => 80000,
        'payment_method' => 'cash',
        'status' => 'completed',
        'created_at' => now(),
    ]);

    $product = Product::factory()->create(['tenant_id' => $tenant->id, 'cost_price' => 50000]);
    OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'cost_price' => 50000,
        'price' => 100000,
        'quantity' => 1,
        'subtotal' => 80000,
        'discount_amount' => 20000,
    ]);

    $reportRepo = app(ReportRepository::class);
    $today = now()->format('Y-m-d');
    $data = $reportRepo->getReportData($tenant->id, $today, $today);

    // net_sales must be 80.000 (100.000 subtotal - 20.000 discount)
    expect((float) $data['sales']->net_sales)->toBe(80000.0)
        ->and((float) $data['gross_profit'])->toBe(30000.0); // 80.000 net - 50.000 cogs
});

test('finding 4: sales returns of previous orders link refund to active shift expected cash', function () {
    $tenant = Tenant::factory()->create();
    $cashier = User::factory()->cashier()->create(['tenant_id' => $tenant->id]);
    $account = Account::factory()->create(['tenant_id' => $tenant->id, 'balance' => 500000]);

    // Yesterday's closed shift and order
    $yesterdayShift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $cashier->id,
        'status' => 'closed',
    ]);

    $product = Product::factory()->create(['tenant_id' => $tenant->id, 'price' => 50000]);
    $order = Order::create([
        'tenant_id' => $tenant->id,
        'shift_id' => $yesterdayShift->id,
        'user_id' => $cashier->id,
        'order_number' => 'ORD-OLD-01',
        'subtotal' => 50000,
        'total_amount' => 50000,
        'paid_amount' => 50000,
        'payment_method' => 'cash',
        'status' => 'completed',
    ]);
    $orderItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'price' => 50000,
        'cost_price' => 25000,
        'quantity' => 1,
        'subtotal' => 50000,
    ]);

    // Today's open shift: starting cash 100.000
    $todayShift = Shift::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $cashier->id,
        'status' => 'open',
        'starting_cash' => 100000,
        'total_sales' => 0,
        'cash_sales' => 0,
    ]);

    // Process return of the old order today
    $inventoryService = app(InventoryService::class);
    $inventoryService->processOrderReturn($order, [
        ['order_item_id' => $orderItem->id, 'quantity' => 1],
    ], $cashier->id, $account->id);

    // Verify refund transaction is associated with today's shift
    $refundTx = Transaction::where('shift_id', $todayShift->id)
        ->where('type', 'expense')
        ->where('reference_type', Order::class)
        ->first();
    expect($refundTx)->not->toBeNull()
        ->and((float) $refundTx->amount)->toBe(50000.0);

    // Close today's shift
    $shiftRepo = app(ShiftRepository::class);
    $closedShift = $shiftRepo->closeShift($tenant->id, $cashier->id, [
        'ending_cash' => 50000, // 100.000 starting cash - 50.000 refund = exactly 50.000
        'notes' => 'Tutup shift',
    ]);

    // Expected cash must be 50.000 (100.000 starting - 50.000 refund), difference 0
    expect((float) $closedShift->total_expected)->toBe(50000.0)
        ->and((float) $closedShift->difference)->toBe(0.0);
});

test('finding 5: dpkad sync uses safe transaction', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $shift = Shift::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $user->id]);

    $order = Order::create([
        'tenant_id' => $tenant->id,
        'shift_id' => $shift->id,
        'user_id' => $user->id,
        'order_number' => 'ORD-DPKAD-TX-01',
        'subtotal' => 100000,
        'tax_amount' => 1000,
        'service_charge' => 1000,
        'total_amount' => 102000,
        'paid_amount' => 102000,
        'payment_method' => 'cash',
        'status' => 'completed',
    ]);

    $syncService = app(DpkadSyncService::class);
    $result = $syncService->syncOrders([$order->id]);

    expect($result['synced_count'])->toBe(1)
        ->and($order->fresh()->is_synced_to_dpkad)->toBeTrue();
});
