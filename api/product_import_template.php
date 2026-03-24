<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Template Produits');

$headers = [
    'SKU',
    'Nom du produit',
    'Famille (nom)',
    'Catégorie (nom)',
    'Fournisseur (nom)',
    'Prix d\'achat',
    'Prix de vente',
    'Stock initial',
    'Stock minimum',
    'Unité (nom ou symbole)',
    'Code-barres'
];

$col = 1;
foreach ($headers as $h) {
    $cell = Coordinate::stringFromColumnIndex($col) . '1';
    $sheet->setCellValue($cell, $h);
    $col++;
}

// sample row
$sample = ['SKU-001', 'Exemple produit', 'Boissons', 'Sodas', 'Fournisseur A', '100', '150', '10', '2', 'pcs', '0123456789012'];
$col = 1;
foreach ($sample as $s) {
    $cell = Coordinate::stringFromColumnIndex($col) . '2';
    $sheet->setCellValue($cell, $s);
    $col++;
}

// stream
$filename = 'template_import_produits.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
