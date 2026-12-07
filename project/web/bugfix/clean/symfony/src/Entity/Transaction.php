<?php

namespace App\Entity;

use App\Repository\TransactionRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TransactionRepository::class)]
#[ORM\Table(name: 'ledger_transaction')]
#[ORM\Index(columns: ['account_id', 'date'])]
class Transaction
{
    public const string TRANSFER_CATEGORY = 'transfer';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Id of the other leg of a transfer. It is a plain column, not an association, because the
     * two legs reference each other and are always deleted together.
     */
    #[ORM\Column(nullable: true)]
    private ?int $linkedId = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Account $account,
        #[ORM\Column(type: 'date_immutable')]
        private \DateTimeImmutable $date,
        #[ORM\Column(type: 'bigint')]
        private int $amountCents,
        #[ORM\Column(length: 32)]
        private string $category,
        #[ORM\Column(length: 200)]
        private string $note = '',
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getNote(): string
    {
        return $this->note;
    }

    public function getLinkedId(): ?int
    {
        return $this->linkedId;
    }

    /**
     * Both transactions must already have ids.
     */
    public function linkWith(self $other): void
    {
        $this->linkedId = $other->getId();
        $other->linkedId = $this->id;
    }
}
