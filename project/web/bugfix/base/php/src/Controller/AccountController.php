<?php

declare(strict_types=1);

namespace Ledger\Controller;

use Ledger\Database;
use Ledger\Domain\Money;
use Ledger\Domain\Rules;
use Ledger\Domain\Validation;
use Ledger\Http\ApiException;
use Ledger\Http\Auth;
use Ledger\Http\Request;
use Ledger\Http\Response;
use Ledger\Repository\AccountRepository;
use Ledger\Repository\RateRepository;

final class AccountController
{
    public function __construct(
        private readonly Database $db,
        private readonly AccountRepository $accounts,
        private readonly RateRepository $rates,
    ) {
    }

    public function create(Request $request, array $params, Auth $auth): Response
    {
        $body = $request->json();
        $name = $body['name'] ?? null;
        $currency = $body['currency'] ?? null;

        return $this->db->transaction(function () use ($auth, $name, $currency): Response {
            $converter = $this->rates->converter($auth->userId);
            (new Validation())
                ->check('name', Rules::required($name)
                    ?? Rules::slug($name)
                    ?? ($this->accounts->findByName($auth->userId, $name) !== null ? 'taken' : null))
                ->check('currency', Rules::required($currency)
                    ?? Rules::currency($currency)
                    ?? ($converter->hasRate($currency) ? null : 'no_rate'))
                ->assertValid();

            $this->accounts->create($auth->userId, $name, $currency);
            return Response::created(Presenter::account(['name' => $name, 'currency' => $currency, 'balance' => 0]));
        });
    }

    public function list(Request $request, array $params, Auth $auth): Response
    {
        $currency = $request->queryParam('currency') ?? Money::BASE_CURRENCY;
        $converter = $this->rates->converter($auth->userId);

        (new Validation())
            ->check('currency', Rules::currency($currency) ?? ($converter->hasRate($currency) ? null : 'no_rate'))
            ->assertValid();

        $accounts = $this->accounts->all($auth->userId);
        $total = 0;
        foreach ($accounts as $account) {
            $total += $converter->convert($account['balance'], $account['currency'], $currency);
        }

        return Response::json([
            'data' => array_map(Presenter::account(...), $accounts),
            'total' => ['currency' => $currency, 'amount' => Money::formatCents($total)],
        ]);
    }

    public function show(Request $request, array $params, Auth $auth): Response
    {
        $account = $this->accounts->findByName($auth->userId, $params['name']) ?? throw ApiException::notFound();
        return Response::json(Presenter::account($account));
    }
}
