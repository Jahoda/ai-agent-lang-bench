<?php

namespace App\Controller;

use App\Dto\TransferInput;
use App\Entity\User;
use App\Http\MapInput;
use App\Http\Representation;
use App\Money\Decimal;
use App\Security\CurrentUser;
use App\Service\Ledger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class TransferController
{
    #[Route('/transfers', methods: ['POST'])]
    public function __invoke(
        #[CurrentUser] User $user,
        #[MapInput] TransferInput $input,
        Ledger $ledger,
    ): JsonResponse {
        [$from, $to] = $ledger->transfer(
            $user,
            $input->from,
            $input->to,
            new \DateTimeImmutable($input->date),
            Decimal::cents($input->amount),
        );

        return new JsonResponse([
            'from' => Representation::transaction($from),
            'to' => Representation::transaction($to),
        ], 201);
    }
}
