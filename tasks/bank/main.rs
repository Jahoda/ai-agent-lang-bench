use std::collections::BTreeMap;
use std::fmt;
use std::io::{self, BufRead};

#[derive(Debug)]
enum BankError {
    InvalidAmount,
    InsufficientFunds,
    AccountExists,
    UnknownAccount,
    UnknownCommand,
}

impl fmt::Display for BankError {
    fn fmt(&self, f: &mut fmt::Formatter) -> fmt::Result {
        f.write_str(match self {
            BankError::InvalidAmount => "invalid amount",
            BankError::InsufficientFunds => "insufficient funds",
            BankError::AccountExists => "account exists",
            BankError::UnknownAccount => "unknown account",
            BankError::UnknownCommand => "unknown command",
        })
    }
}

struct Account {
    owner: String,
    balance: i64,
}

impl Account {
    fn deposit(&mut self, amount: i64) -> Result<(), BankError> {
        if amount <= 0 {
            return Err(BankError::InvalidAmount);
        }
        self.balance += amount;
        Ok(())
    }

    fn withdraw(&mut self, amount: i64) -> Result<(), BankError> {
        if amount <= 0 {
            return Err(BankError::InvalidAmount);
        }
        if amount > self.balance {
            return Err(BankError::InsufficientFunds);
        }
        self.balance -= amount;
        Ok(())
    }
}

#[derive(Default)]
struct Bank {
    accounts: BTreeMap<String, Account>,
}

impl Bank {
    fn open(&mut self, owner: &str, balance: i64) -> Result<(), BankError> {
        if self.accounts.contains_key(owner) {
            return Err(BankError::AccountExists);
        }
        if balance < 0 {
            return Err(BankError::InvalidAmount);
        }
        let account = Account {
            owner: owner.to_string(),
            balance,
        };
        self.accounts.insert(owner.to_string(), account);
        Ok(())
    }

    fn get(&mut self, owner: &str) -> Result<&mut Account, BankError> {
        self.accounts
            .get_mut(owner)
            .ok_or(BankError::UnknownAccount)
    }

    fn transfer(&mut self, source: &str, target: &str, amount: i64) -> Result<(), BankError> {
        self.get(source)?;
        self.get(target)?;
        self.get(source)?.withdraw(amount)?;
        self.get(target)?.deposit(amount)
    }

    fn execute(&mut self, cmd: &str, args: &[&str]) -> Result<(), BankError> {
        let amount = |i: usize| args[i].parse::<i64>().expect("invalid number");
        match cmd {
            "open" => self.open(args[0], amount(1)),
            "deposit" => self.get(args[0])?.deposit(amount(1)),
            "withdraw" => self.get(args[0])?.withdraw(amount(1)),
            "transfer" => self.transfer(args[0], args[1], amount(2)),
            _ => Err(BankError::UnknownCommand),
        }
    }
}

fn main() {
    let mut bank = Bank::default();
    for line in io::stdin().lock().lines() {
        let line = line.expect("failed to read stdin");
        let parts: Vec<&str> = line.split_whitespace().collect();
        let Some((cmd, args)) = parts.split_first() else {
            continue;
        };
        if let Err(e) = bank.execute(cmd, args) {
            println!("error: {e}");
        }
    }
    for (owner, account) in &bank.accounts {
        println!("{owner} {}", account.balance);
    }
}
