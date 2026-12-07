<?php

declare(strict_types=1);

final class BankException extends RuntimeException
{
}

final class Account
{
    public function __construct(
        public readonly string $owner,
        public private(set) int $balance,
    ) {
    }

    public function deposit(int $amount): void
    {
        if ($amount <= 0) {
            throw new BankException('invalid amount');
        }
        $this->balance += $amount;
    }

    public function withdraw(int $amount): void
    {
        if ($amount <= 0) {
            throw new BankException('invalid amount');
        }
        if ($amount > $this->balance) {
            throw new BankException('insufficient funds');
        }
        $this->balance -= $amount;
    }
}

final class Bank
{
    /** @var array<string, Account> */
    public private(set) array $accounts = [];

    public function open(string $owner, int $balance): void
    {
        if (isset($this->accounts[$owner])) {
            throw new BankException('account exists');
        }
        if ($balance < 0) {
            throw new BankException('invalid amount');
        }
        $this->accounts[$owner] = new Account($owner, $balance);
    }

    public function get(string $owner): Account
    {
        return $this->accounts[$owner] ?? throw new BankException('unknown account');
    }

    public function transfer(string $source, string $target, int $amount): void
    {
        $src = $this->get($source);
        $dst = $this->get($target);
        $src->withdraw($amount);
        $dst->deposit($amount);
    }
}

$bank = new Bank();
while (($line = fgets(STDIN)) !== false) {
    $args = preg_split('/\s+/', trim($line), -1, PREG_SPLIT_NO_EMPTY);
    $cmd = array_shift($args);
    if ($cmd === null) {
        continue;
    }
    try {
        match ($cmd) {
            'open' => $bank->open($args[0], (int) $args[1]),
            'deposit' => $bank->get($args[0])->deposit((int) $args[1]),
            'withdraw' => $bank->get($args[0])->withdraw((int) $args[1]),
            'transfer' => $bank->transfer($args[0], $args[1], (int) $args[2]),
            default => throw new BankException('unknown command'),
        };
    } catch (BankException $e) {
        echo "error: {$e->getMessage()}\n";
    }
}

$accounts = $bank->accounts;
ksort($accounts);
foreach ($accounts as $owner => $account) {
    echo "$owner {$account->balance}\n";
}
