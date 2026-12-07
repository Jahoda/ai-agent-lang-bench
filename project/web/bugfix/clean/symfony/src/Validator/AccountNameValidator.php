<?php

namespace App\Validator;

use App\Repository\AccountRepository;
use App\Security\UserContext;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class AccountNameValidator extends ConstraintValidator
{
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly UserContext $userContext,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof AccountName) {
            throw new UnexpectedTypeException($constraint, AccountName::class);
        }

        // Values that are not strings never name an account.
        $exists = \is_string($value)
            && null !== $this->accounts->findOneOwned($this->userContext->getUser(), $value);

        if ($exists !== $constraint->mustExist) {
            $this->context->addViolation($constraint->message);
        }
    }
}
