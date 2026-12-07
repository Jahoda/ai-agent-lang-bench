package main

import (
	"cmp"
	"fmt"
	"io"
	"log"
	"maps"
	"os"
	"regexp"
	"slices"
	"strings"
)

func main() {
	data, err := io.ReadAll(os.Stdin)
	if err != nil {
		log.Fatal(err)
	}
	words := regexp.MustCompile(`[a-z]+`).FindAllString(strings.ToLower(string(data)), -1)
	counts := map[string]int{}
	for _, w := range words {
		counts[w]++
	}
	top := slices.SortedFunc(maps.Keys(counts), func(a, b string) int {
		return cmp.Or(cmp.Compare(counts[b], counts[a]), cmp.Compare(a, b))
	})
	for _, w := range top[:min(10, len(top))] {
		fmt.Printf("%s %d\n", w, counts[w])
	}
}
