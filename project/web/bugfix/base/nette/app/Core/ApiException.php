<?php declare(strict_types=1);

namespace App\Core;

use Nette\Http\IResponse;


/**
 * Error that is turned into a JSON error response.
 */
final class ApiException extends \Exception
{
	/** @param array<string, mixed> $payload */
	public function __construct(
		int $code,
		public readonly array $payload,
	) {
		parent::__construct((string) ($payload['error'] ?? ''), $code);
	}


	public static function badRequest(): self
	{
		return new self(IResponse::S400_BadRequest, ['error' => 'bad_request']);
	}


	public static function unauthenticated(): self
	{
		return new self(IResponse::S401_Unauthorized, ['error' => 'unauthenticated']);
	}


	public static function invalidCredentials(): self
	{
		return new self(IResponse::S401_Unauthorized, ['error' => 'invalid_credentials']);
	}


	public static function notFound(): self
	{
		return new self(IResponse::S404_NotFound, ['error' => 'not_found']);
	}


	/** @param array<string, string> $fields */
	public static function validation(array $fields): self
	{
		return new self(IResponse::S422_UnprocessableEntity, ['error' => 'validation', 'fields' => $fields]);
	}
}
