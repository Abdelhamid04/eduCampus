<?php
$mysqli = new mysqli('127.0.0.1', 'root', '', 'eduCompus', 3306);
if ($mysqli->connect_errno) {
    echo "CONNECT_ERR: " . $mysqli->connect_error . "\n";
    exit(1);
}
$sql = "ALTER TABLE livraison
    ADD tracking_number VARCHAR(120) DEFAULT NULL,
    ADD created_at DATETIME NOT NULL,
    ADD updated_at DATETIME NOT NULL,
    ADD expediee_at DATETIME DEFAULT NULL,
    ADD livree_at DATETIME DEFAULT NULL,
    ADD annulee_at DATETIME DEFAULT NULL";
if ($mysqli->query($sql) === true) {
    echo "OK: columns added\n";
} else {
    echo "ERR: " . $mysqli->error . "\n";
}
$mysqli->close();
