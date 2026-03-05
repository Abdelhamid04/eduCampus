<?php
$mysqli = new mysqli('127.0.0.1', 'root', '', 'eduCompus', 3306);
if ($mysqli->connect_errno) {
    echo "CONNECT_ERR: " . $mysqli->connect_error . "\n";
    exit(1);
}
$sql = "ALTER TABLE `user` ENGINE=InnoDB";
if ($mysqli->query($sql) === true) {
    echo "OK: user engine -> InnoDB\n";
} else {
    echo "ERR: " . $mysqli->error . "\n";
}
$mysqli->close();
