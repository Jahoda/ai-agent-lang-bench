<?php

namespace App\Dto;

use App\Money\CurrencyConverter;
use App\Validator\Required;
use Symfony\Component\Validator\Constraints as Assert;

final class RateInput
{
    /** From the path. */
    #[Assert\Sequentially([
        new Assert\Regex(Format::CURRENCY, message: 'invalid'),
        new Assert\NotIdenticalTo(CurrencyConverter::BASE_CURRENCY, message: 'base_currency'),
    ])]
    public mixed $currency = null;

    #[Assert\Sequentially([
        new Required(),
        new Assert\Type('string', message: 'invalid'),
        new Assert\Regex(Format::RATE, message: 'invalid'),
        new Assert\Regex(Format::ZERO_RATE, match: false, message: 'invalid'),
    ])]
    public mixed $rate = null;
}
