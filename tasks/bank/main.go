package main

import (
	"bufio"
	"errors"
	"fmt"
	"log"
	"maps"
	"os"
	"slices"
	"strconv"
	"strings"
)

var (
	ErrInvalidAmount     = errors.New("invalid amount")
	ErrInsufficientFunds = errors.New("insufficient funds")
	ErrAccountExists     = errors.New("account exists")
	ErrUnknownAccount    = errors.New("unknown account")
	ErrUnknownCommand    = errors.New("unknown command")
)

type Account struct {
	Owner   string
	Balance int
}

func (a *Account) Deposit(amount int) error {
	if amount <= 0 {
		return ErrInvalidAmount
	}
	a.Balance += amount
	return nil
}

func (a *Account) Withdraw(amount int) error {
	if amount <= 0 {
		return ErrInvalidAmount
	}
	if amount > a.Balance {
		return ErrInsufficientFunds
	}
	a.Balance -= amount
	return nil
}

type Bank struct {
	accounts map[string]*Account
}

func NewBank() *Bank {
	return &Bank{accounts: map[string]*Account{}}
}

func (b *Bank) Open(owner string, balance int) error {
	if _, ok := b.accounts[owner]; ok {
		return ErrAccountExists
	}
	if balance < 0 {
		return ErrInvalidAmount
	}
	b.accounts[owner] = &Account{Owner: owner, Balance: balance}
	return nil
}

func (b *Bank) Get(owner string) (*Account, error) {
	a, ok := b.accounts[owner]
	if !ok {
		return nil, ErrUnknownAccount
	}
	return a, nil
}

func (b *Bank) Transfer(source, target string, amount int) error {
	src, err := b.Get(source)
	if err != nil {
		return err
	}
	dst, err := b.Get(target)
	if err != nil {
		return err
	}
	if err := src.Withdraw(amount); err != nil {
		return err
	}
	return dst.Deposit(amount)
}

func (b *Bank) Execute(cmd string, args []string) error {
	switch cmd {
	case "open":
		return b.Open(args[0], atoi(args[1]))
	case "deposit":
		a, err := b.Get(args[0])
		if err != nil {
			return err
		}
		return a.Deposit(atoi(args[1]))
	case "withdraw":
		a, err := b.Get(args[0])
		if err != nil {
			return err
		}
		return a.Withdraw(atoi(args[1]))
	case "transfer":
		return b.Transfer(args[0], args[1], atoi(args[2]))
	default:
		return ErrUnknownCommand
	}
}

func atoi(s string) int {
	n, err := strconv.Atoi(s)
	if err != nil {
		log.Fatal(err)
	}
	return n
}

func main() {
	bank := NewBank()
	scanner := bufio.NewScanner(os.Stdin)
	for scanner.Scan() {
		fields := strings.Fields(scanner.Text())
		if len(fields) == 0 {
			continue
		}
		if err := bank.Execute(fields[0], fields[1:]); err != nil {
			fmt.Printf("error: %v\n", err)
		}
	}
	for _, owner := range slices.Sorted(maps.Keys(bank.accounts)) {
		fmt.Printf("%s %d\n", owner, bank.accounts[owner].Balance)
	}
}
