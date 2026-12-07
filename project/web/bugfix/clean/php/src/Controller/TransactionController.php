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
use Ledger\Repository\TransactionRepository;

final class TransactionController
{
    private const int DEFAULT_PER_PAGE = 20;
    private const int MAX_PER_PAGE = 100;

    public function __construct(
        private readonly Database $db,
        private readonly AccountRepository $accounts,
        private readonly TransactionRepository $transactions,
    ) {
    }

    public function create(Request $request, array $params, Auth $auth): Response
    {
        $account = $this->accounts->findByName($auth->userId, $params['name']) ?? throw ApiException::notFound();

        $body = $request->json();
        $date = $body['date'] ?? null;
        $amount = $body['amount'] ?? null;
        $category = $body['category'] ?? null;
        $note = $body['note'] ?? null;

        (new Validation())
            ->check('date', Rules::required($date) ?? Rules::date($date))
            ->check('amount', Rules::required($amount)
                ?? Rules::amount($amount)
                ?? (Money::parseAmount($amount) === 0 ? 'zero' : null))
            ->check('category', Rules::required($category) ?? Rules::slug($category))
            ->check('note', Rules::note($note))
            ->assertValid();

        $id = $this->transactions->create($account['id'], $date, Money::parseAmount($amount), $category, $note ?? '');
        return Response::created(Presenter::transaction($this->transactions->find($auth->userId, $id)));
    }

    public function list(Request $request, array $params, Auth $auth): Response
    {
        $account = $this->accounts->findByName($auth->userId, $params['name']) ?? throw ApiException::notFound();

        $from = $request->queryParam('from');
        $to = $request->queryParam('to');
        $category = $request->queryParam('category');
        $page = $request->queryParam('page');
        $perPage = $request->queryParam('per_page');

        (new Validation())
            ->check('from', $from === null ? null : Rules::date($from))
            ->check('to', $to === null ? null : Rules::date($to))
            ->check('category', $category === null ? null : Rules::slug($category))
            ->check('page', $page === null ? null : Rules::positiveInt($page))
            ->check('per_page', $perPage === null ? null : Rules::positiveInt($perPage, self::MAX_PER_PAGE))
            ->assertValid();

        $page = $page === null ? 1 : (int) $page;
        $perPage = $perPage === null ? self::DEFAULT_PER_PAGE : (int) $perPage;
        $offset = $page - 1 > intdiv(PHP_INT_MAX, $perPage) ? PHP_INT_MAX : ($page - 1) * $perPage;

        $result = $this->transactions->search(
            $account['id'],
            ['from' => $from, 'to' => $to, 'category' => $category],
            $perPage,
            $offset,
        );

        return Response::json([
            'data' => array_map(Presenter::transaction(...), $result['items']),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $result['total'],
        ]);
    }

    public function show(Request $request, array $params, Auth $auth): Response
    {
        return Response::json(Presenter::transaction($this->findOrFail($auth, $params['id'])));
    }

    public function delete(Request $request, array $params, Auth $auth): Response
    {
        $this->db->transaction(function () use ($auth, $params): void {
            $transaction = $this->findOrFail($auth, $params['id']);
            $this->transactions->delete($transaction['id']);
            if ($transaction['linked_id'] !== null) {
                $this->transactions->delete($transaction['linked_id']);
            }
        });
        return Response::noContent();
    }

    /** @return array<string, mixed> */
    private function findOrFail(Auth $auth, string $id): array
    {
        if (preg_match('/^[0-9]{1,18}$/D', $id) !== 1) {
            throw ApiException::notFound();
        }
        return $this->transactions->find($auth->userId, (int) $id) ?? throw ApiException::notFound();
    }
}
