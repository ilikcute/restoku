<?php

namespace App\Repositories;

use App\Events\OrderCreated;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PendingOrder;
use App\Models\Shift;
use App\Models\Transaction;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\PrinterService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OrderRepository
{
    public function __construct(
        protected InventoryService $inventoryService,
        protected PrinterService $printerService,
        protected OrderService $orderService,
    ) {}

    public function getAllByTenant(int $tenantId, int $perPage = 20, ?string $status = null, ?string $search = null)
    {
        $query = Order::where('tenant_id', $tenantId)
            ->with(['items.product', 'user']);

        if ($status) {
            $statuses = array_filter(array_map('trim', explode(',', $status)));
            if (! empty($statuses)) {
                $query->whereIn('status', $statuses);
            }
        }

        if ($search !== null && trim($search) !== '') {
            $term = trim($search);
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'like', "%{$term}%")
                    ->orWhere('customer_name', 'like', "%{$term}%");
            });
        }

        return $query->latest()->paginate($perPage);
    }

    public function updateStatus(Order $order, string $newStatus, int $userId): Order
    {
        return DB::transaction(function () use ($order, $newStatus, $userId) {
            $locked = Order::where('id', $order->id)
                ->with(['items', 'shift'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'cancelled') {
                throw new \Exception('Order yang sudah dibatalkan tidak dapat diubah statusnya.', 422);
            }

            $previousStatus = $locked->status;
            $locked->update(['status' => $newStatus]);

            if ($previousStatus === 'completed' && $newStatus === 'cancelled') {
                // Kembalikan stok yang belum diretur
                foreach ($locked->items as $item) {
                    $remainingQty = max(0, (float) $item->quantity - (float) ($item->return_quantity ?? 0));
                    if ($remainingQty > 0) {
                        $this->inventoryService->updateStock(
                            $locked->tenant_id,
                            $item->product_id,
                            $remainingQty,
                            'in',
                            $userId,
                            Order::class,
                            $locked->id,
                            "Pembatalan Order: {$locked->order_number}"
                        );
                    }
                }

                // Balik transaksi pemasukan asli (dikurangi yang sudah pernah direfund)
                $refundAmount = max(0.0, (float) $locked->total_amount - (float) ($locked->total_return ?? 0));
                if ($refundAmount > 0) {
                    $originalTx = Transaction::where('tenant_id', $locked->tenant_id)
                        ->where('reference_type', Order::class)
                        ->where('reference_id', $locked->id)
                        ->where('type', 'income')
                        ->first();

                    if ($originalTx) {
                        $this->inventoryService->recordTransaction(
                            $locked->tenant_id,
                            $originalTx->account_id,
                            $userId,
                            'expense',
                            $refundAmount,
                            "Pembatalan Order: {$locked->order_number}",
                            Order::class,
                            $locked->id,
                            null,
                            null,
                            $locked->shift_id
                        );
                    }
                }

                // Kurangi counter shift jika shift masih terbuka
                if ($locked->shift && $locked->shift->status === 'open') {
                    $shift = Shift::where('id', $locked->shift->id)->lockForUpdate()->first();
                    if ($shift) {
                        $cashPortion = (float) $locked->cash_amount;
                        $nonCashPortion = (float) $locked->non_cash_amount;
                        if ($cashPortion == 0.0 && $nonCashPortion == 0.0) {
                            if ($locked->payment_method === 'cash') {
                                $cashPortion = (float) $locked->total_amount;
                            } else {
                                $nonCashPortion = (float) $locked->total_amount;
                            }
                        }

                        $shift->update([
                            'total_sales' => max(0, (float) $shift->total_sales - (float) $locked->total_amount),
                            'cash_sales' => max(0, (float) $shift->cash_sales - $cashPortion),
                            'non_cash_sales' => max(0, (float) $shift->non_cash_sales - $nonCashPortion),
                        ]);
                    }
                }
            }

            return $locked->load(['items.product', 'user', 'shift']);
        });
    }

    public function processOrder(int $tenantId, int $userId, Shift $shift, array $validated, string $idempotencyKey)
    {
        $lockKey = 'order:'.$tenantId.':'.$idempotencyKey;

        $existingOrder = Order::where('tenant_id', $tenantId)
            ->where('idempotency_key', $idempotencyKey)
            ->with(['items.product', 'user', 'shift'])
            ->first();

        if ($existingOrder) {
            return ['status' => 'existing', 'order' => $existingOrder];
        }

        $lock = Cache::lock($lockKey, 60);

        if (! $lock->get()) {
            $existingOrder = Order::where('tenant_id', $tenantId)
                ->where('idempotency_key', $idempotencyKey)
                ->with(['items.product', 'user', 'shift'])
                ->first();

            if ($existingOrder) {
                return ['status' => 'existing', 'order' => $existingOrder];
            }

            throw new \Exception('Transaksi ini sedang diproses. Mohon tunggu sebentar atau refresh halaman jika order tidak muncul.', 409);
        }

        try {
            return DB::transaction(function () use ($validated, $tenantId, $userId, $shift, $idempotencyKey) {
                $existingOrder = Order::where('tenant_id', $tenantId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existingOrder) {
                    return ['status' => 'existing', 'order' => $existingOrder->load(['items.product', 'user', 'shift'])];
                }

                $orderType = $validated['order_type'] ?? 'regular';
                $totals = $this->orderService->calculateOrderTotals($validated['items'], $orderType, $tenantId);

                $paidAmount = $validated['paid_amount'] ?? 0;
                $changeAmount = $paidAmount - $totals['grand_total'];
                $cashAmount = 0.0;
                $nonCashAmount = 0.0;

                if ($validated['payment_method'] === 'cash') {
                    if ($changeAmount < 0) {
                        throw new \Exception('Uang pembayaran tidak boleh kurang dari total tagihan (Rp '.number_format($totals['grand_total'], 0, ',', '.').').', 422);
                    }
                    $cashAmount = $totals['grand_total'];
                } elseif ($validated['payment_method'] === 'split') {
                    $rawCashAmount = (float) ($validated['cash_amount'] ?? 0);
                    $nonCashAmount = (float) ($validated['non_cash_amount'] ?? 0);
                    $totalSplit = $rawCashAmount + $nonCashAmount;

                    if ($totalSplit < $totals['grand_total']) {
                        throw new \Exception('Total kombinasi split payment (Rp '.number_format($totalSplit, 0, ',', '.').') kurang dari total tagihan (Rp '.number_format($totals['grand_total'], 0, ',', '.').').', 422);
                    }
                    $paidAmount = $totalSplit;
                    $changeAmount = max(0, $paidAmount - $totals['grand_total']);
                    $cashAmount = max(0, $rawCashAmount - $changeAmount);
                } else {
                    $paidAmount = $totals['grand_total'];
                    $changeAmount = 0;
                    $nonCashAmount = $totals['grand_total'];
                }

                $orderNumber = $this->orderService->generateOrderNumber($tenantId);

                $order = Order::create([
                    'tenant_id' => $tenantId,
                    'shift_id' => $shift->id,
                    'user_id' => $userId,
                    'customer_id' => $validated['customer_id'] ?? null,
                    'order_number' => $orderNumber,
                    'idempotency_key' => $idempotencyKey,
                    'customer_name' => $validated['customer_name'] ?? (
                        ! empty($validated['customer_id'])
                            ? Customer::find($validated['customer_id'])?->name
                            : ($validated['order_type'] ?? 'Regular')
                    ),
                    'table_number' => $validated['table_number'] ?? null,
                    'subtotal' => $totals['subtotal'] + $totals['discount_total'],
                    'discount_amount' => $totals['discount_total'],
                    'service_charge' => $totals['service_total'],
                    'tax_amount' => $totals['tax_total'],
                    'rounding' => $totals['rounding'],
                    'total_amount' => $totals['grand_total'],
                    'paid_amount' => $paidAmount,
                    'change_amount' => $changeAmount,
                    'payment_method' => $validated['payment_method'],
                    'cash_amount' => $cashAmount,
                    'non_cash_amount' => $nonCashAmount,
                    'status' => 'completed',
                    'notes' => $validated['notes'] ?? null,
                ]);

                // Simpan items dan promosi masing-masing item
                foreach ($totals['items'] as $itemData) {
                    $appliedPromos = $itemData['applied_promotions'] ?? [];
                    unset($itemData['applied_promotions']);

                    $orderItem = $order->items()->create($itemData);

                    // Simpan ke pivot order_item_promotions
                    foreach ($appliedPromos as $promo) {
                        $orderItem->promotions()->attach($promo['promotion_id'], [
                            'discount_amount' => $promo['discount_amount'],
                        ]);
                    }
                }

                $this->inventoryService->adjustStockFromOrder($order, $userId, $validated['account_id']);

                if (! empty($validated['pending_order_token'])) {
                    PendingOrder::where('tenant_id', $tenantId)
                        ->where('token', $validated['pending_order_token'])
                        ->update(['status' => 'processed']);
                }

                $shift->increment('total_sales', $order->total_amount);
                if ($cashAmount > 0) {
                    $shift->increment('cash_sales', $cashAmount);
                }
                if ($nonCashAmount > 0) {
                    $shift->increment('non_cash_sales', $nonCashAmount);
                }

                DB::afterCommit(function () use ($order) {
                    try {
                        $this->printerService->printOrder($order);
                        $this->printerService->printKitchenReceipt($order);
                    } catch (\Exception $e) {
                        \Log::warning('Printing failed on checkout: '.$e->getMessage());
                    }
                });

                $order->load(['items.product', 'user', 'shift']);
                event(new OrderCreated($order));

                return ['status' => 'created', 'order' => $order];
            });
        } catch (QueryException $e) {
            $existingOrder = Order::where('tenant_id', $tenantId)
                ->where('idempotency_key', $idempotencyKey)
                ->with(['items.product', 'user', 'shift'])
                ->first();

            if ($existingOrder) {
                return ['status' => 'existing', 'order' => $existingOrder];
            }

            throw $e;
        } finally {
            $lock->release();
        }
    }
}
