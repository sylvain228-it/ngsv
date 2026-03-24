<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

// Query products with related labels
$sql = "SELECT p.*, pf.id AS family_id, pf.name AS family_name, c.id AS category_id, c.name AS category_name, s.id AS supplier_id, s.name AS supplier_name, u.id AS unit_id, u.name AS unit_name
        FROM products p
        LEFT JOIN product_families pf ON p.family_id = pf.id
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id
        LEFT JOIN units u ON p.unit_id = u.id
        ORDER BY p.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Produits');

$headers = [
    'ID',
    'SKU',
    'Nom',
    'Description',
    'Famille (ID - Nom)',
    'Catégorie (ID - Nom)',
    'Fournisseur (ID - Nom)',
    'Unité (ID - Nom)',
    'Prix achat',
    'Prix vente',
    'Quantité en stock',
    'Stock min',
    'Barcode',
    'Actif',
    'Créé le'
];

$col = 1;
foreach ($headers as $h) {
    $cell = Coordinate::stringFromColumnIndex($col) . '1';
    $sheet->setCellValue($cell, $h);
    $col++;
}

$rowNum = 2;
foreach ($rows as $r) {
    $col = 1;
    $cells = [
        $r['id'],
        $r['sku'],
        $r['name'],
        $r['description'],
        ($r['family_id'] ? $r['family_id'] . ' - ' . $r['family_name'] : ''),
        ($r['category_id'] ? $r['category_id'] . ' - ' . $r['category_name'] : ''),
        ($r['supplier_id'] ? $r['supplier_id'] . ' - ' . $r['supplier_name'] : ''),
        ($r['unit_id'] ? $r['unit_id'] . ' - ' . $r['unit_name'] : ''),
        $r['purchase_price'],
        $r['selling_price'],
        $r['quantity_stock'],
        $r['minimum_stock'],
        $r['barcode'],
        ($r['active'] ? 'Oui' : 'Non'),
        $r['created_at']
    ];

    foreach ($cells as $val) {
        $cell = Coordinate::stringFromColumnIndex($col) . $rowNum;
        $sheet->setCellValue($cell, $val);
        $col++;
    }
    $rowNum++;
}

// Auto-size
foreach (range('A', $sheet->getHighestColumn()) as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

$filename = 'export-produits.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
