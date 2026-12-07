use std::error::Error;
use std::f64::consts::PI;
use std::io::{self, Read};

trait Shape {
    fn name(&self) -> &'static str;
    fn area(&self) -> f64;
}

struct Circle {
    radius: f64,
}

impl Shape for Circle {
    fn name(&self) -> &'static str {
        "circle"
    }

    fn area(&self) -> f64 {
        PI * self.radius * self.radius
    }
}

struct Rectangle {
    width: f64,
    height: f64,
}

impl Shape for Rectangle {
    fn name(&self) -> &'static str {
        "rect"
    }

    fn area(&self) -> f64 {
        self.width * self.height
    }
}

struct Triangle {
    a: f64,
    b: f64,
    c: f64,
}

impl Shape for Triangle {
    fn name(&self) -> &'static str {
        "triangle"
    }

    fn area(&self) -> f64 {
        let s = (self.a + self.b + self.c) / 2.0;
        (s * (s - self.a) * (s - self.b) * (s - self.c)).sqrt()
    }
}

fn parse(line: &str) -> Result<Box<dyn Shape>, Box<dyn Error>> {
    let mut parts = line.split_whitespace();
    let kind = parts.next().ok_or("empty line")?;
    let n = parts.map(str::parse).collect::<Result<Vec<f64>, _>>()?;
    match kind {
        "circle" => Ok(Box::new(Circle { radius: n[0] })),
        "rect" => Ok(Box::new(Rectangle {
            width: n[0],
            height: n[1],
        })),
        "triangle" => Ok(Box::new(Triangle {
            a: n[0],
            b: n[1],
            c: n[2],
        })),
        _ => Err(format!("unknown shape: {kind}").into()),
    }
}

fn main() -> Result<(), Box<dyn Error>> {
    let mut input = String::new();
    io::stdin().read_to_string(&mut input)?;
    let mut shapes = input
        .lines()
        .filter(|l| !l.trim().is_empty())
        .map(parse)
        .collect::<Result<Vec<_>, _>>()?;
    shapes.sort_by(|a, b| b.area().total_cmp(&a.area()));
    for shape in &shapes {
        println!("{} {:.2}", shape.name(), shape.area());
    }
    println!("total {:.2}", shapes.iter().map(|s| s.area()).sum::<f64>());
    Ok(())
}
