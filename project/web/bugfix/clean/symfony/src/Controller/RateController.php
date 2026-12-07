<?php

namespace App\Controller;

use App\Dto\RateInput;
use App\Entity\ExchangeRate;
use App\Entity\User;
use App\Http\MapInput;
use App\Http\Representation;
use App\Money\Decimal;
use App\Repository\ExchangeRateRepository;
use App\Security\CurrentUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/rates')]
final class RateController
{
    public function __construct(private readonly ExchangeRateRepository $rates)
    {
    }

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse([
            'data' => array_map(Representation::rate(...), $this->rates->findForUser($user)),
        ]);
    }

    #[Route('/{currency}', methods: ['PUT'])]
    public function set(
        #[CurrentUser] User $user,
        #[MapInput(routeParameters: ['currency'])] RateInput $input,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $micros = Decimal::micros($input->rate);
        $rate = $this->rates->findOneForUser($user, $input->currency);
        if (null === $rate) {
            $rate = new ExchangeRate($user, $input->currency, $micros);
            $entityManager->persist($rate);
        } else {
            $rate->setMicros($micros);
        }
        $entityManager->flush();

        return new JsonResponse(Representation::rate($rate));
    }
}
