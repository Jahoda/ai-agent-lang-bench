<?php

declare(strict_types=1);

namespace Ledger\Controller;

use Ledger\Database;
use Ledger\Domain\Money;
use Ledger\Domain\Rules;
use Ledger\Domain\Validation;
use Ledger\Http\Auth;
use Ledger\Http\Request;
use Ledger\Http\Response;
use Ledger\Repository\AccountRepository;
use Ledger\Repository\RateRepository;
use Ledger\Repository\TransactionRepository;

final class TransferController
{
    private const string CATEGORY = 'transfer';

    public function __construct(
        private readonly Database $db,
        private readonly AccountRepository $accounts,
        private readonly RateRepository $rates,
        private readonly TransactionRepository $transactions,
    ) {
    }

    public function create(Request $request, array $params, Auth $auth): Response
    {
        $body = $request->json();
        $fromName = $body['from'] ?? null;
        $toName = $body['to'] ?? null;
        $date = $body['date'] ?? null;
        $amount = $body['amount'] ?? null;

        return $this->db->transaction(function () use ($auth, $fromName, $toName, $date, $amount): Response {
            $from = is_string($fromName) ? $this->accounts->findByName($auth->userId, $fromName) : null;
            $to = is_string($toName) ? $this->accounts->findByName($auth->userId, $toName) : null;

            $validation = (new Validation())
                ->check('from', Rules::required($fromName) ?? ($from === null ? 'unknown_account' : null))
                ->check('to', Rules::required($toName) ?? ($to === null ? 'unknown_account' : null))
                ->check('date', Rules::required($date) ?? Rules::date($date))
                ->check('amount', Rules::required($amount)
                    ?? Rules::amount($amount)
                    ?? (Money::parseAmount($amount) <= 0 ? 'not_positive' : null));
            $validation->assertValid();
            $validation->check('to', $from['id'] === $to['id'] ? 'same_account' : null)->assertValid();

            $cents = Money::parseAmount($amount);
            $converted = $this->rates->converter($auth->userId)->convert($cents, $from['currency'], $to['currency']);

            $fromId = $this->transactions->create($from['id'], $date, -$cents, self::CATEGORY, "to {$to['name']}");
            $toId = $this->transactions->create($to['id'], $date, $converted, self::CATEGORY, "from {$from['name']}");
            $this->transactions->link($fromId, $toId);
            $this->transactions->link($toId, $fromId);

            return Response::created([
                'from' => Presenter::transaction($this->transactions->find($auth->userId, $fromId)),
                'to' => Presenter::transaction($this->transactions->find($auth->userId, $toId)),
            ]);
        });
    }
}
