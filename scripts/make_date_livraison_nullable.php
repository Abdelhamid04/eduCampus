<?php
$mysqli = new mysqli('127.0.0.1', 'root', '', 'eduCompus', 3306);
if ($mysqli->connect_errno) {
    echo "CONNECT_ERR: " . $mysqli->connect_error . "\n";
    exit(1);
}
$sql = "ALTER TABLE livraison MODIFY date_livraison DATETIME DEFAULT NULL";
if ($mysqli->query($sql) === true) {
    echo "OK: date_livraison now nullable\n";
} else {
    echo "ERR: " . $mysqli->error . "\n";
}
$mysqli->close();
