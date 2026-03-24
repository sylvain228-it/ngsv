<?php
// Endpoint AJAX pour retourner les données de performance (ventes / achats)
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../models/Dashboard.php';

// Vérifier authentification si nécessaire
// requireLogin(); // décommenter si l'API doit être protégée

$start = isset($_GET['start']) ? $_GET['start'] : null;
$end = isset($_GET['end']) ? $_GET['end'] : null;

// Si pas de dates, par défaut 30 jours
if (!$start || !$end) {
    $end = date('Y-m-d');
    $start = date('Y-m-d', strtotime('-29 days'));
}

// Valider format YYYY-MM-DD basique
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date format']);
    exit;
}

$dashboard = new Dashboard($pdo);
try {
    $series = $dashboard->getPerformanceSeries($start, $end);
    // Préparer un format simple pour le front
    $labels = array_map(function ($r) {
        return $r['date'];
    }, $series);
    $sales = array_map(function ($r) {
        return (int)$r['sales'];
    }, $series);
    $purchases = array_map(function ($r) {
        return (int)$r['purchases'];
    }, $series);

    echo json_encode([
        'start' => $start,
        'end' => $end,
        'labels' => $labels,
        'sales' => $sales,
        'purchases' => $purchases,
        'series' => $series
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error', 'detail' => $e->getMessage()]);
}

exit;
