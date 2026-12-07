import { readFileSync } from "node:fs";

const DIRECTIONS = [
  [1, 0],
  [-1, 0],
  [0, 1],
  [0, -1],
];

function shortestPath(grid: string[]): number {
  const r0 = grid.findIndex((row) => row.includes("S"));
  const c0 = grid[r0].indexOf("S");
  const dist = new Map<string, number>([[`${r0},${c0}`, 0]]);
  const queue: [number, number][] = [[r0, c0]];
  for (let head = 0; head < queue.length; head++) {
    const [r, c] = queue[head];
    const d = dist.get(`${r},${c}`)!;
    if (grid[r][c] === "E") return d;
    for (const [dr, dc] of DIRECTIONS) {
      const nr = r + dr;
      const nc = c + dc;
      if (nr < 0 || nr >= grid.length || nc < 0 || nc >= grid[nr].length) {
        continue;
      }
      const key = `${nr},${nc}`;
      if (grid[nr][nc] !== "#" && !dist.has(key)) {
        dist.set(key, d + 1);
        queue.push([nr, nc]);
      }
    }
  }
  return -1;
}

const grid = readFileSync(0, "utf8")
  .split("\n")
  .map((line) => line.trim())
  .filter((line) => line !== "");
console.log(shortestPath(grid));
