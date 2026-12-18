<?php

namespace App\Http\Controllers\Api;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DatabaseController extends BaseApiController
{
    public function export(Request $request)
    {
        $tenantId = $request->user()->tenant_id;

        $data = [
            'tenant' => Tenant::find($tenantId),
            'categories' => Category::where('tenant_id', $tenantId)->get(),
            'units' => Unit::where('tenant_id', $tenantId)->get(),
            'suppliers' => Supplier::where('tenant_id', $tenantId)->get(),
            // Include category/unit/supplier name for re-mapping on import
            'products' => Product::with(['category:id,slug', 'unit:id,name', 'supplier:id,name'])
                ->where('tenant_id', $tenantId)->get(),
            // Exclude password hash and sensitive tokens from backup
            'users' => User::where('tenant_id', $tenantId)
                ->get(['id', 'name', 'email', 'phone', 'role', 'is_active', 'created_at']),
            'export_date' => now()->toDateTimeString(),
            'version' => '1.0',
        ];

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="restoku_backup_'.date('Y-m-d_H-i').'.json"',
        ]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:json,txt|max:10240', // max 10MB
        ]);

        $json = file_get_contents($request->file('file')->getRealPath());
        $data = json_decode($json, true);

        if (! is_array($data) || ! isset($data['tenant'])) {
            return $this->errorResponse('Invalid backup file format.', 422);
        }

        $tenantId = $request->user()->tenant_id;

        try {
            DB::beginTransaction();

            // 1. Categories
            if (isset($data['categories']) && is_array($data['categories'])) {
                foreach ($data['categories'] as $cat) {
                    if (! is_array($cat) || empty($cat['slug']) || empty($cat['name'])) {
                        throw new \Exception('Format kategori dalam file backup tidak valid (wajib memiliki slug dan name).', 422);
                    }
                    Category::updateOrCreate(
                        ['tenant_id' => $tenantId, 'slug' => $cat['slug']],
                        collect($cat)->except(['id', 'tenant_id', 'created_at', 'updated_at', 'deleted_at'])->toArray()
                    );
                }
            }

            // 2. Units
            if (isset($data['units']) && is_array($data['units'])) {
                foreach ($data['units'] as $unit) {
                    if (! is_array($unit) || empty($unit['name'])) {
                        throw new \Exception('Format satuan dalam file backup tidak valid (wajib memiliki name).', 422);
                    }
                    Unit::updateOrCreate(
                        ['tenant_id' => $tenantId, 'name' => $unit['name']],
                        collect($unit)->except(['id', 'tenant_id', 'created_at', 'updated_at', 'deleted_at'])->toArray()
                    );
                }
            }

            // 3. Suppliers
            if (isset($data['suppliers']) && is_array($data['suppliers'])) {
                foreach ($data['suppliers'] as $sup) {
                    if (! is_array($sup) || empty($sup['name'])) {
                        throw new \Exception('Format pemasok dalam file backup tidak valid (wajib memiliki name).', 422);
                    }
                    Supplier::updateOrCreate(
                        ['tenant_id' => $tenantId, 'name' => $sup['name']],
                        collect($sup)->except(['id', 'tenant_id', 'created_at', 'updated_at', 'deleted_at'])->toArray()
                    );
                }
            }

            // 4. Products
            if (isset($data['products']) && is_array($data['products'])) {
                // Refresh maps for IDs
                $catMap = Category::where('tenant_id', $tenantId)->pluck('id', 'slug')->toArray();
                $unitMap = Unit::where('tenant_id', $tenantId)->pluck('id', 'name')->toArray();
                $supMap = Supplier::where('tenant_id', $tenantId)->pluck('id', 'name')->toArray();

                foreach ($data['products'] as $p) {
                    if (! is_array($p) || empty($p['code']) || empty($p['name'])) {
                        throw new \Exception('Format produk dalam file backup tidak valid (wajib memiliki code dan name).', 422);
                    }
                    $pData = collect($p)->except([
                        'id', 'tenant_id', 'category_id', 'unit_id', 'supplier_id', 'brand_id',
                        'created_at', 'updated_at', 'deleted_at', 'category', 'unit', 'supplier', 'brand',
                    ])->toArray();

                    // Re-map relasi berdasarkan slug/name yang disimpan di backup v1.0+
                    if (! empty($p['category']['slug'])) {
                        $pData['category_id'] = $catMap[$p['category']['slug']] ?? null;
                    }
                    if (! empty($p['unit']['name'])) {
                        $pData['unit_id'] = $unitMap[$p['unit']['name']] ?? null;
                    }
                    if (! empty($p['supplier']['name'])) {
                        $pData['supplier_id'] = $supMap[$p['supplier']['name']] ?? null;
                    }

                    Product::updateOrCreate(
                        ['tenant_id' => $tenantId, 'code' => $p['code']],
                        $pData
                    );
                }
            }

            DB::commit();

            return $this->successResponse(null, 'Database imported successfully.');
        } catch (\Exception $e) {
            DB::rollBack();

            if ($e->getCode() === 422) {
                return $this->errorResponse($e->getMessage(), 422);
            }

            Log::error('Database backup import failed', ['error' => $e->getMessage()]);

            return $this->errorResponse(
                config('app.debug') ? 'Import failed: '.$e->getMessage() : 'Import database gagal. Pastikan format file backup valid.',
                500
            );
        }
    }
}
