<?php
if ($argc < 2) { echo "Usage: php delete_question.php <id>\n"; exit(1); }
$id = (int)$argv[1];
$envContent = file_get_contents(__DIR__ . '/../.env');
preg_match('/^DATABASE_URL\s*=\s*"?(.*)"?$/m', $envContent, $m);
$dbUrl = $m[1];
preg_match('#mysql://(?P<user>[^:]+):(?P<pass>[^@]*)@(?P<host>[^:]+):(?P<port>\d+)/(?P<db>[^?]+)#', $dbUrl, $mm);
$pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $mm['host'], $mm['port'], $mm['db']), $mm['user'], $mm['pass']);
$stmt = $pdo->prepare('DELETE FROM placement_question WHERE id = :id');
$stmt->execute(['id' => $id]);
echo "Deleted $id\n";
