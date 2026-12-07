<?php

declare(strict_types=1);

$header = fgetcsv(STDIN, escape: '');
$groups = [];
while (($row = fgetcsv(STDIN, escape: '')) !== false) {
    $record = array_combine($header, $row);
    $groups[$record['department']][] = $record;
}
ksort($groups);

foreach ($groups as $dept => $rows) {
    $avg = array_sum(array_column($rows, 'salary')) / count($rows);
    $oldest = max(array_column($rows, 'age'));
    printf("%s %d %.2f %d\n", $dept, count($rows), $avg, $oldest);
}
