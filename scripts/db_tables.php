<?php
$mysqli = new mysqli('127.0.0.1', 'root', '', 'eduCompus', 3306);
if ($mysqli->connect_errno) {
    echo "CONNECT_ERR: " . $mysqli->connect_error . "\n";
    exit(1);
}
$res = $mysqli->query("SHOW TABLES");
if (!$res) {
    echo "ERR: " . $mysqli->error . "\n";
    exit(2);
}
$tables = [];
while ($row = $res->fetch_row()) {
    $tables[] = $row[0];
    echo $row[0] . "\n";
}

if (in_array('livraison', $tables, true)) {
    echo "\nColumns in livraison:\n";
    $res2 = $mysqli->query("SHOW COLUMNS FROM livraison");
    while ($c = $res2->fetch_assoc()) {
        echo $c['Field'] . "\t" . $c['Type'] . "\n";
    }
    $res2->close();
}

if (in_array('user', $tables, true)) {
    echo "\nCREATE TABLE user:\n";
    $res3 = $mysqli->query("SHOW CREATE TABLE `user`");
    $c3 = $res3->fetch_row();
    echo $c3[1] . "\n";
    $res3->close();
}
$res->close();
$mysqli->close();
