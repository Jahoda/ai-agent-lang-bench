<?php

declare(strict_types=1);

const DIRECTIONS = [[1, 0], [-1, 0], [0, 1], [0, -1]];

/** @param list<string> $grid */
function shortestPath(array $grid): int
{
    $r0 = array_key_first(array_filter($grid, fn (string $row): bool => str_contains($row, 'S')));
    $c0 = strpos($grid[$r0], 'S');
    $dist = ["$r0,$c0" => 0];
    $queue = new SplQueue();
    $queue->enqueue([$r0, $c0]);
    while (!$queue->isEmpty()) {
        [$r, $c] = $queue->dequeue();
        $d = $dist["$r,$c"];
        if ($grid[$r][$c] === 'E') {
            return $d;
        }
        foreach (DIRECTIONS as [$dr, $dc]) {
            [$nr, $nc] = [$r + $dr, $c + $dc];
            if ($nr < 0 || $nc < 0 || $nr >= count($grid) || $nc >= strlen($grid[$nr])) {
                continue;
            }
            if ($grid[$nr][$nc] !== '#' && !isset($dist["$nr,$nc"])) {
                $dist["$nr,$nc"] = $d + 1;
                $queue->enqueue([$nr, $nc]);
            }
        }
    }
    return -1;
}

$grid = array_map('trim', file('php://stdin', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
echo shortestPath($grid), "\n";
