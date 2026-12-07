<?php

namespace App\Dto;

use App\Validator\AccountName;
use App\Validator\Required;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The cross-field group runs only when every field is valid.
 */
#[Assert\GroupSequence(['TransferInput', 'CrossField'])]
final class TransferInput
{
    #[Assert\Sequentially([
        new Required(),
        new AccountName(mustExist: true, message: 'unknown_account'),
    ])]
    public mixed $from = null;

    #[Assert\Sequentially([
        new Required(),
        new AccountName(mustExist: true, message: 'unknown_account'),
    ])]
    public mixed $to = null;

    #[Assert\Sequentially([
        new Required(),
        new Assert\Type('string', message: 'invalid'),
        new Assert\Date(message: 'invalid'),
    ])]
    public mixed $date = null;

    #[Assert\Sequentially([
        new Required(),
        new Assert\Type('string', message: 'invalid'),
        new Assert\Regex(Format::AMOUNT, message: 'invalid'),
        new Assert\Regex(Format::NOT_POSITIVE_AMOUNT, match: false, message: 'not_positive'),
    ])]
    public mixed $amount = null;

    #[Assert\Callback(groups: ['CrossField'])]
    public function validateDistinctAccounts(ExecutionContextInterface $context): void
    {
        if ($this->from === $this->to) {
            $context->buildViolation('same_account')->atPath('to')->addViolation();
        }
    }
}
