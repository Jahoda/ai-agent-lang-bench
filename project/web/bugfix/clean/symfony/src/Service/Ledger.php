<?php

namespace App\Service;

use App\Entity\Account;
use App\Entity\Transaction;
use App\Entity\User;
use App\Repository\AccountRepository;
use App\Repository\ExchangeRateRepository;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Writes transactions and transfers.
 */
final readonly class Ledger
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AccountRepository $accounts,
        private ExchangeRateRepository $rates,
        private TransactionRepository $transactions,
    ) {
    }

    public function record(
        Account $account,
        \DateTimeImmutable $date,
        int $amountCents,
        string $category,
        string $note,
    ): Transaction {
        $transaction = new Transaction($account, $date, $amountCents, $category, $note);
        $this->entityManager->persist($transaction);
        $this->entityManager->flush();

        return $transaction;
    }

    /**
     * @param int $amountCents positive amount in the currency of the source account
     *
     * @return array{Transaction, Transaction} the legs in the source and target accounts
     */
    public function transfer(User $user, string $from, string $to, \DateTimeImmutable $date, int $amountCents): array
    {
        return $this->entityManager->wrapInTransaction(function () use ($user, $from, $to, $date, $amountCents): array {
            $source = $this->accounts->findOneOwned($user, $from) ?? throw new \LogicException('Unknown source account.');
            $target = $this->accounts->findOneOwned($user, $to) ?? throw new \LogicException('Unknown target account.');
            $converted = $this->rates->converterFor($user)
                ->convert($amountCents, $source->getCurrency(), $target->getCurrency());

            // Flushing the source leg first gives it the lower id.
            $outgoing = $this->record($source, $date, -$amountCents, Transaction::TRANSFER_CATEGORY, 'to '.$to);
            $incoming = $this->record($target, $date, $converted, Transaction::TRANSFER_CATEGORY, 'from '.$from);
            $outgoing->linkWith($incoming);
            $this->entityManager->flush();

            return [$outgoing, $incoming];
        });
    }

    /**
     * Deleting one leg of a transfer deletes both.
     */
    public function delete(Transaction $transaction): void
    {
        $this->entityManager->wrapInTransaction(function () use ($transaction): void {
            if (null !== $transaction->getLinkedId()) {
                $linked = $this->transactions->find($transaction->getLinkedId());
                if (null !== $linked) {
                    $this->entityManager->remove($linked);
                }
            }
            $this->entityManager->remove($transaction);
            $this->entityManager->flush();
        });
    }
}
