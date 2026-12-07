<?php

namespace App\Repository;

use App\Entity\ExchangeRate;
use App\Entity\User;
use App\Money\CurrencyConverter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ExchangeRate>
 */
class ExchangeRateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExchangeRate::class);
    }

    /**
     * @return list<ExchangeRate>
     */
    public function findForUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['currency' => 'ASC']);
    }

    public function findOneForUser(User $user, string $currency): ?ExchangeRate
    {
        return $this->findOneBy(['user' => $user, 'currency' => $currency]);
    }

    public function converterFor(User $user): CurrencyConverter
    {
        $rates = [];
        foreach ($this->findForUser($user) as $rate) {
            $rates[$rate->getCurrency()] = $rate->getMicros();
        }

        return new CurrencyConverter($rates);
    }
}
