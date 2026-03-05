<?php
$envContent = file_get_contents(__DIR__ . '/../.env');
preg_match('/^DATABASE_URL\s*=\s*"?(.*)"?$/m', $envContent, $m);
$dbUrl = $m[1] ?? getenv('DATABASE_URL');
if (!$dbUrl) { echo "No DATABASE_URL\n"; exit(1); }
// parse mysql://user:pass@host:port/dbname?params
if (!preg_match('#mysql://(?P<user>[^:]+):(?P<pass>[^@]*)@(?P<host>[^:]+):(?P<port>\d+)/(?P<db>[^?]+)#', $dbUrl, $m)) {
    echo "Cannot parse DATABASE_URL\n"; exit(1);
}
$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $m['host'], $m['port'], $m['db']);
try {
    $pdo = new PDO($dsn, $m['user'], $m['pass']);
    $stmt = $pdo->query('SELECT COUNT(*) as c FROM placement_question');
    $c = $stmt->fetch(PDO::FETCH_ASSOC)['c'] ?? 0;
    echo "Total placement_question: $c\n";
    $stmt = $pdo->query('SELECT language, COUNT(*) as c FROM placement_question GROUP BY language');
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        echo $row['language'].": ".$row['c']."\n";
    }
} catch (Exception $e) {
    echo "DB error: " . $e->getMessage() . "\n";
    exit(1);
}
