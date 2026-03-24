<?php
// Audit middleware: registers request logging and error handlers.
// This file is included from config/database.php after $pdo is created.

if (!isset($pdo)) {
    return; // nothing to do when PDO not available
}

require_once __DIR__ . '/../services/AuditLogService.php';
require_once __DIR__ . '/../services/FailedAuditLogService.php';
require_once __DIR__ . '/functions.php';

$__auditService = new AuditLogService($pdo);
$__failedAuditService = new FailedAuditLogService($pdo);

// Simple mapping to normalise module name from URI
function _audit_get_module()
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $parts = explode('?', $uri);
    $path = trim($parts[0], '/');
    $segments = explode('/', $path);
    return end($segments) ?: 'site';
}

// Log a request action (non-intrusive)
function _audit_log_request()
{
    global $__auditService;
    $userId = $_SESSION['user_id'] ?? null;
    $module = _audit_get_module();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = strtolower($method);

    // Try to detect more specific actions from query or path
    $uriLocal = $_SERVER['REQUEST_URI'] ?? '';
    if (strpos($uriLocal, 'login') !== false) {
        if ($method === 'POST') $action = 'login_attempt';
        else $action = 'view_login';
    } elseif (strpos($uriLocal, 'logout') !== false) {
        $action = 'logout';
    } elseif (strpos($uriLocal, 'product_import') !== false || strpos($uriLocal, 'product_import_execute') !== false) {
        $action = 'import';
    }

    $desc = sprintf("%s %s", $method, $uriLocal);
    $__auditService->logAction($userId, $action, $module, $desc);
}

// Register a low-cost request logger: executed at start of request
if (!defined('__AUDIT_REQUEST_LOGGED')) {
    define('__AUDIT_REQUEST_LOGGED', true);
    // Do not log for static assets
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (strpos($uri, '/public/') === false) {
        try {
            _audit_log_request();
        } catch (Exception $e) {
            error_log('Audit middleware request log failed: ' . $e->getMessage());
        }
    }
}

// Error & Exception handlers to capture failures
set_exception_handler(function ($e) use (&$__failedAuditService) {
    $userId = $_SESSION['user_id'] ?? null;
    $module = _audit_get_module();
    $msg = $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine();
    $__failedAuditService->logError($userId, 'exception', $module, $msg);
    // Re-throw or render minimal error to avoid changing behaviour
    error_log('Uncaught Exception: ' . $msg);
});

set_error_handler(function ($severity, $message, $file, $line) use (&$__failedAuditService) {
    // Convert to ErrorException and log
    $userId = $_SESSION['user_id'] ?? null;
    $module = _audit_get_module();
    $msg = $message . ' in ' . $file . ':' . $line;
    $__failedAuditService->logError($userId, 'php_error', $module, $msg);
    // Let PHP internal handler continue for fatal errors
    return false;
});

register_shutdown_function(function () use (&$__failedAuditService) {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        $userId = $_SESSION['user_id'] ?? null;
        $module = _audit_get_module();
        $msg = $err['message'] . ' in ' . $err['file'] . ':' . $err['line'];
        $__failedAuditService->logError($userId, 'shutdown_fatal', $module, $msg);
    }
});
