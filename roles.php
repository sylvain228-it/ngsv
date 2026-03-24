<?php
require_once 'config/config.php';
require_once 'helpers/functions.php';
requireRole(ROLE_ADMIN);
require_once 'helpers/page_access_middleware.php';
enforce_permission('role.view');
// Fetch roles
$stmt = $pdo->query("SELECT * FROM roles ORDER BY created_at DESC");
$roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

ob_start();
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Gestion des rôles - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">
    <div class="container mx-auto px-4 py-8">
        <div class="flex flex-col sm:flex-row gap-3 justify-between items-center mb-6">
            <h1 class="text-2xl font-bold">Gestion des rôles</h1>
            <?php if (can('role.create')): ?>
                <a href="role_edit" class="bg-blue-600 text-white px-4 py-2 rounded">Créer un rôle</a>
            <?php endif; ?>
        </div>

        <div class="bg-white rounded shadow p-4">
            <table class="table text-sm">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="p-3 text-left font-semibold">Nom</th>
                        <th class="p-3 text-left font-semibold">Description</th>
                        <th class="p-3 text-left font-semibold">Créé</th>
                        <th class="p-3 text-center font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($roles as $r): ?>
                        <tr class="border-t hover:bg-gray-50">
                            <td class="p-3"><?php echo getRoleLabel(htmlspecialchars($r['name'])); ?></td>
                            <td class="p-3"><?php echo htmlspecialchars($r['description']); ?></td>
                            <td class="p-3"><?php echo $r['created_at']; ?></td>
                            <td class="p-3 text-center">
                                <div class="flex gap-2 items-center">
                                    <?php if (can('permission.view')): ?>
                                        <a href="role_edit?id=<?php echo $r['id']; ?>&manage_permissions=1" class="text-indigo-600 hover:underline mr-3">Gérer les permissions</a>
                                    <?php endif; ?>
                                    <?php if (can('role.delete')): ?>
                                        <a href="role_edit.php?id=<?php echo $r['id']; ?>&action=delete" class="text-red-600 hover:underline" onclick="return confirm('Supprimer ce rôle ?');">Supprimer</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="mt-6">
            <a href="user_roles" class="text-sm text-gray-700">Gérer affectation des rôles aux utilisateurs</a>
        </div>
    </div>
</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = 'Gestion des rôles - ' . APP_NAME;
include 'views/layout.php';
?>