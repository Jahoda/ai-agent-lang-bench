import { readFileSync } from "node:fs";

class BankError extends Error {}

class Account {
  constructor(
    readonly owner: string,
    public balance: number,
  ) {}

  deposit(amount: number): void {
    if (amount <= 0) throw new BankError("invalid amount");
    this.balance += amount;
  }

  withdraw(amount: number): void {
    if (amount <= 0) throw new BankError("invalid amount");
    if (amount > this.balance) throw new BankError("insufficient funds");
    this.balance -= amount;
  }
}

class Bank {
  readonly accounts = new Map<string, Account>();

  open(owner: string, balance: number): void {
    if (this.accounts.has(owner)) throw new BankError("account exists");
    if (balance < 0) throw new BankError("invalid amount");
    this.accounts.set(owner, new Account(owner, balance));
  }

  get(owner: string): Account {
    const account = this.accounts.get(owner);
    if (!account) throw new BankError("unknown account");
    return account;
  }

  transfer(source: string, target: string, amount: number): void {
    const src = this.get(source);
    const dst = this.get(target);
    src.withdraw(amount);
    dst.deposit(amount);
  }
}

const bank = new Bank();
for (const line of readFileSync(0, "utf8").split("\n")) {
  const [cmd, ...args] = line.trim().split(/\s+/);
  if (!cmd) continue;
  try {
    switch (cmd) {
      case "open":
        bank.open(args[0], Number(args[1]));
        break;
      case "deposit":
        bank.get(args[0]).deposit(Number(args[1]));
        break;
      case "withdraw":
        bank.get(args[0]).withdraw(Number(args[1]));
        break;
      case "transfer":
        bank.transfer(args[0], args[1], Number(args[2]));
        break;
      default:
        throw new BankError("unknown command");
    }
  } catch (e) {
    if (!(e instanceof BankError)) throw e;
    console.log(`error: ${e.message}`);
  }
}

for (const owner of [...bank.accounts.keys()].sort()) {
  console.log(`${owner} ${bank.accounts.get(owner)!.balance}`);
}
