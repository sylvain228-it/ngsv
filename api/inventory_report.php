<?php
// Génère un rapport PDF pour une session d'inventaire clôturée
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../models/Inventory.php';
// Dompdf will be used for HTML -> PDF rendering
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;

$sessionId = intval($_GET['id'] ?? 0);
if ($sessionId <= 0) {
    http_response_code(400);
    echo 'Invalid session id';
    exit;
}

$inventory = new Inventory($pdo);
$session = $inventory->getSession($sessionId);
if (!$session) {
    http_response_code(404);
    echo 'Session not found';
    exit;
}

if ($session['status'] !== 'validated') {
    http_response_code(403);
    echo 'Session not closed';
    exit;
}

// Load session details (inventory_details JOIN products)
$details = $inventory->getSessionDetails($sessionId);

// Prepare PDF
// Build HTML from template
// Check Dompdf available
if (!class_exists('\Dompdf\\Dompdf')) {
    http_response_code(500);
    echo 'Dompdf not installed. Run: composer require dompdf/dompdf';
    exit;
}

$pdfNameSafe = preg_replace('/[^a-zA-Z0-9_\-]/', '-', $session['session_number']);
$filename = "rapport-inventaire-{$pdfNameSafe}.pdf";

// Render template to HTML
ob_start();
// expose $session and $details to template
include __DIR__ . '/../views/reports/inventory_report.php';
$html = ob_get_clean();

$dompdf = new Dompdf();
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Stream the PDF as download
$dompdf->stream($filename, ['Attachment' => 1]);

exit;
