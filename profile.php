<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';
require_once 'models/User.php';

requireLogin();


$userModel = new User($pdo);
$userId = getCurrentUser();
$user = $userModel->getById($userId);

$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Erreur de sécurité (token invalid)';
        $messageType = 'error';
    } else {
        $data = [];
        $firstname = sanitize($_POST['firstname'] ?? '');
        $lastname = sanitize($_POST['lastname'] ?? '');
        $username = sanitize($_POST['username'] ?? '');
        $email = sanitize($_POST['email'] ?? '');

        if (empty($username) || empty($email)) {
            $message = 'Le nom d\'utilisateur et l\'email sont requis.';
            $messageType = 'error';
        } elseif (!isValidEmail($email)) {
            $message = 'Email invalide.';
            $messageType = 'error';
        } else {
            $data['username'] = $username;
            $data['email'] = $email;
            $data['firstname'] = $firstname;
            $data['lastname'] = $lastname;

            if ($userModel->update($userId, $data)) {
                // update session display name
                $_SESSION['user_name'] = trim(($firstname ?: $username) . ' ' . ($lastname ?: ''));
                $message = 'Profil mis à jour.';
                $messageType = 'success';
                // refresh user data
                $user = $userModel->getById($userId);
            } else {
                $message = 'Erreur lors de la mise à jour du profil.';
                $messageType = 'error';
            }
        }
    }
}

?>
<div class="container mx-auto px-4 py-8">
    <?php if ($message) showAlert($message, $messageType); ?>

    <div class="max-w-3xl mx-auto bg-white rounded-lg shadow p-6">
        <h1 class="text-2xl font-bold mb-4">Mon profil</h1>

        <form method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700">Prénom</label>
                    <input name="firstname" value="<?php echo escape($user['firstname'] ?? ''); ?>" class="mt-1 block w-full border rounded px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">Nom</label>
                    <input name="lastname" value="<?php echo escape($user['lastname'] ?? ''); ?>" class="mt-1 block w-full border rounded px-3 py-2">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700">Nom d'utilisateur</label>
                    <input name="username" value="<?php echo escape($user['username'] ?? ''); ?>" required class="mt-1 block w-full border rounded px-3 py-2">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">Email</label>
                    <input name="email" value="<?php echo escape($user['email'] ?? ''); ?>" required class="mt-1 block w-full border rounded px-3 py-2">
                </div>
            </div>

            <div class="flex items-center gap-3">
                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Enregistrer</button>
                <a href="change_password.php" class="px-4 py-2 border rounded">Changer le mot de passe</a>
            </div>
        </form>
    </div>
</div>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Mon profil - ' . APP_NAME;
include 'views/layout.php';
?>