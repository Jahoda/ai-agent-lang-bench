<?php

namespace App\Controller;

use App\Dto\TransactionInput;
use App\Dto\TransactionQuery;
use App\Entity\Account;
use App\Entity\Transaction;
use App\Http\MapInput;
use App\Http\MapOwned;
use App\Http\Representation;
use App\Money\Decimal;
use App\Repository\TransactionRepository;
use App\Service\Ledger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class TransactionController
{
    public function __construct(private readonly Ledger $ledger)
    {
    }

    #[Route('/accounts/{name}/transactions', methods: ['POST'])]
    public function create(
        #[MapOwned('name')] Account $account,
        #[MapInput] TransactionInput $input,
    ): JsonResponse {
        $transaction = $this->ledger->record(
            $account,
            new \DateTimeImmutable($input->date),
            Decimal::cents($input->amount),
            $input->category,
            $input->note ?? '',
        );

        return new JsonResponse(Representation::transaction($transaction), 201);
    }

    #[Route('/accounts/{name}/transactions', methods: ['GET'])]
    public function list(
        #[MapOwned('name')] Account $account,
        #[MapInput(fromQuery: true)] TransactionQuery $query,
        TransactionRepository $transactions,
    ): JsonResponse {
        $perPage = (int) $query->per_page;
        // A page number too large for the offset is past the end anyway.
        $page = min((int) $query->page, intdiv(\PHP_INT_MAX, $perPage));

        $result = $transactions->search(
            $account,
            null !== $query->from ? new \DateTimeImmutable($query->from) : null,
            null !== $query->to ? new \DateTimeImmutable($query->to) : null,
            $query->category,
            ($page - 1) * $perPage,
            $perPage,
        );

        return new JsonResponse([
            'data' => array_map(Representation::transaction(...), iterator_to_array($result, false)),
            'page' => $page,
            'per_page' => $perPage,
            'total' => \count($result),
        ]);
    }

    #[Route('/transactions/{id}', methods: ['GET'])]
    public function show(#[MapOwned('id')] Transaction $transaction): JsonResponse
    {
        return new JsonResponse(Representation::transaction($transaction));
    }

    #[Route('/transactions/{id}', methods: ['DELETE'])]
    public function delete(#[MapOwned('id')] Transaction $transaction): Response
    {
        $this->ledger->delete($transaction);

        return new Response(status: 204);
    }
}
