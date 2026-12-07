<?php

namespace App\Http\Resources;

use App\Models\Transaction;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transaction */
class TransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'account' => $this->account->name,
            'date' => $this->date,
            'amount' => Money::formatAmount($this->amount),
            'category' => $this->category,
            'note' => $this->note,
            'linked_id' => $this->linked_id,
        ];
    }
}
