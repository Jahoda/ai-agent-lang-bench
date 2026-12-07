<?php

declare(strict_types=1);

final class Summary
{
    public int $orders = 0;
    public float $total = 0.0;

    public function __construct(public readonly string $customer)
    {
    }
}

$orders = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$summaries = [];

foreach ($orders as $order) {
    $summary = $summaries[$order['customer']] ??= new Summary($order['customer']);
    $summary->orders++;
    foreach ($order['items'] as $item) {
        $summary->total += $item['qty'] * $item['price'];
    }
}

usort($summaries, fn (Summary $a, Summary $b): int => [$b->total, $a->customer] <=> [$a->total, $b->customer]);

foreach ($summaries as $s) {
    printf("%s %d %.2f\n", $s->customer, $s->orders, $s->total);
}
