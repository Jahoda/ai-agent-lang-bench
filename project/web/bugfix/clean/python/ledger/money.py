"""Exact money arithmetic: amounts are integer cents, rates are integer micro-units."""

BASE_CURRENCY = "CZK"
RATE_SCALE = 1_000_000  # rates are stored as integer millionths of CZK per unit


def div_round(numerator: int, denominator: int) -> int:
    """Divide integers, rounding half away from zero."""
    if denominator <= 0:
        raise ValueError("denominator must be positive")
    quotient = (abs(numerator) * 2 + denominator) // (2 * denominator)
    return -quotient if numerator < 0 else quotient


def to_base(cents: int, rate: int) -> int:
    """Convert cents of a currency with the given rate (micro-units) into CZK cents."""
    return div_round(cents * rate, RATE_SCALE)


def from_base(cents: int, rate: int) -> int:
    """Convert CZK cents into cents of a currency with the given rate (micro-units)."""
    return div_round(cents * RATE_SCALE, rate)


def convert(cents: int, source: str, target: str, rates: dict[str, int]) -> int:
    """Convert between currencies via CZK. `rates` must contain every non-base currency used."""
    if source == target:
        return cents
    if source != BASE_CURRENCY:
        cents = to_base(cents, rates[source])
    if target != BASE_CURRENCY:
        cents = from_base(cents, rates[target])
    return cents


def format_cents(cents: int) -> str:
    sign = "-" if cents < 0 else ""
    whole, frac = divmod(abs(cents), 100)
    return f"{sign}{whole}.{frac:02d}"


def format_rate(micros: int) -> str:
    whole, frac = divmod(micros, RATE_SCALE)
    return f"{whole}.{frac:06d}"


def parse_decimal(text: str, places: int) -> int:
    """Parse an already format-checked decimal string into an integer scaled by 10**places."""
    negative = text.startswith("-")
    whole, _, frac = text.lstrip("-").partition(".")
    value = int(whole) * 10**places + int(frac.ljust(places, "0") or 0)
    return -value if negative else value
