<?php

namespace App\Repository;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Transaction>
 */
class TransactionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transaction::class);
    }

    public function findOneOwned(User $user, int $id): ?Transaction
    {
        return $this->createQueryBuilder('t')
            ->join('t.account', 'a')
            ->where('t.id = :id')
            ->andWhere('a.user = :user')
            ->setParameter('id', $id)
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return Paginator<Transaction>
     */
    public function search(
        Account $account,
        ?\DateTimeImmutable $from,
        ?\DateTimeImmutable $to,
        ?string $category,
        int $offset,
        int $limit,
    ): Paginator {
        $qb = $this->createQueryBuilder('t')
            ->where('t.account = :account')
            ->setParameter('account', $account)
            ->orderBy('t.date', 'ASC')
            ->addOrderBy('t.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if (null !== $from) {
            $qb->andWhere('t.date >= :from')->setParameter('from', $from, 'date_immutable');
        }
        if (null !== $to) {
            $qb->andWhere('t.date <= :to')->setParameter('to', $to, 'date_immutable');
        }
        if (null !== $category) {
            $qb->andWhere('t.category = :category')->setParameter('category', $category);
        }

        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }

    /**
     * Transactions of the user between two dates (inclusive), without transfers.
     *
     * @return list<Transaction>
     */
    public function findForReport(User $user, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('a')
            ->join('t.account', 'a')
            ->where('a.user = :user')
            ->andWhere('t.date BETWEEN :from AND :to')
            ->andWhere('t.category <> :transfer')
            ->setParameter('user', $user)
            ->setParameter('from', $from, 'date_immutable')
            ->setParameter('to', $to, 'date_immutable')
            ->setParameter('transfer', Transaction::TRANSFER_CATEGORY)
            ->getQuery()
            ->getResult();
    }
}
