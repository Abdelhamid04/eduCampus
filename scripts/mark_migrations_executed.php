<?php
$mysqli = new mysqli('127.0.0.1', 'root', '', 'eduCompus', 3306);
if ($mysqli->connect_errno) {
    echo "CONNECT_ERR: " . $mysqli->connect_error . "\n";
    exit(1);
}
$versions = [
    'DoctrineMigrations\\Version20260221192355',
    'DoctrineMigrations\\Version20260221194430',
];
foreach ($versions as $v) {
    $stmt = $mysqli->prepare('INSERT INTO doctrine_migration_versions (`version`, `executed_at`) VALUES (?, NOW())');
    $stmt->bind_param('s', $v);
    if ($stmt->execute()) {
        echo "Inserted: $v\n";
    } else {
        echo "Err inserting $v: " . $mysqli->error . "\n";
    }
    $stmt->close();
}
$mysqli->close();
