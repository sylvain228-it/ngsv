<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../services/ProductImportService.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

$dir = __DIR__ . '/../uploads/imports';
if (!is_dir($dir)) mkdir($dir, 0755, true);
$path = $dir . '/sample_import.xlsx';

$sheet = new Spreadsheet();
$sh = $sheet->getActiveSheet();
$headers = ['SKU', 'Nom du produit', 'Famille (nom)', 'Catégorie (nom)', 'Fournisseur (nom)', 'Prix d\'achat', 'Prix de vente', 'Stock initial', 'Stock minimum', 'Unité (nom ou symbole)', 'Code-barres'];
$col = 1;
foreach ($headers as $h) {
    $cell = Coordinate::stringFromColumnIndex($col) . '1';
    $sh->setCellValue($cell, $h);
    $col++;
}

// valid row
$sh->setCellValue(Coordinate::stringFromColumnIndex(1) . '2', 'TEST-SKU-1');
$sh->setCellValue(Coordinate::stringFromColumnIndex(2) . '2', 'Produit Test 1');
$sh->setCellValue(Coordinate::stringFromColumnIndex(3) . '2', 'Default Family');
$sh->setCellValue(Coordinate::stringFromColumnIndex(4) . '2', 'Default Category');
$sh->setCellValue(Coordinate::stringFromColumnIndex(6) . '2', 100);
$sh->setCellValue(Coordinate::stringFromColumnIndex(7) . '2', 150);

// invalid row (missing family)
$sh->setCellValue(Coordinate::stringFromColumnIndex(1) . '3', 'TEST-SKU-2');
$sh->setCellValue(Coordinate::stringFromColumnIndex(2) . '3', 'Produit Test 2');
$sh->setCellValue(Coordinate::stringFromColumnIndex(3) . '3', '');
$sh->setCellValue(Coordinate::stringFromColumnIndex(6) . '3', 50);
$sh->setCellValue(Coordinate::stringFromColumnIndex(7) . '3', 80);

$writer = new Xlsx($sheet);
$writer->save($path);

echo "Sample file written to: $path\n";

$svc = new ProductImportService($pdo);
try {
    $res = $svc->parseFile($path);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
} catch (Exception $e) {
    echo 'Exception: ' . $e->getMessage() . "\n";
}
