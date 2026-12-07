<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['token_hash'])]
class ApiToken extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Issue a new token for the user and return its plain-text value.
     */
    public static function issueFor(User $user): string
    {
        $plain = Str::random(64);

        $user->apiTokens()->create(['token_hash' => self::hash($plain)]);

        return $plain;
    }

    public static function findByPlainText(string $plain): ?self
    {
        return self::query()->where('token_hash', self::hash($plain))->first();
    }

    private static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
