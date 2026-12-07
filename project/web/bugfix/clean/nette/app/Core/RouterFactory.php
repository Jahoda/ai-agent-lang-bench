<?php declare(strict_types=1);

namespace App\Core;

use Nette;
use Nette\Application\Routers\RouteList;


final class RouterFactory
{
	use Nette\StaticClass;

	public static function createRouter(): RouteList
	{
		$router = new RouteList;
		$add = static fn(string $method, string $mask, string $destination) => $router->add(new MethodRoute($method, $mask, $destination));

		$add('GET', 'health', 'Health:default');

		$add('POST', 'users', 'User:create');
		$add('GET', 'me', 'User:me');

		$add('POST', 'tokens', 'Token:create');
		$add('DELETE', 'tokens/current', 'Token:revoke');

		$add('GET', 'rates', 'Rate:list');
		$add('PUT', 'rates/<currency>', 'Rate:set');

		$add('GET', 'accounts', 'Account:list');
		$add('POST', 'accounts', 'Account:create');
		$add('GET', 'accounts/<name>', 'Account:detail');
		$add('GET', 'accounts/<name>/transactions', 'Transaction:list');
		$add('POST', 'accounts/<name>/transactions', 'Transaction:create');

		$add('GET', 'transactions/<id>', 'Transaction:detail');
		$add('DELETE', 'transactions/<id>', 'Transaction:delete');

		$add('POST', 'transfers', 'Transfer:create');

		$add('GET', 'reports/<month>', 'Report:month');

		return $router;
	}
}
