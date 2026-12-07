<?php declare(strict_types=1);

namespace App\Core;

use Nette;
use Nette\Application\Routers\Route;


/**
 * Route that matches only requests with the given HTTP method.
 */
final class MethodRoute extends Route
{
	public function __construct(
		private readonly string $method,
		string $mask,
		string $destination,
	) {
		parent::__construct($mask, $destination);
	}


	public function match(Nette\Http\IRequest $httpRequest): ?array
	{
		return $httpRequest->isMethod($this->method)
			? parent::match($httpRequest)
			: null;
	}
}
