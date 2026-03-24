<?php
// Génère un rapport PDF des mouvements en utilisant Dompdf
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../models/StockMouvment.php';
require_once __DIR__ . '/../models/Product.php';

// Check Dompdf
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;

$filters = [
    'search' => sanitize($_GET['search'] ?? ''),
    'product_id' => intval($_GET['product_id'] ?? 0) ?: null,
    'type' => sanitize($_GET['type'] ?? ''),
    'date_from' => sanitize($_GET['date_from'] ?? ''),
    'date_to' => sanitize($_GET['date_to'] ?? ''),
];

$mouvmentModel = new StockMouvment($pdo);
$productModel = new Product($pdo);

$mouvments = $mouvmentModel->getFiltered($filters, null, 0);

$product = null;
if (!empty($filters['product_id'])) {
    $product = $productModel->getById($filters['product_id']);
}

if (!class_exists('Dompdf\\Dompdf')) {
    http_response_code(500);
    echo 'Dompdf not installed. Run: composer require dompdf/dompdf';
    exit;
}

$fileBase = 'rapport-mouvements-';
if ($product) {
    $fileBase .= preg_replace('/[^a-zA-Z0-9_\-]/', '-', $product['name']);
} else {
    $fileBase .= date('Ymd');
}
$filename = $fileBase . '.pdf';

// Render HTML template
ob_start();
// expose $mouvments, $filters, $product
include __DIR__ . '/../views/reports/mouvments_report.php';
$html = ob_get_clean();

$dompdf = new Dompdf();
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$dompdf->stream($filename, ['Attachment' => 1]);
exit;
