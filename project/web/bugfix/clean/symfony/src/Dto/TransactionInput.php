<?php

namespace App\Dto;

use App\Validator\Required;
use Symfony\Component\Validator\Constraints as Assert;

final class TransactionInput
{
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
        new Assert\Regex(Format::ZERO_AMOUNT, match: false, message: 'zero'),
    ])]
    public mixed $amount = null;

    #[Assert\Sequentially([
        new Required(),
        new Assert\Type('string', message: 'invalid'),
        new Assert\Regex(Format::NAME, message: 'invalid'),
    ])]
    public mixed $category = null;

    /** Missing or null means "". */
    #[Assert\Sequentially([
        new Assert\Type('string', message: 'invalid'),
        new Assert\Length(max: 200, maxMessage: 'invalid'),
    ])]
    public mixed $note = null;
}
