<?php

namespace App\Dto;

use App\Money\CurrencyConverter;
use App\Validator\HasRate;
use Symfony\Component\Validator\Constraints as Assert;

final class BalanceQuery
{
    #[Assert\Sequentially([
        new Assert\Type('string', message: 'invalid'),
        new Assert\Regex(Format::CURRENCY, message: 'invalid'),
        new HasRate(),
    ])]
    public mixed $currency = CurrencyConverter::BASE_CURRENCY;
}
