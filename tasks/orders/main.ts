import { readFileSync } from "node:fs";

interface Item {
  sku: string;
  qty: number;
  price: number;
}

interface Order {
  id: number;
  customer: string;
  items: Item[];
}

interface Summary {
  customer: string;
  orders: number;
  total: number;
}

const orders: Order[] = JSON.parse(readFileSync(0, "utf8"));
const summaries = new Map<string, Summary>();

for (const order of orders) {
  const summary = summaries.get(order.customer) ?? {
    customer: order.customer,
    orders: 0,
    total: 0,
  };
  summary.orders += 1;
  summary.total += order.items.reduce((sum, i) => sum + i.qty * i.price, 0);
  summaries.set(order.customer, summary);
}

const ranked = [...summaries.values()].sort(
  (a, b) => b.total - a.total || a.customer.localeCompare(b.customer),
);
for (const s of ranked) {
  console.log(`${s.customer} ${s.orders} ${s.total.toFixed(2)}`);
}
