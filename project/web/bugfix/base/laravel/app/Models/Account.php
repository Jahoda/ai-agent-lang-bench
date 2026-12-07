<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'currency'])]
class Account extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Balance in cents; uses the eager-loaded `transactions_sum_amount` when present.
     */
    public function balance(): int
    {
        if (array_key_exists('transactions_sum_amount', $this->attributes)) {
            return (int) $this->attributes['transactions_sum_amount'];
        }

        return (int) $this->transactions()->sum('amount');
    }
}
