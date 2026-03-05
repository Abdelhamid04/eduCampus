<?php
$mysqli = new mysqli('127.0.0.1', 'root', '', 'eduCompus', 3306);
if ($mysqli->connect_errno) {
    echo "CONNECT_ERR: " . $mysqli->connect_error . "\n";
    exit(1);
}
$res = $mysqli->query('SELECT * FROM doctrine_migration_versions');
if (!$res) {
    echo "ERR: " . $mysqli->error . "\n";
    exit(2);
}
while ($row = $res->fetch_assoc()) {
    echo $row['version'] . "\n";
}
$res->close();
$mysqli->close();
