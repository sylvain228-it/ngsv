<?php
// constants
define('PERMISSION_CACHE_TIMEOUT', 120); // 2 minutes
// Fonctions utilitaires

/**
 * Génère un token CSRF
 */
function getCsrfToken()
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Vérifie un token CSRF
 */
function verifyCsrfToken($token)
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Vérifie l'authentification
 */
function isAuthenticated()
{
    return isset($_SESSION['user_id']);
}

/**
 * Redirige vers la page de login si non authentifié
 */
function requireLogin()
{
    if (!isAuthenticated()) {
        setcookie('redirect_after_login', $_SERVER['REQUEST_URI'], time() + 300);
        header("Location: " . BASE_URL . "/login");
        exit;
    }
}

/**
 * Vérifie le rôle utilisateur
 */
function hasRole($role)
{
    // Backwards compatibility: check legacy session role
    if (isset($_SESSION['role']) && $_SESSION['role'] === $role) return true;

    // Check DB-assigned roles
    $roles = getUserRoles($_SESSION['user_id'] ?? null);
    if (in_array($role, $roles)) return true;
    // allow partial matches (e.g. 'admin' matches 'administrator')
    foreach ($roles as $r) {
        if (stripos($r, $role) !== false) return true;
    }
    return false;
}

/**
 * Vérifie les autorisations
 */
function requireRole($roles)
{
    if (!isAuthenticated()) {
        header("Location: " . BASE_URL . "/login");
        exit;
    }

    $roles = is_array($roles) ? $roles : [$roles];

    // Backwards compatibility: check legacy single-role in session
    if (isset($_SESSION['role']) && in_array($_SESSION['role'], $roles)) {
        return;
    }

    // New RBAC: check roles assigned in DB
    $userRoles = getUserRoles($_SESSION['user_id'] ?? null);
    foreach ($roles as $r) {
        if (in_array($r, $userRoles)) {
            return;
        }
    }

    header("Location: " . BASE_URL . "/index?error=unauthorized");
    exit;
}

/**
 * Récupère les rôles d'un utilisateur depuis la table `user_has_roles`
 */
function getUserRoles($userId = null)
{
    global $pdo;
    $userId = $userId ?? ($_SESSION['user_id'] ?? null);
    if (!$userId) return [];

    $stmt = $pdo->prepare("SELECT r.name FROM user_has_roles ur JOIN roles r ON ur.role_id = r.id WHERE ur.user_id = :uid");
    $stmt->execute([':uid' => $userId]);
    return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');
}


/**
 * Récupère et met en cache les permissions de l'utilisateur courant
 */
function getUserPermissions($userId = null)
{
    global $pdo;
    $userId = $userId ?? ($_SESSION['user_id'] ?? null);
    if (!$userId) return [];

    // rafraichir le cache roles et permissions chaque 5 minutes pour les utilisateurs actifs
    if (isset($_SESSION['permissions_cache_time']) && (time() - $_SESSION['permissions_cache_time']) > PERMISSION_CACHE_TIMEOUT) {
        unset($_SESSION['permissions_cache']);
        unset($_SESSION['permissions_cache_user']);
        unset($_SESSION['permissions_cache_time']);
    }
    // Cache en session pour éviter requêtes répétées
    if (isset($_SESSION['permissions_cache']) && isset($_SESSION['permissions_cache_user']) && $_SESSION['permissions_cache_user'] == $userId) {
        return $_SESSION['permissions_cache'];
    }

    $sql = "SELECT DISTINCT p.name FROM user_has_roles ur
            JOIN role_has_permissions rp ON ur.role_id = rp.role_id
            JOIN permissions p ON rp.permission_id = p.id
            WHERE ur.user_id = :uid";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':uid' => $userId]);
    $perms = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');

    $_SESSION['permissions_cache'] = $perms;
    $_SESSION['permissions_cache_user'] = $userId;
    $_SESSION['permissions_cache_time'] = time();

    return $perms;
}

/**
 * Vérifie si l'utilisateur courant possède une permission
 */
function can($permission)
{
    if (!isAuthenticated()) return false;
    $perms = getUserPermissions();
    return in_array($permission, $perms);
}

/**
 * Exige une permission, sinon redirige/denie l'accès
 */
function requirePermission($permission)
{
    if (!isAuthenticated()) {
        header("Location: " . BASE_URL . "/login");
        exit;
    }
    if (!can($permission)) {
        header("Location: " . BASE_URL . "/index?error=unauthorized");
        exit;
    }
}

/**
 * Formate un prix en FCFA
 */
function formatPrice($price)
{
    return number_format($price, 0, ',', ' ') . ' ' . CURRENCY;
}

/**
 * Échappe une chaîne HTML
 */
function escape($string)
{
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

/**
 * Nettoie une entrée
 */
function sanitize($input)
{
    return trim(stripslashes($input));
}

/**
 * Valide une adresse email
 */
function isValidEmail($email)
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Génère un hachage MD5 pour les codes-barres
 */
function generateBarcode()
{
    return 'BC-' . strtoupper(uniqid(rand(), true));
}

/**
 * Formate une date
 */
function formatDate($date, $format = 'd/m/Y H:i')
{
    return date($format, strtotime($date));
}

/**
 * Obtient l'utilisateur en session
 */
function getCurrentUser()
{
    return $_SESSION['user_id'] ?? null;
}

/**
 * Obtient le nom de l'utilisateur
 */
function getCurrentUserName()
{
    return $_SESSION['user_name'] ?? 'Utilisateur';
}

/**
 * Affiche un message d'alerte
 */
function showAlert($message, $type = 'info')
{
    $classes = [
        'success' => 'bg-green-100 border border-green-400 text-green-700',
        'error' => 'bg-red-100 border border-red-400 text-red-700',
        'warning' => 'bg-yellow-100 border border-yellow-400 text-yellow-700',
        'info' => 'bg-blue-100 border border-blue-400 text-blue-700'
    ];

    $class = $classes[$type] ?? $classes['info'];
    echo "<div id='alert-message' class='$class p-4 rounded mb-4'>" . escape($message) . "</div>";
}

/**
 * Redirige avec un message
 */
function redirectWithMessage($location, $message, $type = 'info')
{
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $type;
    header("Location: $location");
    exit;
}

/**
 * Affiche et nettoie les messages en session
 */
function displayMessage()
{
    if (isset($_SESSION['message'])) {
        $message = $_SESSION['message'];
        $type = $_SESSION['message_type'] ?? 'info';
        showAlert($message, $type);
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);
    }
}

/**
 * Valide un fichier
 */
function isValidFile($file, $allowedTypes = [], $maxSize = MAX_FILE_SIZE)
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return false;
    }

    if ($file['size'] > $maxSize) {
        return false;
    }

    if (!empty($allowedTypes)) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mimeType, $allowedTypes)) {
            return false;
        }
    }

    return true;
}

/**
 * Calcule la différence d'inventaire
 */
function calculateInventoryDifference($theoretical, $actual)
{
    return $actual - $theoretical;
}

function displayMsg($msg, $type = 'info')
{
    $classes = [
        'success' => 'bg-green-100 border border-green-400 text-green-700',
        'error' => 'bg-red-100 border border-red-400 text-red-700',
        'warning' => 'bg-yellow-100 border border-yellow-400 text-yellow-700',
        'info' => 'bg-blue-100 border border-blue-400 text-blue-700'
    ];

    $class = $classes[$type] ?? $classes['info'];
    echo "<div id='display-message' class='$class p-4 rounded mb-4'>" . escape($msg) . "</div>";
    if (isset($_SESSION['message'])) {
        unset($_SESSION['message']);
    }
    if (isset($_SESSION['message_type'])) {
        unset($_SESSION['message_type']);
    }
}

function getRoleLabel($role): string
{
    switch ($role) {
        case 'manager':
            return 'Gestionnaire';
        case 'controller':
            return 'Contrôlleur';
        case 'editor':
            return 'Editeur';
        case 'administrator':
            return 'Administrateur';
        default:
            return $role;
    }
}
function getInvoicePaidTypeLabel($paidType): string
{
    switch ($paidType) {
        case 'cash':
            return 'Payée en totalité';
        case 'credit':
            return 'Impayée';
        case 'partial':
            return 'Partiellement payée';
        default:
            return $paidType;
    }
}
function getInvoicePaidTypeColor($paidType): string
{
    switch ($paidType) {
        case 'cash':
            return 'bg-green-200 text-green-800';
        case 'credit':
            return 'bg-red-200 text-red-800';
        case 'partial':
            return 'bg-yellow-200 text-yellow-800';
        default:
            return 'bg-gray-200 text-gray-800';
    }
}

function getInvoiceStatusLabel($status): string
{
    switch ($status) {
        case 'draft':
            return 'Brouillon';
        case 'completed':
            return 'Complétée';
        case 'pending':
            return 'En attente';
        default:
            return $status;
    }
}
function getInvoiceStatusColor($status): string
{
    switch ($status) {
        case 'draft':
            return 'bg-gray-200 text-gray-800';
        case 'completed':
            return 'bg-green-200 text-green-800';
        case 'pending':
            return 'bg-yellow-200 text-yellow-800';
        default:
            return 'bg-gray-200 text-gray-800';
    }
}
