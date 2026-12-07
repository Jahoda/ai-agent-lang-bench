<?php

declare(strict_types=1);

$text = strtolower(stream_get_contents(STDIN));
preg_match_all('/[a-z]+/', $text, $matches);
$counts = array_count_values($matches[0]);
uksort($counts, fn (string $a, string $b): int => [$counts[$b], $a] <=> [$counts[$a], $b]);

foreach (array_slice($counts, 0, 10, true) as $word => $count) {
    echo "$word $count\n";
}
