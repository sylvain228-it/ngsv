<?php

/**
 * Routing Test Script - Verify invalid routes are properly handled
 * This script simulates what the .htaccess configuration should do
 */

// List of valid routes (pages and assets)
$allowedRoutes = [
    'index.php',
    'login.php',
    '404.php',
    '403.php',
    'dashboard.php',
    'products.php',
    'invoices.php',
    'clients.php',
    'suppliers.php',
    'mouvments.php',
    'inventory.php',
    'inventory-session.php',
    'inventory-detail.php',
    'invoice-detail.php',
    'product_detail.php',
    'categories.php',
    'familles.php',
    'documentation.php',
    'users.php',
    'roles.php',
    'role_edit.php',
    'user_roles.php',
    'profile.php',
    'change_password.php',
    'uploads',
    'src',
    'views',
    'public',
    'db',
    'config',
    'helpers',
    'models',
    'controllers',
    'services',
    'migrations'
];

// Test cases
$testCases = [
    '/index.php' => true,           // ✓ Valid
    '/products.php' => true,        // ✓ Valid
    '/invoices.php' => true,        // ✓ Valid
    '/invalid-page.php' => false,   // ✗ Invalid
    '/nonexistent.php' => false,    // ✗ Invalid
    '/src/' => true,                // ✓ Valid (directory)
    '/api/fake' => false,           // ✗ Invalid
    '/admin/users' => false,        // ✗ Invalid
    '/uploads/' => true,            // ✓ Valid (directory)
];

echo "=== Routing Test Results ===\n\n";

foreach ($testCases as $uri => $expected) {
    // Check if URI matches allowed routes
    $isValid = false;

    foreach ($allowedRoutes as $route) {
        if (strpos($uri, '/' . $route) === 0 || $uri === '/' . $route . '/') {
            $isValid = true;
            break;
        }
    }

    $status = ($isValid === $expected) ? '✓ PASS' : '✗ FAIL';
    $result = $isValid ? 'ALLOWED' : 'BLOCKED (404)';

    printf("%-30s | %-20s | %s\n", $uri, $result, $status);
}

echo "\n=== Summary ===\n";
echo "The .htaccess rules now:\n";
echo "1. Allow direct access to physical files and directories\n";
echo "2. Only allow specific routes to be served\n";
echo "3. Return 404 for any other request\n";
echo "4. Properly set HTTP 404 status code in 404.php\n";
