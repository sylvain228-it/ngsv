<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

$start = isset($_GET['start']) ? $_GET['start'] : null;
$end = isset($_GET['end']) ? $_GET['end'] : null;

// Defaults
if (!$start && !$end) {
    $end = date('Y-m-d');
    $start = date('Y-m-d', strtotime('-29 days'));
} elseif ($start && !$end) {
    // only start -> up to today
    $end = date('Y-m-d');
} elseif (!$start && $end) {
    // only end -> same day
    $start = $end;
}

// Basic format validation
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date format']);
    exit;
}

try {
    // We consider 'completed' invoices as validated sales
    $sql = "SELECT p.id, p.name AS product_name, SUM(ii.quantity) AS total_qty, SUM(ii.subtotal) AS total_amount
            FROM invoice_items ii
            JOIN invoices i ON ii.invoice_id = i.id
            JOIN products p ON ii.product_id = p.id
            WHERE i.status = 'completed' AND i.invoice_date BETWEEN :start AND :end
            GROUP BY p.id
            ORDER BY total_qty DESC
            LIMIT 10";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['start' => $start, 'end' => $end]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'start' => $start,
        'end' => $end,
        'items' => $rows
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error', 'detail' => $e->getMessage()]);
}

exit;
