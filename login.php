<?php
require_once 'config/config.php';
require_once 'helpers/functions.php';

// Rediriger si déjà authentifié
if (isAuthenticated()) {
    header("Location: " . BASE_URL . "/dashboard");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = sanitize($_POST['password'] ?? '');

    // Valider les entrées
    if (empty($username) || empty($password)) {
        $error = "Veuillez remplir tous les champs";
    } else {
        require_once 'models/User.php';
        $userModel = new User($pdo);
        $user = $userModel->authenticate($username, $password);

        if ($user) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['firstname'] . ' ' . $user['lastname'];
            $_SESSION['role'] = $user['role'];
            // Cache roles and permissions for the session (RBAC)
            if (function_exists('getUserRoles')) {
                $_SESSION['user_roles'] = getUserRoles($user['id']);
            }
            if (function_exists('getUserPermissions')) {
                getUserPermissions($user['id']); // populates permissions cache in session
            }
            $redirectAfterLogin = $_COOKIE['redirect_after_login'] ?? null;
            $url = $redirectAfterLogin ?? BASE_URL . "/dashboard";
            header("Location: " . $url);
            exit;
        } else {
            $error = "Identifiants incorrect";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
    <link rel="shortcut icon" href="<?= BASE_URL; ?>/public/images/nicelia_fav.png" type="image/x-icon">
</head>

<body class="bg-gradient-to-br from-secondary to-tertiary">
    <div class="min-h-screen flex items-center justify-center">
        <div class="bg-white rounded-lg shadow-2xl p-8 w-full max-w-md">
            <div class="text-center mb-8">
                <img src="<?= BASE_URL; ?>/public/images/logo.png" class="w-full h-10 object-contain" alt="">
                <p class="text-gray-600 text-sm">Système de Gestion de Stock</p>
            </div>

            <?php if ($error): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6">
                    <?php echo escape($error); ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['expired'])): ?>
                <div class="bg-yellow-100 border border-yellow-400 text-yellow-700 px-4 py-3 rounded mb-6">
                    Votre session a expiré. Veuillez vous reconnecter.
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-4">
                <div>
                    <label for="username" class="block text-gray-700 font-semibold mb-2">
                        Nom d'utilisateur
                    </label>
                    <input type="text" id="username" name="username" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:border-blue-500"
                        placeholder="identifiant">
                </div>

                <div>
                    <label for="password" class="block text-gray-700 font-semibold mb-2">
                        Mot de passe
                    </label>
                    <input type="password" id="password" name="password" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:border-blue-500"
                        placeholder="••••••••">
                </div>

                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg transition">
                    Se connecter
                </button>
            </form>
        </div>
    </div>
</body>

</html>