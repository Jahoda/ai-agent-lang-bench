<?php

namespace App\Security;

use App\Http\ApiException;
use App\Repository\ApiTokenRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Authenticates the request with its bearer token. It runs after routing (so unknown paths
 * are 404) and before the controller arguments are resolved (so foreign resources are 404
 * only for authenticated users).
 */
#[AsEventListener(event: KernelEvents::CONTROLLER)]
final readonly class TokenAuthenticationListener
{
    public function __construct(
        private ApiTokenRepository $tokens,
        private UserContext $context,
    ) {
    }

    public function __invoke(ControllerEvent $event): void
    {
        if (!$event->isMainRequest() || [] !== $event->getAttributes(PublicAccess::class)) {
            return;
        }

        $header = $event->getRequest()->headers->get('Authorization', '');
        if (!preg_match('/^Bearer (\S+)$/', $header, $matches)) {
            throw ApiException::unauthenticated();
        }

        $token = $this->tokens->findOneByPlainToken($matches[1]) ?? throw ApiException::unauthenticated();
        $this->context->authenticate($token);
    }
}
