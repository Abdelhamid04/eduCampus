<?php
// Usage: composer require phpoffice/phpspreadsheet && php scripts/generate_exam_example_xlsx.php

require __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Header
$sheet->setCellValue('A1', 'Question');
$sheet->setCellValue('B1', 'OptA');
$sheet->setCellValue('C1', 'OptB');
$sheet->setCellValue('D1', 'OptC');
$sheet->setCellValue('E1', 'OptD');
$sheet->setCellValue('F1', 'Correct');

// Rows
$data = [
    ['Quelle est la capitale de la France?', 'Paris', 'Madrid', 'Rome', 'Berlin', 'A'],
    ['2+2 = ?', '3', '4', '5', '6', 'B'],
    ['Couleur du ciel par temps clair?', 'Bleu', 'Vert', 'Rouge', '', 'A'],
    ['Quelle langue est parlée au Brésil?', 'Portugais', 'Espagnol', 'Anglais', 'Français', 'A'],
];

$row = 2;
foreach ($data as $r) {
    $sheet->setCellValue('A' . $row, $r[0]);
    $sheet->setCellValue('B' . $row, $r[1]);
    $sheet->setCellValue('C' . $row, $r[2]);
    $sheet->setCellValue('D' . $row, $r[3]);
    $sheet->setCellValue('E' . $row, $r[4]);
    $sheet->setCellValue('F' . $row, $r[5]);
    $row++;
}

$writer = new Xlsx($spreadsheet);
$out = __DIR__ . '/../data/exam_import_example.xlsx';
$writer->save($out);

echo "Generated: $out\n";
