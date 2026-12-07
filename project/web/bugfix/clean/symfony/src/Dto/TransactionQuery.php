<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class TransactionQuery
{
    #[Assert\Sequentially([
        new Assert\Type('string', message: 'invalid'),
        new Assert\Date(message: 'invalid'),
    ])]
    public mixed $from = null;

    #[Assert\Sequentially([
        new Assert\Type('string', message: 'invalid'),
        new Assert\Date(message: 'invalid'),
    ])]
    public mixed $to = null;

    #[Assert\Sequentially([
        new Assert\Type('string', message: 'invalid'),
        new Assert\Regex(Format::NAME, message: 'invalid'),
    ])]
    public mixed $category = null;

    #[Assert\Sequentially([
        new Assert\Type('string', message: 'invalid'),
        new Assert\Regex(Format::POSITIVE_INTEGER, message: 'invalid'),
    ])]
    public mixed $page = '1';

    #[Assert\Sequentially([
        new Assert\Type('string', message: 'invalid'),
        new Assert\Regex(Format::PER_PAGE, message: 'invalid'),
    ])]
    public mixed $per_page = '20';
}
