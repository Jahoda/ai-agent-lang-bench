import sys
from collections import deque

DIRECTIONS = ((1, 0), (-1, 0), (0, 1), (0, -1))


def shortest_path(grid: list[str]) -> int:
    start = next(
        (r, c) for r, row in enumerate(grid) for c, ch in enumerate(row) if ch == "S"
    )
    dist = {start: 0}
    queue = deque([start])
    while queue:
        r, c = queue.popleft()
        if grid[r][c] == "E":
            return dist[(r, c)]
        for dr, dc in DIRECTIONS:
            nr, nc = r + dr, c + dc
            if not (0 <= nr < len(grid) and 0 <= nc < len(grid[nr])):
                continue
            if grid[nr][nc] != "#" and (nr, nc) not in dist:
                dist[(nr, nc)] = dist[(r, c)] + 1
                queue.append((nr, nc))
    return -1


def main() -> None:
    grid = [line.strip() for line in sys.stdin if line.strip()]
    print(shortest_path(grid))


if __name__ == "__main__":
    main()
