<?php

namespace App\Entity;

use App\Repository\ExchangeRateRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * CZK per one unit of the currency, stored in millionths.
 */
#[ORM\Entity(repositoryClass: ExchangeRateRepository::class)]
#[ORM\UniqueConstraint(columns: ['user_id', 'currency'])]
class ExchangeRate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 3)]
        private string $currency,
        #[ORM\Column(type: 'bigint')]
        private int $micros,
    ) {
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getMicros(): int
    {
        return $this->micros;
    }

    public function setMicros(int $micros): void
    {
        $this->micros = $micros;
    }
}
