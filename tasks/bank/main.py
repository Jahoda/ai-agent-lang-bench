import sys
from dataclasses import dataclass


class BankError(Exception):
    pass


@dataclass
class Account:
    owner: str
    balance: int

    def deposit(self, amount: int) -> None:
        if amount <= 0:
            raise BankError("invalid amount")
        self.balance += amount

    def withdraw(self, amount: int) -> None:
        if amount <= 0:
            raise BankError("invalid amount")
        if amount > self.balance:
            raise BankError("insufficient funds")
        self.balance -= amount


class Bank:
    def __init__(self) -> None:
        self.accounts: dict[str, Account] = {}

    def open(self, owner: str, balance: int) -> None:
        if owner in self.accounts:
            raise BankError("account exists")
        if balance < 0:
            raise BankError("invalid amount")
        self.accounts[owner] = Account(owner, balance)

    def get(self, owner: str) -> Account:
        if owner not in self.accounts:
            raise BankError("unknown account")
        return self.accounts[owner]

    def transfer(self, source: str, target: str, amount: int) -> None:
        src = self.get(source)
        dst = self.get(target)
        src.withdraw(amount)
        dst.deposit(amount)


def main() -> None:
    bank = Bank()
    for line in sys.stdin:
        parts = line.split()
        if not parts:
            continue
        cmd, args = parts[0], parts[1:]
        try:
            match cmd:
                case "open":
                    bank.open(args[0], int(args[1]))
                case "deposit":
                    bank.get(args[0]).deposit(int(args[1]))
                case "withdraw":
                    bank.get(args[0]).withdraw(int(args[1]))
                case "transfer":
                    bank.transfer(args[0], args[1], int(args[2]))
                case _:
                    raise BankError("unknown command")
        except BankError as e:
            print(f"error: {e}")
    for owner in sorted(bank.accounts):
        print(f"{owner} {bank.accounts[owner].balance}")


if __name__ == "__main__":
    main()
