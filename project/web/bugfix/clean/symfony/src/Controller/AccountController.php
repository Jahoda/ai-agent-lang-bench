<?php

namespace App\Controller;

use App\Dto\AccountInput;
use App\Dto\BalanceQuery;
use App\Entity\Account;
use App\Entity\User;
use App\Http\MapInput;
use App\Http\MapOwned;
use App\Http\Representation;
use App\Money\Decimal;
use App\Repository\AccountRepository;
use App\Repository\ExchangeRateRepository;
use App\Security\CurrentUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/accounts')]
final class AccountController
{
    public function __construct(private readonly AccountRepository $accounts)
    {
    }

    #[Route('', methods: ['POST'])]
    public function create(
        #[CurrentUser] User $user,
        #[MapInput] AccountInput $input,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $account = new Account($user, $input->name, $input->currency);
        $entityManager->persist($account);
        $entityManager->flush();

        return new JsonResponse(Representation::account($account, 0), 201);
    }

    #[Route('', methods: ['GET'])]
    public function list(
        #[CurrentUser] User $user,
        #[MapInput(fromQuery: true)] BalanceQuery $query,
        ExchangeRateRepository $rates,
    ): JsonResponse {
        $converter = $rates->converterFor($user);
        $balances = $this->accounts->balancesOf($user);

        $data = [];
        $total = 0;
        foreach ($this->accounts->findForUser($user) as $account) {
            $balance = $balances[$account->getId()] ?? 0;
            $data[] = Representation::account($account, $balance);
            $total += $converter->convert($balance, $account->getCurrency(), $query->currency);
        }

        return new JsonResponse([
            'data' => $data,
            'total' => ['currency' => $query->currency, 'amount' => Decimal::formatCents($total)],
        ]);
    }

    #[Route('/{name}', methods: ['GET'])]
    public function show(#[MapOwned('name')] Account $account): JsonResponse
    {
        return new JsonResponse(Representation::account($account, $this->accounts->balanceOf($account)));
    }
}
