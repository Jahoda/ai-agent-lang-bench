import { readFileSync } from "node:fs";

interface Employee {
  department: string;
  salary: number;
  age: number;
}

const [header, ...lines] = readFileSync(0, "utf8").trim().split("\n");
const columns = header.split(",");
const groups = new Map<string, Employee[]>();

for (const line of lines) {
  const values = line.split(",");
  const row = Object.fromEntries(columns.map((col, i) => [col, values[i]]));
  const employee: Employee = {
    department: row.department,
    salary: Number(row.salary),
    age: Number(row.age),
  };
  const group = groups.get(employee.department) ?? [];
  group.push(employee);
  groups.set(employee.department, group);
}

for (const dept of [...groups.keys()].sort()) {
  const rows = groups.get(dept)!;
  const avg = rows.reduce((sum, e) => sum + e.salary, 0) / rows.length;
  const oldest = Math.max(...rows.map((e) => e.age));
  console.log(`${dept} ${rows.length} ${avg.toFixed(2)} ${oldest}`);
}
