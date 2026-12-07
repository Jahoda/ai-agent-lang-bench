package main

import (
	"cmp"
	"encoding/json"
	"fmt"
	"log"
	"maps"
	"os"
	"slices"
)

type Item struct {
	SKU   string  `json:"sku"`
	Qty   int     `json:"qty"`
	Price float64 `json:"price"`
}

type Order struct {
	ID       int    `json:"id"`
	Customer string `json:"customer"`
	Items    []Item `json:"items"`
}

type Summary struct {
	Customer string
	Orders   int
	Total    float64
}

func main() {
	var orders []Order
	if err := json.NewDecoder(os.Stdin).Decode(&orders); err != nil {
		log.Fatal(err)
	}
	summaries := map[string]*Summary{}
	for _, o := range orders {
		s, ok := summaries[o.Customer]
		if !ok {
			s = &Summary{Customer: o.Customer}
			summaries[o.Customer] = s
		}
		s.Orders++
		for _, it := range o.Items {
			s.Total += float64(it.Qty) * it.Price
		}
	}
	ranked := slices.SortedFunc(maps.Values(summaries), func(a, b *Summary) int {
		return cmp.Or(cmp.Compare(b.Total, a.Total), cmp.Compare(a.Customer, b.Customer))
	})
	for _, s := range ranked {
		fmt.Printf("%s %d %.2f\n", s.Customer, s.Orders, s.Total)
	}
}
