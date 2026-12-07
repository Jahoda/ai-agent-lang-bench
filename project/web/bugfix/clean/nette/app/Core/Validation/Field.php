<?php declare(strict_types=1);

namespace App\Core\Validation;


/**
 * A single input field; checks after the first failure are skipped,
 * and so are all checks of an optional field that is missing (null or "").
 */
final class Field
{
	private bool $done = false;


	public function __construct(
		private readonly Validator $validator,
		private readonly string $name,
		private mixed $value,
	) {
		if ($this->value === '') {
			$this->value = null;
		}
	}


	public function required(): self
	{
		if (!$this->done && $this->value === null) {
			$this->fail('required');
		}
		return $this;
	}


	/**
	 * Value must be a string satisfying the optional format check.
	 * @param ?callable(string): bool $format
	 */
	public function string(?callable $format = null, string $code = 'invalid'): self
	{
		return $this->rule(fn($value) => is_string($value) && ($format === null || $format($value)), $code);
	}


	/** @param callable(mixed): bool $check */
	public function rule(callable $check, string $code): self
	{
		if (!$this->done && $this->value !== null && !$check($this->value)) {
			$this->fail($code);
		}
		return $this;
	}


	public function isValid(): bool
	{
		return !$this->validator->hasError($this->name);
	}


	/** Returns the value or null when missing or invalid. */
	public function value(): mixed
	{
		return $this->isValid() ? $this->value : null;
	}


	private function fail(string $code): void
	{
		$this->validator->addError($this->name, $code);
		$this->done = true;
	}
}
