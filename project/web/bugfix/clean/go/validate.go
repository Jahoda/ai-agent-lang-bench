package main

import (
	"bytes"
	"encoding/json"
	"io"
	"net/url"
	"regexp"
	"strconv"
	"time"
	"unicode/utf8"
)

var (
	emailRe    = regexp.MustCompile(`^[^@\s]+@[^@\s]+\.[^@\s]+$`)
	nameRe     = regexp.MustCompile(`^[a-z][a-z0-9_-]{0,31}$`)
	currencyRe = regexp.MustCompile(`^[A-Z]{3}$`)
	dateRe     = regexp.MustCompile(`^[0-9]{4}-[0-9]{2}-[0-9]{2}$`)
	monthRe    = regexp.MustCompile(`^[0-9]{4}-(0[1-9]|1[0-2])$`)
	positiveRe = regexp.MustCompile(`^[1-9][0-9]*$`)
)

const (
	codeRequired = "required"
	codeInvalid  = "invalid"
)

// fieldErrors maps field names to the first failing validation code.
type fieldErrors map[string]string

func (e fieldErrors) Error() string { return "validation failed" }

// add records code for field unless code is empty or the field already failed.
func (e fieldErrors) add(field, code string) {
	if code == "" {
		return
	}
	if _, ok := e[field]; !ok {
		e[field] = code
	}
}

type valueKind int

const (
	missing   valueKind = iota // absent, null or ""
	text                       // non-empty string
	wrongType                  // any other JSON value
)

// value is a single input field from a JSON body or a query string.
type value struct {
	kind valueKind
	s    string
}

// object is a decoded JSON request body.
type object map[string]any

func decodeObject(raw []byte) (object, bool) {
	dec := json.NewDecoder(bytes.NewReader(raw))
	dec.UseNumber()
	var v any
	if err := dec.Decode(&v); err != nil {
		return nil, false
	}
	if _, err := dec.Token(); err != io.EOF {
		return nil, false
	}
	m, ok := v.(map[string]any)
	return m, ok
}

func (o object) get(key string) value {
	switch v := o[key].(type) {
	case nil:
		return value{kind: missing}
	case string:
		if v == "" {
			return value{kind: missing}
		}
		return value{kind: text, s: v}
	default:
		return value{kind: wrongType}
	}
}

func queryValue(q url.Values, key string) value {
	if s := q.Get(key); s != "" {
		return value{kind: text, s: s}
	}
	return value{kind: missing}
}

// check validates a required string value: it returns "required" if missing, "invalid" if not
// a string or rejected by valid, and "" otherwise.
func (v value) check(valid func(string) bool) string {
	switch {
	case v.kind == missing:
		return codeRequired
	case v.kind == wrongType || !valid(v.s):
		return codeInvalid
	}
	return ""
}

// checkOptional is like check but a missing value is accepted.
func (v value) checkOptional(valid func(string) bool) string {
	if v.kind == missing {
		return ""
	}
	return v.check(valid)
}

func validEmail(s string) bool {
	return utf8.RuneCountInString(s) <= 254 && emailRe.MatchString(s)
}

func validPassword(s string) bool {
	n := utf8.RuneCountInString(s)
	return n >= 8 && n <= 72
}

func validName(s string) bool     { return nameRe.MatchString(s) }
func validCurrency(s string) bool { return currencyRe.MatchString(s) }
func validMonth(s string) bool    { return monthRe.MatchString(s) }

func validDate(s string) bool {
	if !dateRe.MatchString(s) {
		return false
	}
	_, err := time.Parse(time.DateOnly, s)
	return err == nil
}

func validAmount(s string) bool {
	_, ok := parseAmount(s)
	return ok
}

func validRate(s string) bool {
	_, ok := parseRate(s)
	return ok
}

// parsePositive parses a decimal integer >= 1 without sign or leading zeros.
func parsePositive(s string) (int64, bool) {
	if !positiveRe.MatchString(s) {
		return 0, false
	}
	n, err := strconv.ParseInt(s, 10, 64)
	return n, err == nil
}

// note validates an optional note field and returns its value.
func note(o object) (string, string) {
	switch v := o["note"].(type) {
	case nil:
		return "", ""
	case string:
		if utf8.RuneCountInString(v) > 200 {
			return "", codeInvalid
		}
		return v, ""
	default:
		return "", codeInvalid
	}
}
