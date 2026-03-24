<?php
// Configuration de la base de données

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'gest_stocks');
define('DB_PORT', 3306);
define('DB_CHARSET', 'utf8mb4');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    die("Erreur de connexion à la base de données: " . $e->getMessage());
}

// track database changes for audit logging
// This is a simple implementation. For a more robust solution, consider using database triggers or an ORM with built-in auditing features.
// $pdo->

// Include audit middleware (non-invasive: registers handlers and request logging)
// This file is safe to include and only registers observers; it does not change business logic.
if (file_exists(__DIR__ . '/../helpers/audit_middleware.php')) {
    require_once __DIR__ . '/../helpers/audit_middleware.php';
}