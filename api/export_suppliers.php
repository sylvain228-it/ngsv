<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

$sql = "SELECT * FROM suppliers ORDER BY name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Fournisseurs');

$headers = ['ID', 'Nom', 'Contact', 'Adresse', 'Ville', 'Code postal', 'Téléphone', 'Email', 'Site web', 'Actif', 'Créé le'];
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
        $r['name'],
        $r['contact_person'],
        $r['address'],
        $r['city'],
        $r['postal_code'],
        $r['phone'],
        $r['email'],
        $r['website'],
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

foreach (range('A', $sheet->getHighestColumn()) as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

$filename = 'export-fournisseurs.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
