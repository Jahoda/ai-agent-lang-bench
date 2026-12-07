import csv
import sys
from collections import defaultdict


def main() -> None:
    groups: dict[str, list[dict[str, str]]] = defaultdict(list)
    for row in csv.DictReader(sys.stdin):
        groups[row["department"]].append(row)
    for dept in sorted(groups):
        rows = groups[dept]
        avg = sum(float(r["salary"]) for r in rows) / len(rows)
        oldest = max(int(r["age"]) for r in rows)
        print(f"{dept} {len(rows)} {avg:.2f} {oldest}")


if __name__ == "__main__":
    main()
