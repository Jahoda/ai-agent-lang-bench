<?php

declare(strict_types=1);

namespace Ledger\Controller;

use Ledger\Domain\Money;
use Ledger\Domain\Rules;
use Ledger\Domain\Validation;
use Ledger\Http\Auth;
use Ledger\Http\Request;
use Ledger\Http\Response;
use Ledger\Repository\RateRepository;

final class RateController
{
    public function __construct(private readonly RateRepository $rates)
    {
    }

    public function put(Request $request, array $params, Auth $auth): Response
    {
        $currency = $params['currency'];
        $rate = $request->json()['rate'] ?? null;

        (new Validation())
            ->check('currency', Rules::currency($currency)
                ?? ($currency === Money::BASE_CURRENCY ? 'base_currency' : null))
            ->check('rate', Rules::required($rate) ?? Rules::rate($rate))
            ->assertValid();

        $micro = Money::parseRate($rate);
        $this->rates->set($auth->userId, $currency, $micro);
        return Response::json(['currency' => $currency, 'rate' => Money::formatRate($micro)]);
    }

    public function list(Request $request, array $params, Auth $auth): Response
    {
        $data = [];
        foreach ($this->rates->all($auth->userId) as $currency => $micro) {
            $data[] = ['currency' => (string) $currency, 'rate' => Money::formatRate($micro)];
        }
        return Response::json(['data' => $data]);
    }
}
