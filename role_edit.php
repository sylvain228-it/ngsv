<?php
require_once 'config/config.php';
require_once 'helpers/functions.php';
requireRole(ROLE_ADMIN);
require_once 'helpers/page_access_middleware.php';
enforce_permission('permission.view');
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Handle delete via GET?action=delete
if ($id > 0 && isset($_GET['action']) && $_GET['action'] === 'delete') {
    enforce_permission('role.delete');
    $stmt = $pdo->prepare("DELETE FROM roles WHERE id = :id");
    $stmt->execute([':id' => $id]);
    header('Location: roles.php');
    exit;
}

// Fetch all permissions
// Fetch permissions and group by module
$permStmt = $pdo->query("SELECT * FROM permissions ORDER BY module, name");
$permsRaw = $permStmt->fetchAll(PDO::FETCH_ASSOC);
$permissions = [];
foreach ($permsRaw as $p) {
    $mod = $p['module'] ?: 'general';
    if (!isset($permissions[$mod])) $permissions[$mod] = [];
    $permissions[$mod][] = $p;
}

$role = ['name' => '', 'description' => ''];
$assigned = [];

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM roles WHERE id = :id");
    $stmt->execute([':id' => $id]);
    $role = $stmt->fetch(PDO::FETCH_ASSOC) ?: $role;

    $stmt2 = $pdo->prepare("SELECT p.name FROM role_has_permissions rp JOIN permissions p ON rp.permission_id = p.id WHERE rp.role_id = :rid");
    $stmt2->execute([':rid' => $id]);
    $assigned = array_column($stmt2->fetchAll(PDO::FETCH_ASSOC), 'name');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = sanitize($_POST['name'] ?? '');
    $description = sanitize($_POST['description'] ?? '');
    $selectedPerms = $_POST['permissions'] ?? [];

    if ($name === '') {
        $error = 'Le nom du rôle est requis.';
    } else {
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE roles SET name = :name, description = :desc WHERE id = :id");
            $stmt->execute([':name' => $name, ':desc' => $description, ':id' => $id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO roles (name, description) VALUES (:name, :desc)");
            $stmt->execute([':name' => $name, ':desc' => $description]);
            $id = $pdo->lastInsertId();
        }

        // Update permissions mapping
        if (can('permission.assign')) {
            $pdo->prepare("DELETE FROM role_has_permissions WHERE role_id = :rid")->execute([':rid' => $id]);
            if (!empty($selectedPerms)) {
                $ins = $pdo->prepare("INSERT INTO role_has_permissions (role_id, permission_id) SELECT :rid, id FROM permissions WHERE name = :pname");
                foreach ($selectedPerms as $pname) {
                    $ins->execute([':rid' => $id, ':pname' => $pname]);
                }
            }
        }

        header('Location: roles.php');
        exit;
    }
}

ob_start();
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?php echo $id ? 'Modifier' : 'Créer'; ?> rôle - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">
    <div class="container mx-auto px-4 py-8">
        <div class="bg-white rounded shadow p-6">
            <h1 class="text-xl font-bold mb-4"><?php echo $id ? 'Modifier' : 'Créer'; ?> rôle</h1>

            <?php if (!empty($error)): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 p-3 rounded mb-4"><?php echo escape($error); ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-4">
                    <label class="block font-semibold mb-2">Nom technique</label>
                    <input type="text" name="name" value="<?php echo escape($role['name']); ?>" class="w-full px-3 py-2 border rounded" required />
                </div>
                <div class="mb-4">
                    <label class="block font-semibold mb-2">Description</label>
                    <textarea name="description" class="w-full px-3 py-2 border rounded"><?php echo escape($role['description']); ?></textarea>
                </div>

                <div class="mb-4">
                    <label class="block font-semibold mb-2">Permissions</label>
                    <div class="max-h-64 overflow-auto border p-2 rounded bg-gray-50">
                        <?php foreach ($permissions as $module => $perms): ?>
                            <div class="mb-3">
                                <div class="font-semibold text-sm mb-2"><?php echo ucfirst($module); ?></div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                                    <?php foreach ($perms as $p): ?>
                                        <label class="inline-flex items-center">
                                            <input type="checkbox" name="permissions[]" value="<?php echo escape($p['name']); ?>" <?php echo in_array($p['name'], $assigned) ? 'checked' : ''; ?> class="mr-2">
                                            <span class="text-sm"><?php echo escape($p['label']); ?> <span class="text-xs text-gray-400">(<?php echo escape($p['name']); ?>)</span></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="flex gap-3">
                    <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Enregistrer</button>
                    <a href="roles" class="px-4 py-2 border rounded">Annuler</a>
                </div>
            </form>
        </div>
    </div>
</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = ($id ? 'Modifier' : 'Créer') . ' rôle - ' . APP_NAME;
include 'views/layout.php';
?>