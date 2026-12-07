import { readFileSync } from "node:fs";

const text = readFileSync(0, "utf8").toLowerCase();
const counts = new Map<string, number>();
for (const word of text.match(/[a-z]+/g) ?? []) {
  counts.set(word, (counts.get(word) ?? 0) + 1);
}

const top = [...counts.entries()]
  .sort(([wa, ca], [wb, cb]) => cb - ca || wa.localeCompare(wb))
  .slice(0, 10);

for (const [word, count] of top) {
  console.log(`${word} ${count}`);
}
