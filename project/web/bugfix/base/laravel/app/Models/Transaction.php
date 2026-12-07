<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['date', 'amount', 'category', 'note', 'linked_id'])]
class Transaction extends Model
{
    public const CATEGORY_TRANSFER = 'transfer';

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'linked_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Restrict to transactions in accounts owned by the given user.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOwnedBy(Builder $query, User $user): void
    {
        $query->whereHas('account', fn (Builder $q) => $q->whereBelongsTo($user));
    }
}
