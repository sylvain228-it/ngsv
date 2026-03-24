<?php
// Configuration générale de l'application

// Fuseau horaire : Togo-Lomé 
date_default_timezone_set('Africa/Lome');

// Constantes globales
define('APP_NAME', 'Gestion de Stock');
define('APP_VERSION', '1.0.0');
define('CURRENCY', 'FCFA');
define('CURRENCY_CODE', 'XOF');

// Chemins
define('ROOT_PATH', dirname(dirname(__FILE__)));
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('UPLOADS_PATH', ROOT_PATH . '/uploads');
define('VIEWS_PATH', ROOT_PATH . '/views');

// URLs
$baseRoute = '/gest_stocks'; // Assurez-vous que cela correspond à votre configuration de serveur
define('BASE_ROUTE', $baseRoute);
define('BASE_URL', 'http://localhost/gest_stocks');
define('PUBLIC_URL', BASE_URL . '/public');

// Sécurité
define('SESSION_TIMEOUT', 3600); // 1 heure
define('MAX_FILE_SIZE', 5242880); // 5MB

// Pagination
define('ITEMS_PER_PAGE', 20);

// Rôles d'utilisateur
define('ROLE_ADMIN', 'admin');
define('ROLE_MANAGER', 'manager');
define('ROLE_USER', 'user');

// Démarrer la session
session_start();

// Logout handler: allow pages to trigger logout via ?action=logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    // Clear session and redirect to login
    session_unset();
    session_destroy();
    header("Location: " . BASE_URL . "/login?logged_out");
    exit;
}

// Vérifier le timeout de session
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
    session_destroy();
    // save request URI to redirect back after login
    setcookie('redirect_after_login', $_SERVER['REQUEST_URI'], time() + 300); // 5 minute cookie
    header("Location: " . BASE_URL . "/login?expired");
    exit;
}
$_SESSION['last_activity'] = time();

// Inclure la configuration de base de données
require_once ROOT_PATH . '/config/database.php';
