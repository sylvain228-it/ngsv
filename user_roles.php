<?php
require_once 'config/config.php';
require_once 'helpers/functions.php';
requireRole(ROLE_ADMIN);
require_once 'helpers/page_access_middleware.php';
enforce_permission('role.assign');
// Fetch users and roles
$users = $pdo->query("SELECT id, username, firstname, lastname FROM users ORDER BY username")->fetchAll(PDO::FETCH_ASSOC);
$roles = $pdo->query("SELECT id, name FROM roles ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// Handle save (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id']) && isset($_POST['roles'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        // ignore or optionally set a message; for now redirect back
        header('Location: user_roles.php');
        exit;
    }
    $uid = intval($_POST['user_id'] ?? 0);
    $selected = $_POST['roles'] ?? [];
    if ($uid > 0) {
        enforce_permission('role.assign');
        $pdo->prepare("DELETE FROM user_has_roles WHERE user_id = :uid")->execute([':uid' => $uid]);
        $ins = $pdo->prepare("INSERT INTO user_has_roles (user_id, role_id) VALUES (:uid, :rid)");
        foreach ($selected as $rid) {
            $ins->execute([':uid' => $uid, ':rid' => intval($rid)]);
        }
    }
    // Redirect to GET view for the selected user to show updated roles
    header('Location: user_roles.php?user_id=' . $uid);
    exit;
}

ob_start();
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Affectation des rôles - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">
    <div class="container mx-auto px-4 py-8">
        <h1 class="text-2xl font-bold mb-6">Affectation des rôles aux utilisateurs</h1>

        <?php if (can('role.assign')): ?>
            <div class="bg-white rounded shadow p-6">
                <form method="POST">
                    <div class="mb-4">
                        <label class="block font-semibold mb-2">Utilisateur</label>
                        <select name="user_id" id="user-select" class="w-full px-3 py-2 border rounded" onchange="onUserChange(this.value)">
                            <option value="">-- Sélectionner --</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?php echo $u['id']; ?>" <?php echo (isset($_GET['user_id']) && $_GET['user_id'] == $u['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($u['username'] . ' — ' . $u['firstname'] . ' ' . $u['lastname']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php
                    // Determine selected user id from GET (view) or POST (fallback)
                    $selectedUserId = intval($_GET['user_id'] ?? ($_POST['user_id'] ?? 0));
                    if ($selectedUserId > 0):
                        $selId = $selectedUserId;
                        $stmt = $pdo->prepare("SELECT role_id FROM user_has_roles WHERE user_id = :uid");
                        $stmt->execute([':uid' => $selId]);
                        $assigned = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'role_id');
                    ?>

                        <div class="mb-4">
                            <label class="block font-semibold mb-2">Rôles</label>
                            <div class="grid grid-cols-2 gap-2">
                                <?php foreach ($roles as $r): ?>
                                    <label class="inline-flex items-center">
                                        <input type="checkbox" name="roles[]" value="<?php echo $r['id']; ?>" <?php echo in_array($r['id'], $assigned) ? 'checked' : ''; ?> class="mr-2">
                                        <?php echo getRoleLabel(htmlspecialchars($r['name'])); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div>
                            <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Enregistrer</button>
                        </div>

                    <?php endif; ?>
                </form>
            </div>
        <?php endif; ?>

    </div>
    <script>
        function onUserChange(id) {
            if (!id) {
                window.location = 'user_roles.php';
                return;
            }
            window.location = 'user_roles.php?user_id=' + encodeURIComponent(id);
        }
    </script>
</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = 'Affectation des rôles - ' . APP_NAME;
include 'views/layout.php';
?>