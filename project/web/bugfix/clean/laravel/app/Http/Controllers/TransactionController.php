<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListTransactionsRequest;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Resources\TransactionResource;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    public function index(ListTransactionsRequest $request, Account $account): JsonResponse
    {
        $query = $account->transactions()
            ->when($request->validated('from'), fn ($q, string $from) => $q->where('date', '>=', $from))
            ->when($request->validated('to'), fn ($q, string $to) => $q->where('date', '<=', $to))
            ->when($request->validated('category'), fn ($q, string $category) => $q->where('category', $category));

        $total = $query->count();
        $page = $request->page();
        $perPage = $request->perPage();

        $transactions = $query
            ->orderBy('date')
            ->orderBy('id')
            ->forPage($page, $perPage)
            ->get()
            ->each->setRelation('account', $account);

        return response()->json([
            'data' => TransactionResource::collection($transactions),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
        ]);
    }

    public function store(StoreTransactionRequest $request, Account $account): JsonResponse
    {
        $transaction = $account->transactions()->create($request->transactionAttributes());

        return TransactionResource::make($transaction->setRelation('account', $account))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Transaction $transaction): TransactionResource
    {
        return TransactionResource::make($transaction);
    }

    public function destroy(Transaction $transaction): Response
    {
        DB::transaction(function () use ($transaction) {
            if ($transaction->linked_id !== null) {
                Transaction::whereKey($transaction->linked_id)->delete();
            }

            $transaction->delete();
        });

        return response()->noContent();
    }
}
