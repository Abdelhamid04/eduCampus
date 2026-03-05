<?php
$path = __DIR__ . '/../data/placement/questions_additional.csv';
$rows = array_map('str_getcsv', file($path));
$header = array_shift($rows);
foreach ($rows as $i => $r) {
    if (count($r) !== count($header)) {
        echo "Row " . ($i + 2) . " has " . count($r) . " cols (expected " . count($header) . ")\n";
        var_export($r);
        echo "\n";
    }
}
echo "Done\n";
