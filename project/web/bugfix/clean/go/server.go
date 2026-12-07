package main

import (
	"encoding/json"
	"errors"
	"io"
	"log"
	"net/http"
	"strings"
)

const maxBodyBytes = 1 << 20

// apiError is an error with a fixed HTTP status and JSON body.
type apiError struct {
	status int
	code   string
}

func (e *apiError) Error() string { return e.code }

var (
	errBadRequest         = &apiError{http.StatusBadRequest, "bad_request"}
	errUnauthenticated    = &apiError{http.StatusUnauthorized, "unauthenticated"}
	errInvalidCredentials = &apiError{http.StatusUnauthorized, "invalid_credentials"}
	errNotFound           = &apiError{http.StatusNotFound, "not_found"}
)

// request carries the parsed parts of an incoming request to a handler.
type request struct {
	*http.Request
	userID    int64  // authenticated user, 0 for public endpoints
	tokenHash string // hash of the bearer token used
	body      []byte
	bodyErr   error
}

// object decodes the request body as a JSON object.
func (r *request) object() (object, error) {
	if r.bodyErr != nil {
		return nil, errBadRequest
	}
	o, ok := decodeObject(r.body)
	if !ok {
		return nil, errBadRequest
	}
	return o, nil
}

// handlerFunc handles an API request, returning the status and the value to encode as JSON
// (nil for no body), or an error.
type handlerFunc func(r *request) (int, any, error)

type server struct {
	db *DB
}

func newServer(db *DB) *server { return &server{db: db} }

func (s *server) routes() http.Handler {
	mux := http.NewServeMux()
	mux.HandleFunc("GET /health", func(w http.ResponseWriter, _ *http.Request) {
		writeJSON(w, http.StatusOK, map[string]string{"status": "ok"})
	})

	mux.Handle("POST /users", s.public(s.createUser))
	mux.Handle("POST /tokens", s.public(s.createToken))
	mux.Handle("DELETE /tokens/current", s.private(s.deleteToken))
	mux.Handle("GET /me", s.private(s.me))

	mux.Handle("PUT /rates/{currency}", s.private(s.putRate))
	mux.Handle("GET /rates", s.private(s.listRates))

	mux.Handle("POST /accounts", s.private(s.createAccount))
	mux.Handle("GET /accounts", s.private(s.listAccounts))
	mux.Handle("GET /accounts/{name}", s.private(s.getAccount))
	mux.Handle("POST /accounts/{name}/transactions", s.private(s.createTransaction))
	mux.Handle("GET /accounts/{name}/transactions", s.private(s.listTransactions))

	mux.Handle("GET /transactions/{id}", s.private(s.getTransaction))
	mux.Handle("DELETE /transactions/{id}", s.private(s.deleteTransaction))
	mux.Handle("POST /transfers", s.private(s.createTransfer))
	mux.Handle("GET /reports/{month}", s.private(s.report))

	// Matches every request no other pattern does, including other methods on known paths.
	mux.HandleFunc("/", func(w http.ResponseWriter, _ *http.Request) {
		writeError(w, errNotFound)
	})
	return mux
}

func (s *server) public(h handlerFunc) http.Handler {
	return s.wrap(h, false)
}

func (s *server) private(h handlerFunc) http.Handler {
	return s.wrap(h, true)
}

func (s *server) wrap(h handlerFunc, auth bool) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, hr *http.Request) {
		r := &request{Request: hr}
		if auth {
			if err := s.authenticate(r); err != nil {
				writeError(w, err)
				return
			}
		}
		r.body, r.bodyErr = io.ReadAll(http.MaxBytesReader(w, hr.Body, maxBodyBytes))

		status, body, err := h(r)
		if err != nil {
			writeError(w, err)
			return
		}
		if body == nil {
			w.WriteHeader(status)
			return
		}
		writeJSON(w, status, body)
	})
}

func (s *server) authenticate(r *request) error {
	token, ok := strings.CutPrefix(r.Header.Get("Authorization"), "Bearer ")
	if !ok || token == "" {
		return errUnauthenticated
	}
	hash := hashToken(token)
	return s.db.View(func(d *Data) error {
		id, ok := d.Tokens[hash]
		if !ok || d.Users[id] == nil {
			return errUnauthenticated
		}
		r.userID, r.tokenHash = id, hash
		return nil
	})
}

func writeJSON(w http.ResponseWriter, status int, v any) {
	body, err := json.Marshal(v)
	if err != nil {
		log.Printf("encode response: %v", err)
		w.WriteHeader(http.StatusInternalServerError)
		return
	}
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	w.Write(body)
}

func writeError(w http.ResponseWriter, err error) {
	var apiErr *apiError
	var fields fieldErrors
	switch {
	case errors.As(err, &apiErr):
		writeJSON(w, apiErr.status, map[string]string{"error": apiErr.code})
	case errors.As(err, &fields):
		writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"error": "validation", "fields": fields})
	default:
		log.Printf("internal error: %v", err)
		writeJSON(w, http.StatusInternalServerError, map[string]string{"error": "internal"})
	}
}
