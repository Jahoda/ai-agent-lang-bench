use std::collections::VecDeque;
use std::io::{self, BufRead};

const DIRECTIONS: [(isize, isize); 4] = [(1, 0), (-1, 0), (0, 1), (0, -1)];

fn shortest_path(grid: &[Vec<u8>]) -> Option<usize> {
    let start = grid
        .iter()
        .enumerate()
        .find_map(|(r, row)| row.iter().position(|&b| b == b'S').map(|c| (r, c)))?;
    let mut dist: Vec<Vec<Option<usize>>> = grid.iter().map(|row| vec![None; row.len()]).collect();
    dist[start.0][start.1] = Some(0);
    let mut queue = VecDeque::from([start]);
    while let Some((r, c)) = queue.pop_front() {
        let d = dist[r][c]?;
        if grid[r][c] == b'E' {
            return Some(d);
        }
        for (dr, dc) in DIRECTIONS {
            let (Some(nr), Some(nc)) = (r.checked_add_signed(dr), c.checked_add_signed(dc)) else {
                continue;
            };
            let open = grid
                .get(nr)
                .and_then(|row| row.get(nc))
                .is_some_and(|&b| b != b'#');
            if open && dist[nr][nc].is_none() {
                dist[nr][nc] = Some(d + 1);
                queue.push_back((nr, nc));
            }
        }
    }
    None
}

fn main() {
    let grid: Vec<Vec<u8>> = io::stdin()
        .lock()
        .lines()
        .map(|l| l.expect("failed to read stdin").trim().to_string())
        .filter(|l| !l.is_empty())
        .map(String::into_bytes)
        .collect();
    match shortest_path(&grid) {
        Some(d) => println!("{d}"),
        None => println!("-1"),
    }
}
