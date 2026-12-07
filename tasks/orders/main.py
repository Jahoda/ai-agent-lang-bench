import json
import sys
from dataclasses import dataclass


@dataclass
class Summary:
    customer: str
    orders: int = 0
    total: float = 0.0


def main() -> None:
    orders = json.load(sys.stdin)
    summaries: dict[str, Summary] = {}
    for order in orders:
        customer = order["customer"]
        summary = summaries.setdefault(customer, Summary(customer))
        summary.orders += 1
        summary.total += sum(i["qty"] * i["price"] for i in order["items"])
    ranked = sorted(summaries.values(), key=lambda s: (-s.total, s.customer))
    for s in ranked:
        print(f"{s.customer} {s.orders} {s.total:.2f}")


if __name__ == "__main__":
    main()
