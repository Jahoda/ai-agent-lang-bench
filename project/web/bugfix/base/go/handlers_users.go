package main

import (
	"net/http"
	"strings"
)

type userView struct {
	ID    int64  `json:"id"`
	Email string `json:"email"`
}

func (s *server) createUser(r *request) (int, any, error) {
	body, err := r.object()
	if err != nil {
		return 0, nil, err
	}
	errs := fieldErrors{}
	emailVal, passwordVal := body.get("email"), body.get("password")
	errs.add("email", emailVal.check(validEmail))
	errs.add("password", passwordVal.check(validPassword))
	email := strings.ToLower(emailVal.s)

	// Hash outside the lock; it is deliberately slow.
	var pw PasswordHash
	if len(errs) == 0 {
		if pw, err = hashPassword(passwordVal.s); err != nil {
			return 0, nil, err
		}
	}

	var u *User
	err = s.db.Update(func(d *Data) error {
		if _, failed := errs["email"]; !failed && d.userByEmail(email) != nil {
			errs.add("email", "taken")
		}
		if len(errs) > 0 {
			return errs
		}
		u = d.addUser(email, pw)
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusCreated, userView{u.ID, u.Email}, nil
}

func (s *server) createToken(r *request) (int, any, error) {
	body, err := r.object()
	if err != nil {
		return 0, nil, err
	}
	emailVal, passwordVal := body.get("email"), body.get("password")
	errs := fieldErrors{}
	if emailVal.kind == missing {
		errs.add("email", codeRequired)
	}
	if passwordVal.kind == missing {
		errs.add("password", codeRequired)
	}
	if len(errs) > 0 {
		return 0, nil, errs
	}
	if emailVal.kind != text || passwordVal.kind != text {
		return 0, nil, errInvalidCredentials
	}

	var userID int64
	var pw PasswordHash
	s.db.View(func(d *Data) error {
		if u := d.userByEmail(strings.ToLower(emailVal.s)); u != nil {
			userID, pw = u.ID, u.Password
		}
		return nil
	})
	if userID == 0 || !pw.Matches(passwordVal.s) {
		return 0, nil, errInvalidCredentials
	}

	token, hash := newToken()
	err = s.db.Update(func(d *Data) error {
		if d.Users[userID] == nil {
			return errInvalidCredentials
		}
		d.Tokens[hash] = userID
		return nil
	})
	if err != nil {
		return 0, nil, err
	}
	return http.StatusCreated, map[string]string{"token": token}, nil
}

func (s *server) deleteToken(r *request) (int, any, error) {
	err := s.db.Update(func(d *Data) error {
		delete(d.Tokens, r.tokenHash)
		return nil
	})
	return http.StatusNoContent, nil, err
}

func (s *server) me(r *request) (int, any, error) {
	var view userView
	err := s.db.View(func(d *Data) error {
		u := d.Users[r.userID]
		view = userView{u.ID, u.Email}
		return nil
	})
	return http.StatusOK, view, err
}
