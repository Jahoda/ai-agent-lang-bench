<?php declare(strict_types=1);

namespace App\Model;

use Nette;


/**
 * Exact money arithmetic: amounts are integer cents, rates are integer millionths of CZK.
 */
final class Money
{
	use Nette\StaticClass;

	public const string BaseCurrency = 'CZK';
	public const int RateScale = 1_000_000;

	private const string AmountPattern = '~^-?[0-9]+(\.[0-9]{1,2})?$~D';
	private const string RatePattern = '~^[0-9]+(\.[0-9]{1,6})?$~D';
	private const int MaxIntegerDigits = 15;


	public static function isAmount(string $value): bool
	{
		return preg_match(self::AmountPattern, $value) === 1
			&& strlen(ltrim(explode('.', ltrim($value, '-'))[0], '0')) <= self::MaxIntegerDigits;
	}


	public static function parseAmount(string $value): int
	{
		return self::parseDecimal($value, 2);
	}


	public static function formatAmount(int $cents): string
	{
		return self::formatDecimal($cents, 2);
	}


	public static function isRate(string $value): bool
	{
		return preg_match(self::RatePattern, $value) === 1
			&& strlen(ltrim(explode('.', $value)[0], '0')) <= 9
			&& self::parseRate($value) > 0;
	}


	public static function parseRate(string $value): int
	{
		return self::parseDecimal($value, 6);
	}


	public static function formatRate(int $micros): string
	{
		return self::formatDecimal($micros, 6);
	}


	/**
	 * Converts cents in a currency with the given rate to CZK cents.
	 */
	public static function toBase(int $cents, int $rate): int
	{
		return self::divideRounded(bcmul((string) $cents, (string) $rate), (string) self::RateScale);
	}


	/**
	 * Converts CZK cents to cents in a currency with the given rate.
	 */
	public static function fromBase(int $cents, int $rate): int
	{
		return self::divideRounded(bcmul((string) $cents, (string) self::RateScale), (string) $rate);
	}


	/**
	 * Integer division rounded half away from zero; divisor must be positive.
	 */
	private static function divideRounded(string $dividend, string $divisor): int
	{
		$numerator = bcadd(bcmul($dividend, '2'), $divisor);
		$denominator = bcmul($divisor, '2');
		$quotient = (int) bcdiv($numerator, $denominator, 0);
		return bccomp(bcmod($numerator, $denominator), '0') < 0 ? $quotient - 1 : $quotient;
	}


	private static function parseDecimal(string $value, int $decimals): int
	{
		$negative = str_starts_with($value, '-');
		[$whole, $fraction] = explode('.', ltrim($value, '-')) + [1 => ''];
		$units = (int) $whole * 10 ** $decimals + (int) str_pad($fraction, $decimals, '0');
		return $negative ? -$units : $units;
	}


	private static function formatDecimal(int $units, int $decimals): string
	{
		$abs = str_pad((string) abs($units), $decimals + 1, '0', STR_PAD_LEFT);
		return ($units < 0 ? '-' : '')
			. substr($abs, 0, -$decimals) . '.' . substr($abs, -$decimals);
	}
}
