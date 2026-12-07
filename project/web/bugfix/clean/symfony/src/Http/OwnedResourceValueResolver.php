<?php

namespace App\Http;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Repository\AccountRepository;
use App\Repository\TransactionRepository;
use App\Security\UserContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsTargetedValueResolver;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

#[AsTargetedValueResolver]
final readonly class OwnedResourceValueResolver implements ValueResolverInterface
{
    public function __construct(
        private UserContext $context,
        private AccountRepository $accounts,
        private TransactionRepository $transactions,
    ) {
    }

    /**
     * @return iterable<Account|Transaction>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $attribute = $argument->getAttributesOfType(MapOwned::class)[0]
            ?? throw new \LogicException('The argument must have the #[MapOwned] attribute.');
        $value = (string) $request->attributes->get($attribute->routeParameter);
        $user = $this->context->getUser();

        $resource = match ($argument->getType()) {
            Account::class => $this->accounts->findOneOwned($user, $value),
            Transaction::class => ctype_digit($value) && \strlen($value) < 19
                ? $this->transactions->findOneOwned($user, (int) $value)
                : null,
            default => throw new \LogicException(\sprintf('Cannot resolve owned resources of type "%s".', $argument->getType())),
        };

        return [$resource ?? throw ApiException::notFound()];
    }
}
