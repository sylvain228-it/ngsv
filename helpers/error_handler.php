<?php

/**
 * Error Handling Helper Functions
 * Provides centralized error and 404 handling for the application
 */

/**
 * Render a 404 error page with proper HTTP status code
 * @param string|null $customMessage Optional custom error message
 * @return void
 */
function show404($customMessage = null)
{
    http_response_code(404);

    // Log the 404 request if logging is enabled
    error_log("404 Error - URI: " . $_SERVER['REQUEST_URI'] . " | Referer: " . ($_SERVER['HTTP_REFERER'] ?? 'Direct'));

?>
    <!DOCTYPE html>
    <html lang="fr">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>404 - Page Non Trouvée</title>
        <link rel="stylesheet" href="/src/output.css">
    </head>

    <body class="bg-gray-50">
        <div class="min-h-screen flex items-center justify-center px-4 py-8">
            <div class="text-center max-w-md">
                <div class="mb-6">
                    <div class="text-8xl text-red-500 font-bold">404</div>
                </div>
                <h1 class="text-4xl font-bold text-gray-800 mb-4">Page Non Trouvée</h1>
                <p class="text-gray-600 text-lg mb-8">
                    <?php echo $customMessage ?? "La page que vous recherchez n'existe pas ou a été supprimée. Vérifiez l'URL et réessayez."; ?>
                </p>
                <div class="flex flex-col gap-3 sm:flex-row sm:justify-center">
                    <a href="/" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 px-6 rounded-lg">
                        <i class="bi bi-houses mr-2"></i>Dashboard
                    </a>
                    <button onclick="javascript:history.back()" class="inline-block bg-gray-500 hover:bg-gray-600 text-white font-semibold py-3 px-6 rounded-lg">
                        <i class="bi bi-arrow-left mr-2"></i>Retour
                    </button>
                </div>
            </div>
        </div>
    </body>

    </html>
<?php
    exit;
}

/**
 * Render a 403 Forbidden error page
 * @param string|null $customMessage Optional custom error message
 * @return void
 */
function show403($customMessage = null)
{
    http_response_code(403);

    error_log("403 Forbidden - URI: " . $_SERVER['REQUEST_URI'] . " | User: " . (isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'Anonymous'));

?>
    <!DOCTYPE html>
    <html lang="fr">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>403 - Accès Refusé</title>
        <link rel="stylesheet" href="/src/output.css">
    </head>

    <body class="bg-gray-50">
        <div class="min-h-screen flex items-center justify-center px-4 py-8">
            <div class="text-center max-w-md">
                <div class="mb-6">
                    <div class="text-8xl text-yellow-500 font-bold">403</div>
                </div>
                <h1 class="text-4xl font-bold text-gray-800 mb-4">Accès Refusé</h1>
                <p class="text-gray-600 text-lg mb-8">
                    <?php echo $customMessage ?? "Vous n'avez pas les permissions pour accéder à cette ressource."; ?>
                </p>
                <div class="flex flex-col gap-3 sm:flex-row sm:justify-center">
                    <a href="/" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 px-6 rounded-lg">
                        <i class="bi bi-houses mr-2"></i>Dashboard
                    </a>
                    <button onclick="javascript:history.back()" class="inline-block bg-gray-500 hover:bg-gray-600 text-white font-semibold py-3 px-6 rounded-lg">
                        <i class="bi bi-arrow-left mr-2"></i>Retour
                    </button>
                </div>
            </div>
        </div>
    </body>

    </html>
<?php
    exit;
}

/**
 * Check if a route exists as a physical file
 * @param string $route Route to check (without leading slash)
 * @return bool True if route exists
 */
function routeExists($route)
{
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
        'change_password.php'
    ];

    // Check if it's in the allowed list
    if (in_array($route, $allowedRoutes)) {
        return file_exists(__DIR__ . '/' . $route);
    }

    return false;
}

/**
 * Get the HTTP status code as text
 * @param int $code HTTP status code
 * @return string Status text
 */
function getHttpStatusText($code)
{
    $texts = [
        200 => 'OK',
        301 => 'Moved Permanently',
        302 => 'Found',
        304 => 'Not Modified',
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable'
    ];

    return $texts[$code] ?? 'Unknown';
}
?>