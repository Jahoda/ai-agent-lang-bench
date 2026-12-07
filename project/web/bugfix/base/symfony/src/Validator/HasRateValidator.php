<?php

namespace App\Validator;

use App\Money\CurrencyConverter;
use App\Repository\ExchangeRateRepository;
use App\Security\UserContext;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class HasRateValidator extends ConstraintValidator
{
    public function __construct(
        private readonly ExchangeRateRepository $rates,
        private readonly UserContext $userContext,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof HasRate) {
            throw new UnexpectedTypeException($constraint, HasRate::class);
        }

        if (!\is_string($value) || CurrencyConverter::BASE_CURRENCY === $value) {
            return;
        }

        if (null === $this->rates->findOneForUser($this->userContext->getUser(), $value)) {
            $this->context->addViolation($constraint->message);
        }
    }
}
