<?php

namespace App\Security;

use App\Entity\ApiToken;
use App\Entity\User;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Holds the token that authenticated the current request.
 */
final class UserContext implements ResetInterface
{
    private ?ApiToken $token = null;

    public function authenticate(ApiToken $token): void
    {
        $this->token = $token;
    }

    public function getToken(): ApiToken
    {
        return $this->token ?? throw new \LogicException('The request is not authenticated.');
    }

    public function getUser(): User
    {
        return $this->getToken()->getUser();
    }

    public function reset(): void
    {
        $this->token = null;
    }
}
