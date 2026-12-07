package main

import (
	"bufio"
	"fmt"
	"os"
	"strings"
)

type point struct{ r, c int }

var directions = []point{{1, 0}, {-1, 0}, {0, 1}, {0, -1}}

func shortestPath(grid []string) int {
	var start point
	for r, row := range grid {
		if c := strings.IndexByte(row, 'S'); c >= 0 {
			start = point{r, c}
		}
	}
	dist := map[point]int{start: 0}
	queue := []point{start}
	for len(queue) > 0 {
		p := queue[0]
		queue = queue[1:]
		if grid[p.r][p.c] == 'E' {
			return dist[p]
		}
		for _, d := range directions {
			n := point{p.r + d.r, p.c + d.c}
			if n.r < 0 || n.r >= len(grid) || n.c < 0 || n.c >= len(grid[n.r]) {
				continue
			}
			if _, seen := dist[n]; !seen && grid[n.r][n.c] != '#' {
				dist[n] = dist[p] + 1
				queue = append(queue, n)
			}
		}
	}
	return -1
}

func main() {
	var grid []string
	scanner := bufio.NewScanner(os.Stdin)
	for scanner.Scan() {
		if line := strings.TrimSpace(scanner.Text()); line != "" {
			grid = append(grid, line)
		}
	}
	fmt.Println(shortestPath(grid))
}
