use std::collections::BTreeMap;
use std::error::Error;
use std::io::{self, Read};

struct Employee {
    salary: f64,
    age: u32,
}

fn main() -> Result<(), Box<dyn Error>> {
    let mut input = String::new();
    io::stdin().read_to_string(&mut input)?;
    let mut lines = input.lines().filter(|l| !l.trim().is_empty());
    let header: Vec<&str> = lines.next().ok_or("empty input")?.split(',').collect();
    let col = |name: &str| {
        header
            .iter()
            .position(|&h| h == name)
            .ok_or(format!("missing column {name}"))
    };
    let (dept_i, salary_i, age_i) = (col("department")?, col("salary")?, col("age")?);
    let mut groups: BTreeMap<String, Vec<Employee>> = BTreeMap::new();
    for line in lines {
        let fields: Vec<&str> = line.split(',').collect();
        groups
            .entry(fields[dept_i].to_string())
            .or_default()
            .push(Employee {
                salary: fields[salary_i].parse()?,
                age: fields[age_i].parse()?,
            });
    }
    for (dept, rows) in &groups {
        let avg = rows.iter().map(|e| e.salary).sum::<f64>() / rows.len() as f64;
        let oldest = rows.iter().map(|e| e.age).max().unwrap_or(0);
        println!("{dept} {} {avg:.2} {oldest}", rows.len());
    }
    Ok(())
}
