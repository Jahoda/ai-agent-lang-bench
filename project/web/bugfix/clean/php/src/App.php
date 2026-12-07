<?php

declare(strict_types=1);

namespace Ledger;

use Ledger\Controller\AccountController;
use Ledger\Controller\RateController;
use Ledger\Controller\ReportController;
use Ledger\Controller\TransactionController;
use Ledger\Controller\TransferController;
use Ledger\Controller\UserController;
use Ledger\Http\ApiException;
use Ledger\Http\Auth;
use Ledger\Http\Request;
use Ledger\Http\Response;
use Ledger\Http\Router;
use Ledger\Repository\AccountRepository;
use Ledger\Repository\RateRepository;
use Ledger\Repository\TokenRepository;
use Ledger\Repository\TransactionRepository;
use Ledger\Repository\UserRepository;
use Throwable;

final class App
{
    private readonly Router $router;
    private readonly TokenRepository $tokens;

    public function __construct(private readonly Database $db)
    {
        $pdo = $db->pdo();
        $users = new UserRepository($pdo);
        $rates = new RateRepository($pdo);
        $accounts = new AccountRepository($pdo);
        $transactions = new TransactionRepository($pdo);
        $this->tokens = new TokenRepository($pdo);

        $userController = new UserController($db, $users, $this->tokens);
        $rateController = new RateController($rates);
        $accountController = new AccountController($db, $accounts, $rates);
        $transactionController = new TransactionController($db, $accounts, $transactions);
        $transferController = new TransferController($db, $accounts, $rates, $transactions);
        $reportController = new ReportController($rates, $transactions);

        $r = $this->router = new Router();
        $r->add('GET', '/health', static fn (): Response => Response::json(['status' => 'ok']), auth: false);
        $r->add('POST', '/users', $userController->register(...), auth: false);
        $r->add('POST', '/tokens', $userController->login(...), auth: false);
        $r->add('DELETE', '/tokens/current', $userController->logout(...));
        $r->add('GET', '/me', $userController->me(...));
        $r->add('PUT', '/rates/{currency}', $rateController->put(...));
        $r->add('GET', '/rates', $rateController->list(...));
        $r->add('POST', '/accounts', $accountController->create(...));
        $r->add('GET', '/accounts', $accountController->list(...));
        $r->add('GET', '/accounts/{name}', $accountController->show(...));
        $r->add('POST', '/accounts/{name}/transactions', $transactionController->create(...));
        $r->add('GET', '/accounts/{name}/transactions', $transactionController->list(...));
        $r->add('GET', '/transactions/{id}', $transactionController->show(...));
        $r->add('DELETE', '/transactions/{id}', $transactionController->delete(...));
        $r->add('POST', '/transfers', $transferController->create(...));
        $r->add('GET', '/reports/{month}', $reportController->monthly(...));
    }

    public function handle(Request $request): Response
    {
        try {
            $route = $this->router->match($request->method, $request->path) ?? throw ApiException::notFound();
            $auth = $route['auth'] ? $this->authenticate($request) : null;
            return ($route['handler'])($request, $route['params'], $auth);
        } catch (ApiException $e) {
            return $e->toResponse();
        } catch (Throwable $e) {
            error_log((string) $e);
            return Response::json(['error' => 'internal'], 500);
        }
    }

    private function authenticate(Request $request): Auth
    {
        $token = $request->bearerToken() ?? throw ApiException::unauthenticated();
        $userId = $this->tokens->findUserId($token) ?? throw ApiException::unauthenticated();
        return new Auth($userId, $token);
    }
}
