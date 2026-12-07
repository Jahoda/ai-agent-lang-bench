<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class ReportQuery
{
    /** From the path. */
    #[Assert\Regex(Format::MONTH, message: 'invalid')]
    public mixed $month = null;
}
