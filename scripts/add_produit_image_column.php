<?php

$dotenvPath = __DIR__ . '/../../.env';
if (file_exists($dotenvPath)) {
    $lines = file($dotenvPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with($line, 'DATABASE_URL=')) {
            $env = substr($line, strlen('DATABASE_URL='));
            $env = trim($env, " \t\n\r\0\x0B\"");
            $dsn = $env;
            break;
        }
    }
}

if (empty($dsn)) {
    // fallback: use common default from project .env
    $dsn = 'mysql://root:@127.0.0.1:3306/eduCompus?serverVersion=8.0.32&charset=utf8mb4';
}

// parse mysql://user:pass@host:port/dbname?...
if (!preg_match('#mysql://(?P<user>[^:]+):(?P<pass>[^@]*)@(?P<host>[^:/]+)(:(?P<port>\d+))?/(?P<db>[^?]+)#', $dsn, $m)) {
    echo "DATABASE_URL not in expected format: $dsn\n";
    exit(1);
}

$user = $m['user'];
$pass = $m['pass'];
$host = $m['host'];
$port = $m['port'] ?: 3306;
$db = $m['db'];

try {
    $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $db), $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :table AND COLUMN_NAME = :column');
    $stmt->execute(['db' => $db, 'table' => 'produit', 'column' => 'image']);
    $exists = (int) $stmt->fetchColumn();
    if ($exists) {
        echo "Column 'image' already exists on produit table.\n";
        exit(0);
    }
    $sql = "ALTER TABLE produit ADD image VARCHAR(255) DEFAULT NULL";
    $pdo->exec($sql);
    echo "Column 'image' added on produit table.\n";
    exit(0);
} catch (PDOException $e) {
    echo "DB error: " . $e->getMessage() . "\n";
    exit(2);
}
