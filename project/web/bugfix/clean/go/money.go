package main

import (
	"fmt"
	"math/big"
	"regexp"
	"strconv"
	"strings"
)

const (
	baseCurrency = "CZK"
	rateScale    = 1_000_000 // rates are stored in millionths
)

var (
	amountRe = regexp.MustCompile(`^-?[0-9]+(\.[0-9]{1,2})?$`)
	rateRe   = regexp.MustCompile(`^[0-9]+(\.[0-9]{1,6})?$`)
)

// parseFixed converts a decimal string already matched by a regexp into an integer scaled by
// 10^decimals. It reports false on overflow.
func parseFixed(s string, decimals int) (int64, bool) {
	neg := strings.HasPrefix(s, "-")
	s = strings.TrimPrefix(s, "-")
	intPart, frac, _ := strings.Cut(s, ".")
	frac += strings.Repeat("0", decimals-len(frac))
	n, err := strconv.ParseInt(intPart+frac, 10, 64)
	if err != nil {
		return 0, false
	}
	if neg {
		n = -n
	}
	return n, true
}

// parseAmount parses an amount string into cents.
func parseAmount(s string) (int64, bool) {
	if !amountRe.MatchString(s) {
		return 0, false
	}
	return parseFixed(s, 2)
}

// parseRate parses a positive rate string into millionths.
func parseRate(s string) (int64, bool) {
	if !rateRe.MatchString(s) {
		return 0, false
	}
	r, ok := parseFixed(s, 6)
	return r, ok && r > 0
}

func formatFixed(n int64, decimals int, scale uint64) string {
	sign := ""
	abs := uint64(n)
	if n < 0 {
		sign = "-"
		abs = uint64(-(n + 1)) + 1
	}
	return fmt.Sprintf("%s%d.%0*d", sign, abs/scale, decimals, abs%scale)
}

func formatAmount(cents int64) string { return formatFixed(cents, 2, 100) }
func formatRate(micros int64) string  { return formatFixed(micros, 6, rateScale) }

// divRound returns a/b rounded half away from zero.
func divRound(a, b *big.Int) int64 {
	q, r := new(big.Int).QuoRem(a, b, new(big.Int))
	twice := new(big.Int).Abs(r)
	twice.Lsh(twice, 1)
	if twice.Cmp(new(big.Int).Abs(b)) >= 0 {
		if a.Sign()*b.Sign() < 0 {
			q.Sub(q, big.NewInt(1))
		} else {
			q.Add(q, big.NewInt(1))
		}
	}
	return q.Int64()
}

// toBase converts cents in a currency with the given rate into base currency cents.
func toBase(cents, rate int64) int64 {
	return divRound(new(big.Int).Mul(big.NewInt(cents), big.NewInt(rate)), big.NewInt(rateScale))
}

// fromBase converts base currency cents into a currency with the given rate.
func fromBase(cents, rate int64) int64 {
	return divRound(new(big.Int).Mul(big.NewInt(cents), big.NewInt(rateScale)), big.NewInt(rate))
}

// convert converts cents from one currency to another using the user's rates, which must
// exist for both currencies.
func (u *User) convert(cents int64, from, to string) int64 {
	if from == to {
		return cents
	}
	if from != baseCurrency {
		r, _ := u.rate(from)
		cents = toBase(cents, r)
	}
	if to != baseCurrency {
		r, _ := u.rate(to)
		cents = fromBase(cents, r)
	}
	return cents
}
