<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../services/ProductImportService.php';
require_once __DIR__ . '/../helpers/functions.php';

requireLogin();
require_once __DIR__ . '/../helpers/page_access_middleware.php';
enforce_permission('product.create');

$importId = sanitize($_GET['import_id'] ?? '');
if (!$importId) {
    http_response_code(400);
    echo 'import_id manquant';
    exit;
}

$svc = new ProductImportService($pdo);
$data = $svc->loadTempData($importId);
if (!$data) {
    http_response_code(404);
    echo 'Import non trouvé';
    exit;
}

$errors = $data['errors'] ?? [];

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="import_errors_' . $importId . '.csv"');

$out = fopen('php://output', 'w');
fputcsv($out, ['row', 'messages', 'sku', 'name', 'family', 'category', 'supplier']);
foreach ($errors as $e) {
    fputcsv($out, [
        $e['row'],
        implode(' | ', $e['errors']),
        $e['data']['sku'] ?? '',
        $e['data']['name'] ?? '',
        $e['data']['family_name'] ?? '',
        $e['data']['category_name'] ?? '',
        $e['data']['supplier_name'] ?? ''
    ]);
}
fclose($out);
exit;
