<?php

namespace App\Repository;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Account>
 */
class AccountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Account::class);
    }

    public function findOneOwned(User $user, string $name): ?Account
    {
        return $this->findOneBy(['user' => $user, 'name' => $name]);
    }

    /**
     * @return list<Account>
     */
    public function findForUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['name' => 'ASC']);
    }

    public function balanceOf(Account $account): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COALESCE(SUM(t.amountCents), 0)')
            ->from(Transaction::class, 't')
            ->where('t.account = :account')
            ->setParameter('account', $account)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return array<int, int> balance in cents indexed by account id; accounts without
     *                         transactions are missing
     */
    public function balancesOf(User $user): array
    {
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(t.account) AS account', 'SUM(t.amountCents) AS balance')
            ->from(Transaction::class, 't')
            ->join('t.account', 'a')
            ->where('a.user = :user')
            ->groupBy('t.account')
            ->setParameter('user', $user)
            ->getQuery()
            ->getArrayResult();

        return array_column(
            array_map(static fn (array $row) => [(int) $row['account'], (int) $row['balance']], $rows),
            1,
            0,
        );
    }
}
