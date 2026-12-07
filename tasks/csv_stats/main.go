package main

import (
	"encoding/csv"
	"fmt"
	"log"
	"maps"
	"os"
	"slices"
	"strconv"
)

type employee struct {
	salary float64
	age    int
}

func main() {
	records, err := csv.NewReader(os.Stdin).ReadAll()
	if err != nil {
		log.Fatal(err)
	}
	col := map[string]int{}
	for i, name := range records[0] {
		col[name] = i
	}
	groups := map[string][]employee{}
	for _, rec := range records[1:] {
		salary, err := strconv.ParseFloat(rec[col["salary"]], 64)
		if err != nil {
			log.Fatal(err)
		}
		age, err := strconv.Atoi(rec[col["age"]])
		if err != nil {
			log.Fatal(err)
		}
		dept := rec[col["department"]]
		groups[dept] = append(groups[dept], employee{salary, age})
	}
	for _, dept := range slices.Sorted(maps.Keys(groups)) {
		rows := groups[dept]
		total, oldest := 0.0, 0
		for _, e := range rows {
			total += e.salary
			oldest = max(oldest, e.age)
		}
		fmt.Printf("%s %d %.2f %d\n", dept, len(rows), total/float64(len(rows)), oldest)
	}
}
