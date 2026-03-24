<?php
// Set proper HTTP status code for 404
http_response_code(404);
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - Page Non Trouvée</title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">
    <div class="min-h-screen flex items-center justify-center px-4 py-8">
        <div class="text-center max-w-md">
            <!-- Grande icône d'erreur -->
            <div class="mb-6">
                <div class="text-8xl text-red-500 font-bold">404</div>
            </div>

            <!-- Titre et description -->
            <h1 class="text-4xl font-bold text-gray-800 mb-4">Page Non Trouvée</h1>
            <p class="text-gray-600 text-lg mb-8">
                La page que vous recherchez n'existe pas ou a été supprimée. Vérifiez l'URL et réessayez.
            </p>

            <!-- Info supplémentaire -->
            <div class="actions">
                <a class="btn-primary" href="javascript:history.back()" title="Retour"> Revenir en arrière</a>
            </div>
        </div>
    </div>
</body>

</html>