<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListAccountsRequest;
use App\Http\Requests\StoreAccountRequest;
use App\Http\Resources\AccountResource;
use App\Models\Account;
use App\Support\Money;
use Illuminate\Http\JsonResponse;

class AccountController extends Controller
{
    public function index(ListAccountsRequest $request): JsonResponse
    {
        $accounts = $request->user()->accounts()
            ->withSum('transactions', 'amount')
            ->orderBy('name')
            ->get();

        $currency = $request->totalCurrency();
        $converter = $request->currencyConverter();
        $total = $accounts->sum(fn (Account $account) => $converter->convert($account->balance(), $account->currency, $currency));

        return response()->json([
            'data' => AccountResource::collection($accounts),
            'total' => ['currency' => $currency, 'amount' => Money::formatAmount($total)],
        ]);
    }

    public function store(StoreAccountRequest $request): JsonResponse
    {
        $account = $request->user()->accounts()->create($request->validated());

        return AccountResource::make($account)->response()->setStatusCode(201);
    }

    public function show(Account $account): AccountResource
    {
        return AccountResource::make($account);
    }
}
