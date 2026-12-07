package main

import (
	"encoding/json"
	"errors"
	"fmt"
	"io/fs"
	"os"
	"path/filepath"
	"sync"
)

// Data is the complete persistent state of the service.
type Data struct {
	NextUserID   int64                  `json:"next_user_id"`
	NextTxID     int64                  `json:"next_tx_id"`
	Users        map[int64]*User        `json:"users"`
	Tokens       map[string]int64       `json:"tokens"` // token hash -> user id
	Transactions map[int64]*Transaction `json:"transactions"`

	emails map[string]int64 // lower-cased email -> user id
}

type User struct {
	ID       int64               `json:"id"`
	Email    string              `json:"email"`
	Password PasswordHash        `json:"password"`
	Rates    map[string]int64    `json:"rates"` // currency -> rate in millionths
	Accounts map[string]*Account `json:"accounts"`
}

type Account struct {
	Name     string `json:"name"`
	Currency string `json:"currency"`
	Balance  int64  `json:"balance"` // cents
}

type Transaction struct {
	ID       int64  `json:"id"`
	UserID   int64  `json:"user_id"`
	Account  string `json:"account"`
	Date     string `json:"date"`
	Amount   int64  `json:"amount"` // cents
	Category string `json:"category"`
	Note     string `json:"note"`
	LinkedID *int64 `json:"linked_id,omitempty"`
}

func newData() *Data {
	return &Data{
		NextUserID:   1,
		NextTxID:     1,
		Users:        map[int64]*User{},
		Tokens:       map[string]int64{},
		Transactions: map[int64]*Transaction{},
		emails:       map[string]int64{},
	}
}

func (d *Data) userByEmail(email string) *User {
	if id, ok := d.emails[email]; ok {
		return d.Users[id]
	}
	return nil
}

func (d *Data) addUser(email string, pw PasswordHash) *User {
	u := &User{
		ID:       d.NextUserID,
		Email:    email,
		Password: pw,
		Rates:    map[string]int64{},
		Accounts: map[string]*Account{},
	}
	d.NextUserID++
	d.Users[u.ID] = u
	d.emails[email] = u.ID
	return u
}

// rate returns the user's rate for currency in millionths; the base currency always has one.
func (u *User) rate(currency string) (int64, bool) {
	if currency == baseCurrency {
		return rateScale, true
	}
	r, ok := u.Rates[currency]
	return r, ok
}

// addTransaction stores t with a fresh id and updates the account balance.
func (d *Data) addTransaction(u *User, t *Transaction) {
	t.ID = d.NextTxID
	t.UserID = u.ID
	d.NextTxID++
	d.Transactions[t.ID] = t
	u.Accounts[t.Account].Balance += t.Amount
}

func (d *Data) deleteTransaction(u *User, t *Transaction) {
	delete(d.Transactions, t.ID)
	if a := u.Accounts[t.Account]; a != nil {
		a.Balance -= t.Amount
	}
}

// userTransaction returns the transaction with the given id if it belongs to u.
func (d *Data) userTransaction(u *User, id int64) *Transaction {
	t := d.Transactions[id]
	if t == nil || t.UserID != u.ID {
		return nil
	}
	return t
}

// DB guards Data with a mutex and persists it to a JSON file after every update.
type DB struct {
	mu   sync.Mutex
	path string
	data *Data
}

func OpenDB(path string) (*DB, error) {
	db := &DB{path: path, data: newData()}
	raw, err := os.ReadFile(path)
	if errors.Is(err, fs.ErrNotExist) {
		return db, nil
	}
	if err != nil {
		return nil, err
	}
	if err := json.Unmarshal(raw, db.data); err != nil {
		return nil, fmt.Errorf("decode %s: %w", path, err)
	}
	d := db.data
	d.emails = make(map[string]int64, len(d.Users))
	for id, u := range d.Users {
		d.emails[u.Email] = id
		if u.Rates == nil {
			u.Rates = map[string]int64{}
		}
		if u.Accounts == nil {
			u.Accounts = map[string]*Account{}
		}
	}
	if d.Tokens == nil {
		d.Tokens = map[string]int64{}
	}
	if d.Transactions == nil {
		d.Transactions = map[int64]*Transaction{}
	}
	return db, nil
}

// View runs fn with read access to the data.
func (db *DB) View(fn func(*Data) error) error {
	db.mu.Lock()
	defer db.mu.Unlock()
	return fn(db.data)
}

// Update runs fn with write access and persists the data if fn succeeds.
// fn must not modify the data when it returns an error.
func (db *DB) Update(fn func(*Data) error) error {
	db.mu.Lock()
	defer db.mu.Unlock()
	if err := fn(db.data); err != nil {
		return err
	}
	return db.save()
}

func (db *DB) save() error {
	raw, err := json.Marshal(db.data)
	if err != nil {
		return err
	}
	tmp, err := os.CreateTemp(filepath.Dir(db.path), ".ledger-*.tmp")
	if err != nil {
		return err
	}
	defer os.Remove(tmp.Name()) // no-op after a successful rename
	if _, err := tmp.Write(raw); err != nil {
		tmp.Close()
		return err
	}
	if err := tmp.Sync(); err != nil {
		tmp.Close()
		return err
	}
	if err := tmp.Close(); err != nil {
		return err
	}
	return os.Rename(tmp.Name(), db.path)
}
