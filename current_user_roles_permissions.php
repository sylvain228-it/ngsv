<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();

require_once 'models/User.php';
require_once 'helpers/page_access_middleware.php';
enforce_permission('profile.view_roles_permissions');
$userId = getCurrentUser();
$userModel = new User($pdo);
$user = $userModel->getById($userId);

$roles = getUserRoles($userId);

// Build permissions grouped by role
global $pdo;
$stmt = $pdo->prepare("SELECT r.name AS role_name, p.name AS permission_name, p.label AS permission_label
    FROM user_has_roles ur
    JOIN roles r ON ur.role_id = r.id
    JOIN role_has_permissions rp ON r.id = rp.role_id
    JOIN permissions p ON rp.permission_id = p.id
    WHERE ur.user_id = :uid
    ORDER BY r.name, p.name");
$stmt->execute([':uid' => $userId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$permsByRole = [];
foreach ($rows as $r) {
    $permsByRole[$r['role_name']][] = [
        'name' => $r['permission_name'],
        'label' => $r['permission_label']
    ];
}

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Mes rôles et permissions - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <style>
        .perm-badge {
            font-size: .78rem;
        }
    </style>
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-800">Mes rôles et permissions</h1>
            <p class="text-gray-600 text-sm">Informations sur vos rôles et permissions actuels (lecture seule).</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-white rounded shadow p-4">
                <h2 class="font-semibold text-lg mb-2">Informations utilisateur</h2>
                <p class="text-sm text-gray-700"><strong>Nom:</strong> <?php echo escape($user['firstname'] . ' ' . $user['lastname'] ?? getCurrentUserName()); ?></p>
                <?php if (!empty($user['email'])): ?>
                    <p class="text-sm text-gray-700"><strong>Email:</strong> <?php echo escape($user['email']); ?></p>
                <?php endif; ?>
                <p class="text-sm text-gray-700"><strong>Identifiant:</strong> <?php echo escape($userId); ?></p>
            </div>

            <div class="bg-white rounded shadow p-4 md:col-span-2">
                <h2 class="font-semibold text-lg mb-3">Rôles attribués</h2>
                <?php if (count($roles) === 0): ?>
                    <p class="text-sm text-gray-600">Aucun rôle attribué.</p>
                <?php else: ?>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($roles as $r): ?>
                            <span class="px-3 py-1 bg-blue-100 text-blue-800 rounded-full text-sm"><?php echo escape(getRoleLabel($r)); ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <hr class="my-4">

                <h3 class="font-semibold text-md mb-2">Permissions par rôle</h3>
                <?php if (empty($permsByRole)): ?>
                    <p class="text-sm text-gray-600">Aucune permission trouvée pour vos rôles.</p>
                <?php else: ?>
                    <?php foreach ($permsByRole as $roleName => $perms): ?>
                        <div class="mb-3">
                            <div class="flex items-center justify-between">
                                <div class="font-medium text-gray-800"><?php echo escape(getRoleLabel($roleName)); ?></div>
                                <div class="text-sm text-gray-500">(<?php echo count($perms); ?>)</div>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <?php foreach ($perms as $p): ?>
                                    <span class="perm-badge inline-block bg-gray-100 text-gray-800 px-2 py-1 rounded text-xs"><?php echo escape($p['label']); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

</body>

</html>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Mes rôles et permissions - ' . APP_NAME;
include 'views/layout.php';
?>