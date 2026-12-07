import java.io.BufferedReader;
import java.io.IOException;
import java.io.InputStreamReader;
import java.util.Map;
import java.util.TreeMap;

public class Main {
    static class BankException extends RuntimeException {
        BankException(String message) {
            super(message);
        }
    }

    static class Account {
        final String owner;
        private int balance;

        Account(String owner, int balance) {
            this.owner = owner;
            this.balance = balance;
        }

        int getBalance() {
            return balance;
        }

        void deposit(int amount) {
            if (amount <= 0) {
                throw new BankException("invalid amount");
            }
            balance += amount;
        }

        void withdraw(int amount) {
            if (amount <= 0) {
                throw new BankException("invalid amount");
            }
            if (amount > balance) {
                throw new BankException("insufficient funds");
            }
            balance -= amount;
        }
    }

    static class Bank {
        final Map<String, Account> accounts = new TreeMap<>();

        void open(String owner, int balance) {
            if (accounts.containsKey(owner)) {
                throw new BankException("account exists");
            }
            if (balance < 0) {
                throw new BankException("invalid amount");
            }
            accounts.put(owner, new Account(owner, balance));
        }

        Account get(String owner) {
            Account account = accounts.get(owner);
            if (account == null) {
                throw new BankException("unknown account");
            }
            return account;
        }

        void transfer(String source, String target, int amount) {
            Account src = get(source);
            Account dst = get(target);
            src.withdraw(amount);
            dst.deposit(amount);
        }
    }

    public static void main(String[] args) throws IOException {
        Bank bank = new Bank();
        BufferedReader reader = new BufferedReader(new InputStreamReader(System.in));
        String line;
        while ((line = reader.readLine()) != null) {
            String[] parts = line.trim().split("\\s+");
            if (parts[0].isEmpty()) {
                continue;
            }
            try {
                switch (parts[0]) {
                    case "open" -> bank.open(parts[1], Integer.parseInt(parts[2]));
                    case "deposit" -> bank.get(parts[1]).deposit(Integer.parseInt(parts[2]));
                    case "withdraw" -> bank.get(parts[1]).withdraw(Integer.parseInt(parts[2]));
                    case "transfer" -> bank.transfer(parts[1], parts[2], Integer.parseInt(parts[3]));
                    default -> throw new BankException("unknown command");
                }
            } catch (BankException e) {
                System.out.println("error: " + e.getMessage());
            }
        }
        bank.accounts.forEach((owner, account) -> System.out.println(owner + " " + account.getBalance()));
    }
}
