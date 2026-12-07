"""Field validation: each parser returns the normalised value or raises Invalid(code)."""

import datetime
import re
from collections.abc import Callable
from typing import Any

from .errors import validation_failed
from .money import parse_decimal

EMAIL_RE = re.compile(r"[^@\s]+@[^@\s]+\.[^@\s]+")
NAME_RE = re.compile(r"[a-z][a-z0-9_-]{0,31}")
CURRENCY_RE = re.compile(r"[A-Z]{3}")
DATE_RE = re.compile(r"[0-9]{4}-[0-9]{2}-[0-9]{2}")
MONTH_RE = re.compile(r"[0-9]{4}-(0[1-9]|1[0-2])")
AMOUNT_RE = re.compile(r"-?[0-9]+(\.[0-9]{1,2})?")
RATE_RE = re.compile(r"[0-9]+(\.[0-9]{1,6})?")
POSITIVE_INT_RE = re.compile(r"[1-9][0-9]*")

MAX_EMAIL_LENGTH = 254
MAX_NOTE_LENGTH = 200


class Invalid(Exception):
    def __init__(self, code: str = "invalid"):
        super().__init__(code)
        self.code = code


def is_missing(value: Any) -> bool:
    return value is None or value == ""


def _string(value: Any) -> str:
    if not isinstance(value, str):
        raise Invalid()
    return value


def _matching(pattern: re.Pattern, value: Any) -> str:
    text = _string(value)
    if not pattern.fullmatch(text):
        raise Invalid()
    return text


def email(value: Any) -> str:
    text = _string(value)
    if len(text) > MAX_EMAIL_LENGTH or not EMAIL_RE.fullmatch(text):
        raise Invalid()
    return text.lower()


def password(value: Any) -> str:
    text = _string(value)
    if not 8 <= len(text) <= 72:
        raise Invalid()
    return text


def name(value: Any) -> str:
    return _matching(NAME_RE, value)


def currency(value: Any) -> str:
    return _matching(CURRENCY_RE, value)


def date(value: Any) -> str:
    text = _matching(DATE_RE, value)
    try:
        datetime.date.fromisoformat(text)
    except ValueError:
        raise Invalid() from None
    return text


def month(value: Any) -> str:
    return _matching(MONTH_RE, value)


def amount(value: Any) -> int:
    """Amount in cents."""
    return parse_decimal(_matching(AMOUNT_RE, value), 2)


def nonzero_amount(value: Any) -> int:
    cents = amount(value)
    if cents == 0:
        raise Invalid("zero")
    return cents


def positive_amount(value: Any) -> int:
    cents = amount(value)
    if cents <= 0:
        raise Invalid("not_positive")
    return cents


def rate(value: Any) -> int:
    """Rate in micro-units."""
    micros = parse_decimal(_matching(RATE_RE, value), 6)
    if micros <= 0:
        raise Invalid()
    return micros


def note(value: Any) -> str:
    if value is None:
        return ""
    text = _string(value)
    if len(text) > MAX_NOTE_LENGTH:
        raise Invalid()
    return text


def positive_int(value: Any) -> int:
    return int(_matching(POSITIVE_INT_RE, value))


class Validator:
    """Collects the first failing code of every field and raises them all at once."""

    def __init__(self) -> None:
        self.errors: dict[str, str] = {}

    def field(self, field: str, value: Any, parse: Callable[[Any], Any], *,
              required: bool = True, default: Any = None) -> Any:
        if is_missing(value):
            if required:
                self.errors[field] = "required"
            return default
        try:
            return parse(value)
        except Invalid as exc:
            self.errors[field] = exc.code
            return default

    def fail(self, field: str, code: str) -> None:
        self.errors.setdefault(field, code)

    @property
    def ok(self) -> bool:
        return not self.errors

    def check(self) -> None:
        if self.errors:
            raise validation_failed(dict(self.errors))
