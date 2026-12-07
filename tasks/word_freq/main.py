import re
import sys
from collections import Counter


def main() -> None:
    text = sys.stdin.read().lower()
    counts = Counter(re.findall(r"[a-z]+", text))
    top = sorted(counts.items(), key=lambda kv: (-kv[1], kv[0]))[:10]
    for word, count in top:
        print(f"{word} {count}")


if __name__ == "__main__":
    main()
