<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTransferRequest;
use App\Http\Resources\TransactionResource;
use App\Models\Transaction;
use App\Support\CurrencyConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class TransferController extends Controller
{
    public function store(StoreTransferRequest $request): JsonResponse
    {
        $from = $request->fromAccount();
        $to = $request->toAccount();
        $amount = $request->amount();
        $date = $request->validated('date');
        $converted = CurrencyConverter::forUser($request->user())->convert($amount, $from->currency, $to->currency);

        [$debit, $credit] = DB::transaction(function () use ($from, $to, $amount, $converted, $date) {
            $debit = $from->transactions()->create([
                'date' => $date,
                'amount' => -$amount,
                'category' => Transaction::CATEGORY_TRANSFER,
                'note' => "to {$to->name}",
            ]);

            $credit = $to->transactions()->create([
                'date' => $date,
                'amount' => $converted,
                'category' => Transaction::CATEGORY_TRANSFER,
                'note' => "from {$from->name}",
                'linked_id' => $debit->id,
            ]);

            $debit->update(['linked_id' => $credit->id]);

            return [$debit->setRelation('account', $from), $credit->setRelation('account', $to)];
        });

        return response()->json([
            'from' => TransactionResource::make($debit),
            'to' => TransactionResource::make($credit),
        ], 201);
    }
}
