<?php declare(strict_types=1);

namespace App\Core\Validation;

use Nette;
use Nette\Utils\Strings;


/**
 * Format checks of input values.
 */
final class Rules
{
	use Nette\StaticClass;

	public static function isEmail(string $value): bool
	{
		return Strings::length($value) <= 254 &&Strings::match($value, '~^[^@\s]+@[^@\s]+\.[^@\s]+$~D') !== null;
	}


	public static function isPassword(string $value): bool
	{
		$length = Strings::length($value);
		return $length >= 8 && $length <= 72;
	}


	/** Account name or category. */
	public static function isName(string $value): bool
	{
		return Strings::match($value, '~^[a-z][a-z0-9_-]{0,31}$~D') !== null;
	}


	public static function isCurrency(string $value): bool
	{
		return Strings::match($value, '~^[A-Z]{3}$~D') !== null;
	}


	public static function isDate(string $value): bool
	{
		$m = Strings::match($value, '~^(\d{4})-(\d{2})-(\d{2})$~D');
		return $m !== null && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
	}


	public static function isMonth(string $value): bool
	{
		return Strings::match($value, '~^\d{4}-(0[1-9]|1[0-2])$~D') !== null;
	}


	public static function isNote(string $value): bool
	{
		return Strings::length($value) <= 200;
	}


	/** Positive decimal integer without sign or leading zeros, at most $max. */
	public static function isPositiveInteger(string $value, ?int $max = null): bool
	{
		return Strings::match($value, '~^[1-9][0-9]*$~D') !== null
			&& ($max === null || bccomp($value, (string) $max) <= 0);
	}
}
