package main

import (
	"bufio"
	"cmp"
	"fmt"
	"log"
	"math"
	"os"
	"slices"
	"strconv"
	"strings"
)

type Shape interface {
	Name() string
	Area() float64
}

type Circle struct{ Radius float64 }

func (Circle) Name() string { return "circle" }

func (c Circle) Area() float64 { return math.Pi * c.Radius * c.Radius }

type Rectangle struct{ Width, Height float64 }

func (Rectangle) Name() string { return "rect" }

func (r Rectangle) Area() float64 { return r.Width * r.Height }

type Triangle struct{ A, B, C float64 }

func (Triangle) Name() string { return "triangle" }

func (t Triangle) Area() float64 {
	s := (t.A + t.B + t.C) / 2
	return math.Sqrt(s * (s - t.A) * (s - t.B) * (s - t.C))
}

func parse(line string) (Shape, error) {
	fields := strings.Fields(line)
	nums := make([]float64, len(fields)-1)
	for i, f := range fields[1:] {
		n, err := strconv.ParseFloat(f, 64)
		if err != nil {
			return nil, err
		}
		nums[i] = n
	}
	switch fields[0] {
	case "circle":
		return Circle{nums[0]}, nil
	case "rect":
		return Rectangle{nums[0], nums[1]}, nil
	case "triangle":
		return Triangle{nums[0], nums[1], nums[2]}, nil
	}
	return nil, fmt.Errorf("unknown shape: %s", fields[0])
}

func main() {
	var shapes []Shape
	scanner := bufio.NewScanner(os.Stdin)
	for scanner.Scan() {
		if strings.TrimSpace(scanner.Text()) == "" {
			continue
		}
		s, err := parse(scanner.Text())
		if err != nil {
			log.Fatal(err)
		}
		shapes = append(shapes, s)
	}
	slices.SortFunc(shapes, func(a, b Shape) int { return cmp.Compare(b.Area(), a.Area()) })
	total := 0.0
	for _, s := range shapes {
		fmt.Printf("%s %.2f\n", s.Name(), s.Area())
		total += s.Area()
	}
	fmt.Printf("total %.2f\n", total)
}
