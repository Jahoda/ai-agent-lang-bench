<?php

namespace App\Dto;

use App\Validator\AccountName;
use App\Validator\HasRate;
use App\Validator\Required;
use Symfony\Component\Validator\Constraints as Assert;

final class AccountInput
{
    #[Assert\Sequentially([
        new Required(),
        new Assert\Type('string', message: 'invalid'),
        new Assert\Regex(Format::NAME, message: 'invalid'),
        new AccountName(mustExist: false, message: 'taken'),
    ])]
    public mixed $name = null;

    #[Assert\Sequentially([
        new Required(),
        new Assert\Type('string', message: 'invalid'),
        new Assert\Regex(Format::CURRENCY, message: 'invalid'),
        new HasRate(),
    ])]
    public mixed $currency = null;
}
