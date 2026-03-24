<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../services/ProductImportService.php';

requireLogin();
require_once __DIR__ . '/../helpers/page_access_middleware.php';
enforce_permission('product.create');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Méthode non autorisée']);
    exit;
}

if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Fichier manquant ou erreur d\'upload']);
    exit;
}

// validate uploaded file
$tmp = $_FILES['file']['tmp_name'];
$origName = basename($_FILES['file']['name']);
if (!is_uploaded_file($tmp) || !file_exists($tmp)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Fichier uploadé introuvable sur le serveur']);
    exit;
}

$svc = new ProductImportService($pdo);
try {
    $parsed = $svc->parseFile($tmp);
} catch (\Throwable $ex) {
    http_response_code(500);
    header('Content-Type: application/json');
    // return the real exception message to help debugging (trim to safe length)
    $msg = $ex->getMessage();
    echo json_encode(['error' => 'Erreur lors de l\'analyse du fichier: ' . $msg]);
    exit;
}

$data = [
    'uploaded_at' => date('c'),
    'filename' => $origName,
    'summary' => [
        'total' => $parsed['total'],
        'valid_count' => count($parsed['valid']),
        'error_count' => count($parsed['errors'])
    ],
    'valid' => $parsed['valid'],
    'errors' => $parsed['errors']
];

$token = $svc->saveTempData($data);

// return a preview (first 10 rows and first 10 errors)
$previewValid = array_slice($parsed['valid'], 0, 10);
$previewErrors = array_slice($parsed['errors'], 0, 10);

header('Content-Type: application/json');
echo json_encode([
    'import_id' => $token,
    'filename' => $origName,
    'summary' => $data['summary'],
    'preview' => [
        'valid' => $previewValid,
        'errors' => $previewErrors
    ]
], JSON_UNESCAPED_UNICODE);
exit;
