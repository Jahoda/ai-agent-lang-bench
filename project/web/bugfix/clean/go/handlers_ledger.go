package main

import (
	"cmp"
	"net/http"
	"slices"
	"strings"
)

const transferCategory = "transfer"

type rateView struct {
	Currency string `json:"currency"`
	Rate     string `json:"rate"`
}

type accountView struct {
	Name     string `json:"name"`
	Currency string `json:"currency"`
	Balance  string `json:"balance"`
}

func newAccountView(a *Account) accountView {
	return accountView{a.Name, a.Currency, formatAmount(a.Balance)}
}

type transactionView struct {
	ID       int64  `json:"id"`
	Account  string `json:"account"`
	Date     string `json:"date"`
	Amount   string `json:"amount"`
	Category string `json:"category"`
	Note     string `json:"note"`
	LinkedID *int64 `json:"linked_id"`
}

func newTransactionView(t *Transaction) transactionView {
	return transactionView{t.ID, t.Account, t.Date, formatAmount(t.Amount), t.Category, t.Note, t.LinkedID}
}

// ---- Rates ----

func (s *server) putRate(r *request) (int, any, error) {
	body, err := r.object()
	if err != nil {
		return 0, nil, err
	}
	currency := r.PathValue("currency")
	errs := fieldErrors{}
	switch {
	case !validCurrency(currency):
		errs.add("currency", codeInvalid)
	case currency == baseCurrency:
		errs.add("currency", "base_currency")
	}
	rateVal := body.get("rate")
	errs.add("rate", rateVal.check(validRate))
	if len(errs) > 0 {
		return 0, nil, errs
	}
	rate, _ := parseRate(rateVal.s)

	err = s.db.Update(func(d *Data) error {
		d.Users[r.userID].Rates[currency] = rate
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusOK, rateView{currency, formatRate(rate)}, nil
}

func (s *server) listRates(r *request) (int, any, error) {
	views := []rateView{}
	s.db.View(func(d *Data) error {
		for cur, rate := range d.Users[r.userID].Rates {
			views = append(views, rateView{cur, formatRate(rate)})
		}
		return nil
	})
	slices.SortFunc(views, func(a, b rateView) int { return strings.Compare(a.Currency, b.Currency) })
	return http.StatusOK, map[string]any{"data": views}, nil
}

// ---- Accounts ----

func (s *server) createAccount(r *request) (int, any, error) {
	body, err := r.object()
	if err != nil {
		return 0, nil, err
	}
	nameVal, currencyVal := body.get("name"), body.get("currency")
	errs := fieldErrors{}
	errs.add("name", nameVal.check(validName))
	errs.add("currency", currencyVal.check(validCurrency))

	var view accountView
	err = s.db.Update(func(d *Data) error {
		u := d.Users[r.userID]
		if _, failed := errs["name"]; !failed && u.Accounts[nameVal.s] != nil {
			errs.add("name", "taken")
		}
		if _, failed := errs["currency"]; !failed {
			if _, ok := u.rate(currencyVal.s); !ok {
				errs.add("currency", "no_rate")
			}
		}
		if len(errs) > 0 {
			return errs
		}
		a := &Account{Name: nameVal.s, Currency: currencyVal.s}
		u.Accounts[a.Name] = a
		view = newAccountView(a)
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusCreated, view, nil
}

func (s *server) listAccounts(r *request) (int, any, error) {
	currencyVal := queryValue(r.URL.Query(), "currency")
	currency := baseCurrency
	if currencyVal.kind == text {
		currency = currencyVal.s
	}

	var resp map[string]any
	err := s.db.View(func(d *Data) error {
		u := d.Users[r.userID]
		if !validCurrency(currency) {
			return fieldErrors{"currency": codeInvalid}
		}
		if _, ok := u.rate(currency); !ok {
			return fieldErrors{"currency": "no_rate"}
		}
		accounts := make([]*Account, 0, len(u.Accounts))
		for _, a := range u.Accounts {
			accounts = append(accounts, a)
		}
		slices.SortFunc(accounts, func(a, b *Account) int { return strings.Compare(a.Name, b.Name) })

		views := make([]accountView, len(accounts))
		var total int64
		for i, a := range accounts {
			views[i] = newAccountView(a)
			total += u.convert(a.Balance, a.Currency, currency)
		}
		resp = map[string]any{
			"data":  views,
			"total": map[string]string{"currency": currency, "amount": formatAmount(total)},
		}
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusOK, resp, nil
}

func (s *server) getAccount(r *request) (int, any, error) {
	var view accountView
	err := s.db.View(func(d *Data) error {
		a := d.Users[r.userID].Accounts[r.PathValue("name")]
		if a == nil {
			return errNotFound
		}
		view = newAccountView(a)
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusOK, view, nil
}

// ---- Transactions ----

func (s *server) createTransaction(r *request) (int, any, error) {
	var view transactionView
	err := s.db.Update(func(d *Data) error {
		u := d.Users[r.userID]
		a := u.Accounts[r.PathValue("name")]
		if a == nil {
			return errNotFound
		}
		body, err := r.object()
		if err != nil {
			return err
		}

		errs := fieldErrors{}
		dateVal, amountVal, categoryVal := body.get("date"), body.get("amount"), body.get("category")
		errs.add("date", dateVal.check(validDate))
		errs.add("amount", amountVal.check(validAmount))
		amount, _ := parseAmount(amountVal.s)
		if _, failed := errs["amount"]; !failed && amount == 0 {
			errs.add("amount", "zero")
		}
		errs.add("category", categoryVal.check(validName))
		noteText, noteCode := note(body)
		errs.add("note", noteCode)
		if len(errs) > 0 {
			return errs
		}

		t := &Transaction{
			Account:  a.Name,
			Date:     dateVal.s,
			Amount:   amount,
			Category: categoryVal.s,
			Note:     noteText,
		}
		d.addTransaction(u, t)
		view = newTransactionView(t)
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusCreated, view, nil
}

func (s *server) listTransactions(r *request) (int, any, error) {
	var resp map[string]any
	err := s.db.View(func(d *Data) error {
		u := d.Users[r.userID]
		a := u.Accounts[r.PathValue("name")]
		if a == nil {
			return errNotFound
		}

		q := r.URL.Query()
		errs := fieldErrors{}
		from, to, category := queryValue(q, "from"), queryValue(q, "to"), queryValue(q, "category")
		errs.add("from", from.checkOptional(validDate))
		errs.add("to", to.checkOptional(validDate))
		errs.add("category", category.checkOptional(validName))
		page, perPage := int64(1), int64(20)
		if v := queryValue(q, "page"); v.kind == text {
			var ok bool
			if page, ok = parsePositive(v.s); !ok {
				errs.add("page", codeInvalid)
			}
		}
		if v := queryValue(q, "per_page"); v.kind == text {
			var ok bool
			if perPage, ok = parsePositive(v.s); !ok || perPage > 100 {
				errs.add("per_page", codeInvalid)
			}
		}
		if len(errs) > 0 {
			return errs
		}

		var matched []*Transaction
		for _, t := range d.Transactions {
			if t.UserID != u.ID || t.Account != a.Name ||
				(from.kind == text && t.Date < from.s) ||
				(to.kind == text && t.Date > to.s) ||
				(category.kind == text && t.Category != category.s) {
				continue
			}
			matched = append(matched, t)
		}
		slices.SortFunc(matched, func(x, y *Transaction) int {
			return cmp.Or(strings.Compare(x.Date, y.Date), cmp.Compare(x.ID, y.ID))
		})

		total := int64(len(matched))
		views := []transactionView{}
		if page-1 < (total+perPage-1)/perPage {
			start := (page - 1) * perPage
			end := min(start+perPage, total)
			for _, t := range matched[start:end] {
				views = append(views, newTransactionView(t))
			}
		}
		resp = map[string]any{"data": views, "page": page, "per_page": perPage, "total": total}
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusOK, resp, nil
}

// transactionID parses the {id} path value; anything but a plain decimal id is not found.
func transactionID(r *request) (int64, bool) {
	return parsePositive(r.PathValue("id"))
}

func (s *server) getTransaction(r *request) (int, any, error) {
	id, ok := transactionID(r)
	if !ok {
		return 0, nil, errNotFound
	}
	var view transactionView
	err := s.db.View(func(d *Data) error {
		t := d.userTransaction(d.Users[r.userID], id)
		if t == nil {
			return errNotFound
		}
		view = newTransactionView(t)
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusOK, view, nil
}

func (s *server) deleteTransaction(r *request) (int, any, error) {
	id, ok := transactionID(r)
	if !ok {
		return 0, nil, errNotFound
	}
	err := s.db.Update(func(d *Data) error {
		u := d.Users[r.userID]
		t := d.userTransaction(u, id)
		if t == nil {
			return errNotFound
		}
		d.deleteTransaction(u, t)
		if t.LinkedID != nil {
			if linked := d.userTransaction(u, *t.LinkedID); linked != nil {
				d.deleteTransaction(u, linked)
			}
		}
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusNoContent, nil, nil
}

// ---- Transfers ----

func (s *server) createTransfer(r *request) (int, any, error) {
	body, err := r.object()
	if err != nil {
		return 0, nil, err
	}
	var resp map[string]transactionView
	err = s.db.Update(func(d *Data) error {
		u := d.Users[r.userID]
		errs := fieldErrors{}

		account := func(field string) *Account {
			v := body.get(field)
			if v.kind == missing {
				errs.add(field, codeRequired)
				return nil
			}
			a := u.Accounts[v.s]
			if v.kind != text || a == nil {
				errs.add(field, "unknown_account")
				return nil
			}
			return a
		}
		from, to := account("from"), account("to")

		dateVal, amountVal := body.get("date"), body.get("amount")
		errs.add("date", dateVal.check(validDate))
		errs.add("amount", amountVal.check(validAmount))
		amount, _ := parseAmount(amountVal.s)
		if _, failed := errs["amount"]; !failed && amount <= 0 {
			errs.add("amount", "not_positive")
		}
		if len(errs) == 0 && from == to {
			errs.add("to", "same_account")
		}
		if len(errs) > 0 {
			return errs
		}

		out := &Transaction{
			Account:  from.Name,
			Date:     dateVal.s,
			Amount:   -amount,
			Category: transferCategory,
			Note:     "to " + to.Name,
		}
		in := &Transaction{
			Account:  to.Name,
			Date:     dateVal.s,
			Amount:   u.convert(amount, from.Currency, to.Currency),
			Category: transferCategory,
			Note:     "from " + from.Name,
		}
		d.addTransaction(u, out)
		d.addTransaction(u, in)
		out.LinkedID, in.LinkedID = &in.ID, &out.ID
		resp = map[string]transactionView{"from": newTransactionView(out), "to": newTransactionView(in)}
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusCreated, resp, nil
}

// ---- Reports ----

type reportLine struct {
	Category string `json:"category,omitempty"`
	Income   string `json:"income"`
	Expense  string `json:"expense"`
	Net      string `json:"net"`
}

type sums struct{ income, expense int64 }

func (s *sums) add(cents int64, positive bool) {
	if positive {
		s.income += cents
	} else {
		s.expense += cents
	}
}

func (s sums) net() int64 { return s.income + s.expense }

func (s sums) line(category string) reportLine {
	return reportLine{category, formatAmount(s.income), formatAmount(s.expense), formatAmount(s.net())}
}

func (s *server) report(r *request) (int, any, error) {
	month := r.PathValue("month")
	if !validMonth(month) {
		return 0, nil, fieldErrors{"month": codeInvalid}
	}
	prefix := month + "-"

	byCategory := map[string]*sums{}
	var total sums
	s.db.View(func(d *Data) error {
		u := d.Users[r.userID]
		for _, t := range d.Transactions {
			if t.UserID != u.ID || t.Category == transferCategory || !strings.HasPrefix(t.Date, prefix) {
				continue
			}
			a := u.Accounts[t.Account]
			cents := u.convert(t.Amount, a.Currency, baseCurrency)
			c := byCategory[t.Category]
			if c == nil {
				c = &sums{}
				byCategory[t.Category] = c
			}
			c.add(cents, t.Amount > 0)
			total.add(cents, t.Amount > 0)
		}
		return nil
	})

	categories := make([]string, 0, len(byCategory))
	for c := range byCategory {
		categories = append(categories, c)
	}
	slices.SortFunc(categories, func(a, b string) int {
		return cmp.Or(cmp.Compare(byCategory[a].net(), byCategory[b].net()), strings.Compare(a, b))
	})
	lines := make([]reportLine, len(categories))
	for i, c := range categories {
		lines[i] = byCategory[c].line(c)
	}

	return http.StatusOK, map[string]any{
		"month":      month,
		"currency":   baseCurrency,
		"categories": lines,
		"total":      total.line(""),
	}, nil
}
