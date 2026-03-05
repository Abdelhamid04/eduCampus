<?php
$envContent = file_get_contents(__DIR__ . '/../.env');
preg_match('/^DATABASE_URL\s*=\s*"?(.*)"?$/m', $envContent, $m);
$dbUrl = $m[1];
preg_match('#mysql://(?P<user>[^:]+):(?P<pass>[^@]*)@(?P<host>[^:]+):(?P<port>\d+)/(?P<db>[^?]+)#', $dbUrl, $mm);
$pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $mm['host'], $mm['port'], $mm['db']), $mm['user'], $mm['pass']);
$stmt = $pdo->query("SELECT id, level, question FROM placement_question WHERE language='french' ORDER BY id");
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    echo $row['id'] . ' - [' . $row['level'] . '] ' . trim($row['question']) . "\n";
}
