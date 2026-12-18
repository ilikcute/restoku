<?php

namespace App\Repositories;

use App\Models\DailyClosing;
use App\Models\Order;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;

class DailyClosingRepository
{
    public function getAllByTenant(int $tenantId, int $perPage = 20)
    {
        return DailyClosing::where('tenant_id', $tenantId)
            ->with('user')
            ->latest()
            ->paginate($perPage);
    }

    public function processClosing(int $tenantId, int $userId, array $validated)
    {
        return DB::transaction(function () use ($tenantId, $userId, $validated) {
            $closingDate = $validated['closing_date'];

            // Check if closing already processed for this date
            $existingClosing = DailyClosing::where('tenant_id', $tenantId)
                ->where('closing_date', $closingDate)
                ->lockForUpdate()
                ->first();

            if ($existingClosing) {
                throw new \Exception("Closing harian untuk tanggal {$closingDate} sudah pernah diproses.", 422);
            }

            // Validate: All shifts for this tenant on or before this date must be closed
            $openShifts = Shift::where('tenant_id', $tenantId)
                ->whereDate('start_time', '<=', $closingDate)
                ->where('status', 'open')
                ->count();

            if ($openShifts > 0) {
                throw new \Exception("Masih ada $openShifts Shift pada atau sebelum tanggal {$closingDate} yang belum ditutup. Tutup semua Shift sebelum melakukan Closing Harian.", 422);
            }

            // Calculate totals for the day from closed Shifts
            $shiftQuery = Shift::where('tenant_id', $tenantId)
                ->whereDate('start_time', $closingDate)
                ->where('status', 'closed');

            $closedShiftIds = (clone $shiftQuery)->pluck('id');

            $totalRevenue = (float) $shiftQuery->sum('total_sales');
            $totalTax = (float) $shiftQuery->sum('total_tax');
            $totalDiscounts = (float) Order::where('tenant_id', $tenantId)
                ->whereIn('shift_id', $closedShiftIds)
                ->where('status', 'completed')
                ->sum('discount_amount');
            $totalTransactions = $closedShiftIds->isNotEmpty()
                ? Order::where('tenant_id', $tenantId)
                    ->whereIn('shift_id', $closedShiftIds)
                    ->where('status', 'completed')
                    ->count()
                : 0;

            $totalIncome = (float) $shiftQuery->sum('total_income');
            $totalExpense = (float) $shiftQuery->sum('total_expense');

            // Net Revenue = Sales + Additional Income - Expenses
            $netRevenue = $totalRevenue + $totalIncome - $totalExpense;

            return DailyClosing::create([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'closing_date' => $closingDate,
                'total_revenue' => $totalRevenue,
                'total_transactions' => $totalTransactions,
                'total_discounts' => $totalDiscounts,
                'total_tax' => $totalTax,
                'total_income' => $totalIncome,
                'total_expense' => $totalExpense,
                'net_revenue' => $netRevenue,
                'notes' => $validated['notes'] ?? null,
            ]);
        });
    }

    public function getClosingById(int $id)
    {
        return DailyClosing::with(['user', 'tenant'])->findOrFail($id);
    }
}
