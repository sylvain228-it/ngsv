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
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (empty($current) || empty($new) || empty($confirm)) {
            $message = 'Tous les champs sont requis.';
            $messageType = 'error';
        } elseif ($new !== $confirm) {
            $message = 'Le nouveau mot de passe et la confirmation ne correspondent pas.';
            $messageType = 'error';
        } elseif (strlen($new) < 8) {
            $message = 'Le mot de passe doit contenir au moins 8 caractères.';
            $messageType = 'error';
        } else {
            // verify current
            if (!password_verify($current, $user['password'])) {
                $message = 'Le mot de passe actuel est incorrect.';
                $messageType = 'error';
            } else {
                $hash = password_hash($new, PASSWORD_BCRYPT);
                if ($userModel->update($userId, ['password' => $hash])) {
                    $message = 'Mot de passe mis à jour avec succès.';
                    $messageType = 'success';
                } else {
                    $message = 'Erreur lors de la mise à jour du mot de passe.';
                    $messageType = 'error';
                }
            }
        }
    }
}

?>
<div class="container mx-auto px-4 py-8">
    <?php if ($message) showAlert($message, $messageType); ?>

    <div class="max-w-md mx-auto bg-white rounded-lg shadow p-6">
        <h1 class="text-2xl font-bold mb-4">Changer le mot de passe</h1>

        <form method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">

            <div>
                <label class="block text-sm font-medium text-gray-700">Mot de passe actuel</label>
                <input type="password" name="current_password" required class="mt-1 block w-full border rounded px-3 py-2">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Nouveau mot de passe</label>
                <input type="password" name="new_password" required class="mt-1 block w-full border rounded px-3 py-2">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Confirmer le nouveau mot de passe</label>
                <input type="password" name="confirm_password" required class="mt-1 block w-full border rounded px-3 py-2">
            </div>

            <div class="flex items-center gap-3">
                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Mettre à jour</button>
                <a href="profile.php" class="px-4 py-2 border rounded">Retour au profil</a>
            </div>
        </form>
    </div>
</div>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Changer le mot de passe - ' . APP_NAME;
include 'views/layout.php';
?>