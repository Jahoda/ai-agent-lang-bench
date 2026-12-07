<?php

namespace App\Dto;

use App\Validator\Required;

final class LoginInput
{
    #[Required]
    public mixed $email = null;

    #[Required]
    public mixed $password = null;
}
