<?php

namespace App\Repositories;

use App\Models\Shift;
use App\Models\Transaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ShiftRepository
{
    public function getAllByTenant(int $tenantId, int $perPage = 20)
    {
        return Shift::where('tenant_id', $tenantId)
            ->with('user')
            ->latest()
            ->paginate($perPage);
    }

    public function getById(int $id): Shift
    {
        return Shift::findOrFail($id);
    }

    public function getCurrentShift(int $tenantId, int $userId): ?Shift
    {
        $shift = Shift::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', 'open')
            ->first();

        if ($shift) {
            // Shift dianggap expired jika sudah buka lebih dari 24 jam
            $isExpired = $shift->start_time->diffInHours(now()) > 24;
            $shift->is_expired = $isExpired;
        }

        return $shift;
    }

    public function openShift(int $tenantId, int $userId, array $data): Shift
    {
        $lockKey = "shift:open:{$tenantId}:{$userId}";

        return Cache::lock($lockKey, 10)->block(5, function () use ($tenantId, $userId, $data) {
            // Check if there is already an open shift
            $existingShift = Shift::where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('status', 'open')
                ->first();

            if ($existingShift) {
                if (! $existingShift->start_time->isToday()) {
                    throw new \Exception('Anda memiliki shift aktif dari hari sebelumnya yang belum ditutup. Harap tutup shift tersebut terlebih dahulu sebelum membuka shift baru.', 422);
                }
                throw new \Exception('Anda masih memiliki Shift yang terbuka.', 422);
            }

            return Shift::create([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'start_time' => now(),
                'starting_cash' => $data['starting_cash'],
                'status' => 'open',
            ]);
        });
    }

    public function closeShift(int $tenantId, int $userId, array $data): Shift
    {
        return DB::transaction(function () use ($tenantId, $userId, $data) {
            $shift = Shift::where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('status', 'open')
                ->lockForUpdate()
                ->firstOrFail();

            // 1. Calculate Sales from completed orders (respecting split payment cash/non-cash portions)
            $salesAgg = $shift->orders()
                ->where('status', 'completed')
                ->selectRaw("
                    COALESCE(SUM(CASE
                        WHEN (COALESCE(cash_amount, 0) + COALESCE(non_cash_amount, 0)) > 0 THEN COALESCE(cash_amount, 0)
                        WHEN payment_method = 'cash' THEN COALESCE(total_amount, 0)
                        ELSE 0
                    END), 0) as cash_sales,
                    COALESCE(SUM(CASE
                        WHEN (COALESCE(cash_amount, 0) + COALESCE(non_cash_amount, 0)) > 0 THEN COALESCE(non_cash_amount, 0)
                        WHEN payment_method != 'cash' THEN COALESCE(total_amount, 0)
                        ELSE 0
                    END), 0) as non_cash_sales,
                    COALESCE(SUM(total_return), 0) as total_return,
                    COALESCE(SUM(CASE WHEN payment_method IN ('cash', 'split') THEN total_return ELSE 0 END), 0) as cash_return,
                    COALESCE(SUM(tax_amount), 0) as total_tax,
                    COALESCE(SUM(service_charge), 0) as total_service
                ")
                ->first();

            $cashSales = (float) ($salesAgg->cash_sales ?? 0);
            $nonCashSales = (float) ($salesAgg->non_cash_sales ?? 0);
            $totalSales = $cashSales + $nonCashSales;

            // 2. Calculate Manual Financial Transactions (Income/Expense)
            $totalIncome = (float) Transaction::where('shift_id', $shift->id)
                ->where('type', 'income')
                ->where(function ($q) {
                    $q->whereNull('reference_type')
                        ->orWhere('reference_type', '!=', 'App\Models\Order');
                })
                ->sum('amount');

            $totalExpense = (float) Transaction::where('shift_id', $shift->id)
                ->where('type', 'expense')
                ->where(function ($q) {
                    $q->whereNull('reference_type')
                        ->orWhere('reference_type', '!=', 'App\Models\Order');
                })
                ->sum('amount');

            // 3. Calculate Returns, Tax, and Service from completed Orders (exclude reversals of orders cancelled in this same shift)
            $cancelledShiftOrderIds = $shift->orders()->where('status', 'cancelled')->pluck('id');
            $refundTransactions = (float) Transaction::where('shift_id', $shift->id)
                ->where('type', 'expense')
                ->where('reference_type', 'App\Models\Order')
                ->when(
                    $cancelledShiftOrderIds->isNotEmpty(),
                    fn ($q) => $q->whereNotIn('reference_id', $cancelledShiftOrderIds)
                )
                ->sum('amount');

            $orderReturns = (float) ($salesAgg->total_return ?? 0);
            $cashReturns = max($refundTransactions, (float) ($salesAgg->cash_return ?? 0));
            $totalReturn = max($refundTransactions, $orderReturns);
            $totalTax = (float) ($salesAgg->total_tax ?? 0);
            $totalService = (float) ($salesAgg->total_service ?? 0);

            // 4. Calculate Expected Cash
            $totalExpected = $shift->starting_cash + $cashSales - $cashReturns + $totalIncome - $totalExpense;
            $difference = $data['ending_cash'] - $totalExpected;

            $shift->update([
                'end_time' => now(),
                'total_sales' => $totalSales,
                'cash_sales' => $cashSales,
                'non_cash_sales' => $nonCashSales,
                'total_income' => $totalIncome,
                'total_expense' => $totalExpense,
                'total_return' => $totalReturn,
                'total_tax' => $totalTax,
                'total_service' => $totalService,
                'ending_cash' => $data['ending_cash'],
                'total_expected' => $totalExpected,
                'difference' => $difference,
                'status' => 'closed',
                'notes' => $data['notes'] ?? null,
            ]);

            return $shift;
        });
    }
}
