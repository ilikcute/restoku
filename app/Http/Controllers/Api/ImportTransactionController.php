<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\ImportTransactionRequest;
use App\Models\Shift;
use App\Services\ExcelImportService;
use Illuminate\Http\Request;

class ImportTransactionController extends BaseApiController
{
    public function __construct(
        protected ExcelImportService $importService
    ) {}

    public function import(ImportTransactionRequest $request)
    {
        $file = $request->file('file');
        $user = $request->user();

        $importedCount = $this->importService->importToTemporaryTable($file->getPathname(), $user);
        $summary = $this->importService->getImportSummary($user);

        $shiftDate = $summary['active_shift']['date'] ?? date('Y-m-d');

        return $this->successResponse([
            'imported_count' => $importedCount,
            'summary' => $summary,
        ], "Berhasil mengimpor $importedCount transaksi untuk tanggal shift ($shiftDate). Transaksi tanggal lain otomatis diabaikan.");
    }

    public function getSummary(Request $request)
    {
        $summary = $this->importService->getImportSummary($request->user());

        return $this->successResponse($summary, 'Berhasil memuat ringkasan import.');
    }

    public function confirmImport(Request $request)
    {
        $user = $request->user();

        // Get current active shift
        $shift = Shift::where('tenant_id', $user->tenant_id)
            ->where('status', 'open')
            ->latest()
            ->first();

        if (! $shift) {
            return $this->errorResponse('Tidak ada shift kasir yang aktif. Harap buka shift terlebih dahulu untuk melakukan import transaksi.', 400);
        }

        $dates = $request->input('dates', []);
        $orderNumbers = $request->input('order_numbers', []);

        $committedCount = $this->importService->commitImport($user, $shift->id, $dates, $orderNumbers);

        return $this->successResponse([
            'committed_count' => $committedCount,
        ], "Berhasil memproses $committedCount transaksi ke pesanan utama.");
    }

    public function clearStaging(Request $request)
    {
        $deleted = $this->importService->clearStaging($request->user());

        return $this->successResponse(['deleted_count' => $deleted], 'Staging transaksi berhasil dibersihkan.');
    }

    public function deleteEmptyRecords(Request $request)
    {
        $user = $request->user();
        $deleted = $this->importService->deleteEmptyOrders($user);
        $summary = $this->importService->getImportSummary($user);

        return $this->successResponse([
            'deleted_count' => $deleted,
            'summary' => $summary,
        ], "Berhasil menghapus $deleted data transaksi kosong/bernilai 0.");
    }

    public function deleteMismatchedRecords(Request $request)
    {
        $user = $request->user();
        $deleted = $this->importService->deleteMismatchedOrders($user);
        $summary = $this->importService->getImportSummary($user);

        return $this->successResponse([
            'deleted_count' => $deleted,
            'summary' => $summary,
        ], "Berhasil membersihkan $deleted data transaksi dengan tanggal yang tidak sesuai shift aktif.");
    }
}
