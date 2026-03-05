<?php

require 'vendor/autoload.php';

$conn = new PDO('mysql:host=localhost;dbname=educompus', 'root', '');

echo "=== STRUCTURE TABLE COURS ===\n";
$stmt = $conn->query('SHOW CREATE TABLE cours');
$tableInfo = $stmt->fetch(PDO::FETCH_ASSOC);
echo $tableInfo['Create Table'] ?? $tableInfo[1];
echo "\n\n";

echo "=== VÉRIFICATION DES COLONNES ===\n";
$stmt = $conn->query('DESCRIBE cours');
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($columns as $col) {
    echo "✓ {$col['Field']} ({$col['Type']}) - NULL: {$col['Null']} - KEY: {$col['Key']}\n";
}

echo "\n=== VÉRIFICATION DES DONNÉES ===\n";
$stmt = $conn->query('SELECT COUNT(*) as nb FROM cours');
$count = $stmt->fetch(PDO::FETCH_ASSOC);
echo "Nombre de cours en base: {$count['nb']}\n";

echo "\n=== VÉRIFICATION DES CLÉS ÉTRANGÈRES ===\n";
$stmt = $conn->query('SELECT CONSTRAINT_NAME, TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME 
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
    WHERE TABLE_NAME = "cours" AND REFERENCED_TABLE_NAME IS NOT NULL');
$fks = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (count($fks) > 0) {
    foreach ($fks as $fk) {
        echo "✓ {$fk['CONSTRAINT_NAME']}: {$fk['TABLE_NAME']}.{$fk['COLUMN_NAME']} → {$fk['REFERENCED_TABLE_NAME']}.{$fk['REFERENCED_COLUMN_NAME']}\n";
    }
} else {
    echo "Aucune clé étrangère sortante (Cours est parent)\n";
}

echo "\n=== TABLES ENFANTS ===\n";
$stmt = $conn->query('SELECT CONSTRAINT_NAME, TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME 
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
    WHERE REFERENCED_TABLE_NAME = "cours"');
$childTables = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($childTables as $child) {
    echo "✓ {$child['TABLE_NAME']}.{$child['COLUMN_NAME']} → cours.id (FK: {$child['CONSTRAINT_NAME']})\n";
}

echo "\n✅ BASE DE DONNEES VERIFIEE!\n";
