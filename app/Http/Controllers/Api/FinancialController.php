<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\Finance\Account\StoreAccountRequest;
use App\Http\Requests\Api\Finance\Account\UpdateAccountRequest;
use App\Http\Requests\Api\Finance\Transaction\StoreFinancialTransactionRequest;
use App\Http\Resources\Api\Finance\AccountResource;
use App\Http\Resources\Api\Finance\CategoryResource;
use App\Http\Resources\Api\Finance\TransactionResource;
use App\Models\Account;
use App\Repositories\FinancialRepository;
use Illuminate\Http\Request;

class FinancialController extends BaseApiController
{
    protected FinancialRepository $financialRepository;

    public function __construct(FinancialRepository $financialRepository)
    {
        $this->financialRepository = $financialRepository;
    }

    public function accounts(Request $request)
    {
        $accounts = $this->financialRepository->getAccounts($request->user()->tenant_id);

        return $this->successResponse(AccountResource::collection($accounts));
    }

    public function transactions(Request $request)
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $transactions = $this->financialRepository->getTransactions($request->user()->tenant_id, $perPage);

        return $this->successResponse(TransactionResource::collection($transactions)->response()->getData(true));
    }

    public function storeTransaction(StoreFinancialTransactionRequest $request)
    {
        $transaction = $this->financialRepository->storeTransaction(
            $request->user()->tenant_id,
            $request->user()->id,
            $request->validated()
        );

        return $this->successResponse(new TransactionResource($transaction->load(['account', 'user', 'expenseCategory', 'incomeCategory'])), 'Transaksi berhasil dicatat.', 201);
    }

    public function expenseCategories(Request $request)
    {
        $categories = $this->financialRepository->getExpenseCategories($request->user()->tenant_id);

        return $this->successResponse(CategoryResource::collection($categories));
    }

    public function incomeCategories(Request $request)
    {
        $categories = $this->financialRepository->getIncomeCategories($request->user()->tenant_id);

        return $this->successResponse(CategoryResource::collection($categories));
    }

    public function storeAccount(StoreAccountRequest $request)
    {
        $account = $this->financialRepository->storeAccount($request->user()->tenant_id, $request->validated());

        return $this->successResponse(new AccountResource($account), 'Akun berhasil dibuat.', 201);
    }

    public function updateAccount(UpdateAccountRequest $request, Account $account)
    {
        $this->authorizeTenant($account);

        $account = $this->financialRepository->updateAccount($account, $request->validated());

        return $this->successResponse(new AccountResource($account), 'Akun berhasil diperbarui.');
    }

    public function destroyAccount(Account $account)
    {
        $this->authorizeTenant($account);

        $this->financialRepository->destroyAccount($account);

        return $this->successResponse(null, 'Akun berhasil dihapus.');
    }
}
