use serde::Deserialize;
use std::collections::HashMap;
use std::error::Error;
use std::io;

#[derive(Deserialize)]
struct Item {
    sku: String,
    qty: u32,
    price: f64,
}

#[derive(Deserialize)]
struct Order {
    id: u32,
    customer: String,
    items: Vec<Item>,
}

#[derive(Default)]
struct Summary {
    orders: u32,
    total: f64,
}

fn main() -> Result<(), Box<dyn Error>> {
    let orders: Vec<Order> = serde_json::from_reader(io::stdin())?;
    let mut summaries: HashMap<String, Summary> = HashMap::new();
    for order in orders {
        let summary = summaries.entry(order.customer).or_default();
        summary.orders += 1;
        summary.total += order
            .items
            .iter()
            .map(|i| f64::from(i.qty) * i.price)
            .sum::<f64>();
    }
    let mut ranked: Vec<_> = summaries.into_iter().collect();
    ranked.sort_by(|(ca, a), (cb, b)| b.total.total_cmp(&a.total).then_with(|| ca.cmp(cb)));
    for (customer, s) in ranked {
        println!("{customer} {} {:.2}", s.orders, s.total);
    }
    Ok(())
}
