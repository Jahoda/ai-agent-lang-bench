<?php

declare(strict_types=1);

namespace Ledger\Domain;

/**
 * Field validation rules. Each rule returns an error code, or null when the value passes.
 * Rules other than required() assume the value is present; chain them with `??`.
 */
final class Rules
{
    public const string REQUIRED = 'required';
    public const string INVALID = 'invalid';

    public static function isMissing(mixed $value): bool
    {
        return $value === null || $value === '';
    }

    public static function required(mixed $value): ?string
    {
        return self::isMissing($value) ? self::REQUIRED : null;
    }

    public static function email(mixed $value): ?string
    {
        return is_string($value)
            && strlen($value) <= 254
            && preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/uD', $value) === 1
            ? null : self::INVALID;
    }

    public static function password(mixed $value): ?string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return self::INVALID;
        }
        $length = mb_strlen($value, 'UTF-8');
        return $length >= 8 && $length <= 72 ? null : self::INVALID;
    }

    /** Account names and categories. */
    public static function slug(mixed $value): ?string
    {
        return self::matches($value, '/^[a-z][a-z0-9_-]{0,31}$/D');
    }

    public static function currency(mixed $value): ?string
    {
        return self::matches($value, '/^[A-Z]{3}$/D');
    }

    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) !== 1) {
            return self::INVALID;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? null : self::INVALID;
    }

    public static function month(mixed $value): ?string
    {
        return self::matches($value, '/^\d{4}-(0[1-9]|1[0-2])$/D');
    }

    public static function amount(mixed $value): ?string
    {
        return is_string($value) && Money::parseAmount($value) !== null ? null : self::INVALID;
    }

    public static function rate(mixed $value): ?string
    {
        return is_string($value) && Money::parseRate($value) !== null ? null : self::INVALID;
    }

    /** Optional note: null means empty. */
    public static function note(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        return is_string($value) && mb_check_encoding($value, 'UTF-8') && mb_strlen($value, 'UTF-8') <= 200
            ? null : self::INVALID;
    }

    /** Decimal integer without sign or leading zeros, within [1, $max]. */
    public static function positiveInt(mixed $value, int $max = PHP_INT_MAX): ?string
    {
        if (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1) {
            return self::INVALID;
        }
        if (strlen($value) > strlen((string) $max)) {
            return self::INVALID;
        }
        return strlen($value) < strlen((string) $max) || strcmp($value, (string) $max) <= 0
            ? null : self::INVALID;
    }

    private static function matches(mixed $value, string $pattern): ?string
    {
        return is_string($value) && preg_match($pattern, $value) === 1 ? null : self::INVALID;
    }
}
