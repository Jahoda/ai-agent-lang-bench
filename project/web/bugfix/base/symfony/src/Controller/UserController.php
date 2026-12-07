<?php

namespace App\Controller;

use App\Dto\RegistrationInput;
use App\Entity\User;
use App\Http\MapInput;
use App\Http\Representation;
use App\Security\CurrentUser;
use App\Security\PasswordHasher;
use App\Security\PublicAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class UserController
{
    #[Route('/users', methods: ['POST'])]
    #[PublicAccess]
    public function register(
        #[MapInput] RegistrationInput $input,
        PasswordHasher $hasher,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $user = new User(mb_strtolower($input->email), $hasher->hash($input->password));
        $entityManager->persist($user);
        $entityManager->flush();

        return new JsonResponse(Representation::user($user), 201);
    }

    #[Route('/me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse(Representation::user($user));
    }
}
