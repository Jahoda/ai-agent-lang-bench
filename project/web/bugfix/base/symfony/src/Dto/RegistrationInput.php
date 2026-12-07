<?php

namespace App\Dto;

use App\Validator\Required;
use App\Validator\UniqueEmail;
use Symfony\Component\Validator\Constraints as Assert;

final class RegistrationInput
{
    #[Assert\Sequentially([
        new Required(),
        new Assert\Type('string', message: 'invalid'),
        new Assert\Length(max: 254, maxMessage: 'invalid'),
        new Assert\Regex(Format::EMAIL, message: 'invalid'),
        new UniqueEmail(),
    ])]
    public mixed $email = null;

    #[Assert\Sequentially([
        new Required(),
        new Assert\Type('string', message: 'invalid'),
        new Assert\Length(min: 8, max: 72, minMessage: 'invalid', maxMessage: 'invalid'),
    ])]
    public mixed $password = null;
}
