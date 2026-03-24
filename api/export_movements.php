<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../models/StockMouvment.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

$mouvmentModel = new StockMouvment($pdo);
$productModel = new Product($pdo);

$filters = [
    'search' => sanitize($_GET['search'] ?? ''),
    'product_id' => intval($_GET['product_id'] ?? 0) ?: null,
    'type' => sanitize($_GET['type'] ?? ''),
    'date_from' => sanitize($_GET['date_from'] ?? ''),
    'date_to' => sanitize($_GET['date_to'] ?? ''),
];

$mouvments = $mouvmentModel->getFiltered($filters, null, 0);

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Mouvements');

$headers = ['Date', 'Produit (ID - Nom)', 'SKU', 'Type', 'Quantité', 'Stock après', 'Utilisateur (ID - Nom)', 'Raison/Notes', 'Référence'];

$col = 1;
foreach ($headers as $h) {
    $cell = Coordinate::stringFromColumnIndex($col) . '1';
    $sheet->setCellValue($cell, $h);
    $col++;
}

$rowNum = 2;
foreach ($mouvments as $m) {
    $col = 1;
    $cells = [
        $m['created_at'],
        ($m['product_id'] ? $m['product_id'] . ' - ' . ($m['product_name'] ?? '') : ''),
        $m['sku'] ?? '',
        $m['type'],
        $m['quantity'],
        $m['new_stock'] ?? '',
        ($m['user_id'] ?? '') ? ($m['user_id'] . ' - ' . trim(($m['firstname'] ?? '') . ' ' . ($m['lastname'] ?? ''))) : '',
        $m['reason'] ?? $m['notes'] ?? '',
        $m['reference'] ?? ''
    ];

    foreach ($cells as $val) {
        $cell = Coordinate::stringFromColumnIndex($col) . $rowNum;
        $sheet->setCellValue($cell, $val);
        $col++;
    }

    $rowNum++;
}

foreach (range('A', $sheet->getHighestColumn()) as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

$fileBase = 'rapport-mouvements-';
if (!empty($filters['product_id'])) {
    $prod = $productModel->getById($filters['product_id']);
    $fileBase .= preg_replace('/[^a-zA-Z0-9_\-]/', '-', $prod['name'] ?? $filters['product_id']);
} else {
    $fileBase .= date('Ymd');
}
$filename = $fileBase . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
