<?php

namespace App\Http\Controllers\Api;

use App\Services\DpkadReconciliationService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DpkadReconciliationController extends BaseApiController
{
    public function __construct(
        protected DpkadReconciliationService $reconciliationService
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->query('end_date', Carbon::now()->format('Y-m-d'));

        $data = $this->reconciliationService->getReconciliation($user->tenant_id, $startDate, $endDate);

        return $this->successResponse($data, 'Berhasil memuat data rekonsiliasi DPKAD.');
    }

    public function sync(Request $request)
    {
        $validated = $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer',
        ]);

        $result = $this->reconciliationService->syncOrders(
            $validated['order_ids'],
            $request->user()->tenant_id
        );

        return $this->successResponse($result, "Berhasil menyinkronkan {$result['synced_count']} transaksi ke database DPKAD.");
    }
}
