<?php declare(strict_types=1);

namespace App\Core\Validation;

use App\Core\ApiException;


/**
 * Validates input fields independently; each field reports the first failing error code.
 *
 *   $v = new Validator($body);
 *   $email = $v->field('email')->required()->string(Rules::isEmail(...))->value();
 *   $v->ensureValid();
 */
final class Validator
{
	/** @var array<string, string> */
	private array $errors = [];


	/** @param array<string, mixed> $input */
	public function __construct(
		private readonly array $input,
	) {
	}


	public function field(string $name): Field
	{
		return new Field($this, $name, $this->input[$name] ?? null);
	}


	public function addError(string $field, string $code): void
	{
		$this->errors[$field] ??= $code;
	}


	public function hasError(string $field): bool
	{
		return isset($this->errors[$field]);
	}


	public function isValid(): bool
	{
		return !$this->errors;
	}


	/** @throws ApiException */
	public function ensureValid(): void
	{
		if ($this->errors) {
			throw ApiException::validation($this->errors);
		}
	}
}
