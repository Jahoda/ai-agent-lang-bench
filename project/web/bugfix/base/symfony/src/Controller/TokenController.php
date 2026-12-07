<?php

namespace App\Controller;

use App\Dto\LoginInput;
use App\Entity\ApiToken;
use App\Http\ApiException;
use App\Http\MapInput;
use App\Repository\UserRepository;
use App\Security\PasswordHasher;
use App\Security\PublicAccess;
use App\Security\UserContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class TokenController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/tokens', methods: ['POST'])]
    #[PublicAccess]
    public function login(
        #[MapInput] LoginInput $input,
        UserRepository $users,
        PasswordHasher $hasher,
    ): JsonResponse {
        if (!\is_string($input->email) || !\is_string($input->password)) {
            throw ApiException::invalidCredentials();
        }

        $user = $users->findOneByEmail($input->email);
        if (!$hasher->verify($input->password, $user?->getPasswordHash()) || null === $user) {
            throw ApiException::invalidCredentials();
        }

        $plainToken = bin2hex(random_bytes(32));
        $this->entityManager->persist(new ApiToken($user, ApiToken::hash($plainToken)));
        $this->entityManager->flush();

        return new JsonResponse(['token' => $plainToken], 201);
    }

    #[Route('/tokens/current', methods: ['DELETE'])]
    public function logout(UserContext $context): Response
    {
        $this->entityManager->remove($context->getToken());
        $this->entityManager->flush();

        return new Response(status: 204);
    }
}
