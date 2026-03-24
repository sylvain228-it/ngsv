<?php
// Middleware helpers for page/route permission enforcement
// Usage examples:
// require_once __DIR__ . '/page_access_middleware.php';
// enforce_permission('invoice.view');
// enforce_permissions_any(['invoice.create','invoice.update']);
// enforce_role('administrator');
// enforce_page_permissions(['invoices.php' => 'invoice.view']);

if (!defined('BASE_URL')) {
    require_once __DIR__ . '/../config/config.php';
}
require_once __DIR__ . '/functions.php';
// require_once __DIR__ . '/error_handler.php';

/**
 * Enforce a single permission. Redirects to index with unauthorized if missing.
 */
function enforce_permission(string $permission, bool $redirect = true)
{
    if (!isAuthenticated()) {
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
    if (!can($permission)) {
        // if ($redirect) {
        //     header('Location: ' . BASE_URL . '/403.php?error=unauthorized');
        //     exit;
        // }
        http_response_code(403);
        echo "403 Forbidden - Permission non autorisée: " . htmlspecialchars($permission);
        exit;
    }
}

/**
 * Enforce at least one permission from the list.
 */
function enforce_permissions_any(array $permissions, bool $redirect = true)
{
    if (!isAuthenticated()) {
        if ($redirect) {
            header('Location: ' . BASE_URL . '/login.php');
            exit;
        }
        http_response_code(403);
        exit;
    }

    foreach ($permissions as $p) {
        if (can($p)) return;
    }

    if ($redirect) {
        header('Location: ' . BASE_URL . '/403.php?error=unauthorized');
        exit;
    }
    http_response_code(403);
    echo '403 Forbidden - missing any of permissions: ' . htmlspecialchars(implode(', ', $permissions));
    exit;
}

/**
 * Enforce a role (checks DB roles and legacy session role)
 */
function enforce_role(string $role, bool $redirect = true)
{
    if (!isAuthenticated() || !hasRole($role)) {
        if ($redirect) {
            header('Location: ' . BASE_URL . '/403.php?error=unauthorized');
            exit;
        }
        http_response_code(403);
        echo '403 Forbidden - missing role: ' . htmlspecialchars($role);
        exit;
    }
}

/**
 * Enforce permissions for current page using a mapping array: ['page.php' => 'permission.name']
 * Place at top of a page after includes: enforce_page_permissions([...]);
 */
function enforce_page_permissions(array $mapping, bool $redirect = true)
{
    $current = basename($_SERVER['PHP_SELF']);
    if (isset($mapping[$current])) {
        $perm = $mapping[$current];
        // allow array or string
        if (is_array($perm)) {
            enforce_permissions_any($perm, $redirect);
        } else {
            enforce_permission($perm, $redirect);
        }
    }
}

/**
 * Helper to check and return boolean instead of exiting
 */
function check_permission(string $permission): bool
{
    return isAuthenticated() && can($permission);
}

/**
 * Helper to check role and return boolean
 */
function check_role(string $role): bool
{
    return isAuthenticated() && hasRole($role);
}
