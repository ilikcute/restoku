<?php

namespace App\Http\Controllers\Api;

use App\Services\DpkadSyncService;
use Illuminate\Http\Request;

class DpkadSyncController extends BaseApiController
{
    public function __construct(
        protected DpkadSyncService $syncService
    ) {}

    /**
     * Sync orders to DPKAD database.
     */
    public function sync(Request $request)
    {
        $validated = $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer',
        ]);

        $result = $this->syncService->syncOrders(
            $validated['order_ids'],
            false,
            $request->user()->tenant_id
        );
        $syncedCount = $result['synced_count'];

        return $this->successResponse([
            'synced_count' => $syncedCount,
        ], "Berhasil menyinkronkan $syncedCount data ke DPKAD.");
    }
}
