<?php
$conn = new PDO('mysql:host=localhost;dbname=educompus', 'root', '');
$result = $conn->query('SHOW COLUMNS FROM cours');
while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
    echo $row['Field'] . ' - ' . $row['Type'] . PHP_EOL;
}
