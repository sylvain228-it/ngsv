<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireRole(ROLE_ADMIN);
require_once 'models/User.php';
require_once 'helpers/page_access_middleware.php';
enforce_permission('user.view');
$userModel = new User($pdo);

// Audit service for traceability
require_once 'services/AuditLogService.php';
$__auditService = new AuditLogService($pdo);

// fetch available roles from DB for assignment
$allRolesStmt = $pdo->query("SELECT id, name FROM roles ORDER BY name");
$allRoles = $allRolesStmt->fetchAll(PDO::FETCH_ASSOC);

$message = '';
$messageType = 'info';

// Traiter les actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'save_user') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            $message = '';
            $data = [
                'username' => sanitize($_POST['username']),
                'email' => sanitize($_POST['email']),
                'firstname' => sanitize($_POST['firstname']),
                'lastname' => sanitize($_POST['lastname']),
                'active' => isset($_POST['active']) ? 1 : 0
            ];
            $userId = intval($_POST['user_id'] ?? 0);
            $isPartialValid = !empty($data['username']) && !empty($data['firstname']) && !($userId === 0 && empty($_POST['password']));
            $isWeakPass = ($userId === 0 || $userId !== 0) && !empty($_POST['password']) && strlen($_POST['password']) < 6;
            $isNotConfirmPass = ($userId === 0 || $userId !== 0) && !empty($_POST['password']) && $_POST['password'] !== $_POST['password_confirm'];
            if (!$isPartialValid) {
                $message = "Veuillez remplir tous les champs obligatoires";
                $messageType = 'error';
            } else if (!empty($data['email']) && !isValidEmail($data['email'])) {
                $message = "Adresse email invalide";
                $messageType = 'error';
            } else if ($isWeakPass) {
                $message = "Le mot de passe doit contenir au moins 6 caractères";
                $messageType = 'error';
            } else if ($isNotConfirmPass) {
                $message = "Les mots de passe ne correspondent pas";
                $messageType = 'error';
            } else if (!empty($_POST['password']) && strlen($_POST['password']) < 6) {
                $message = "Le mot de passe doit contenir au moins 6 caractères";
                $messageType = 'error';
            }

            if (empty($message)) {
                // roles selected (array of role ids)
                $selectedRoles = $_POST['roles'] ?? [];
                // Ajouter le mot de passe si c'est une création
                if (!empty($selectedRoles)) {
                    $data['role'] = $selectedRoles[0];
                }
                if ($userId !== 0) {
                    if (!empty($_POST['password'])) {
                        $data['password'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
                    }
                    enforce_permission('user.update');
                    // capture old values for audit
                    $userBefore = $userModel->getById($userId);
                    if ($userModel->update($userId, $data)) {
                        // capture new values
                        $userAfter = $userModel->getById($userId);
                        $old_values = [];
                        $new_values = [];
                        foreach ($data as $k => $v) {
                            if (isset($userBefore[$k]) && $userBefore[$k] != $v) {
                                $old_values[$k] = $userBefore[$k];
                                $new_values[$k] = $v;
                            }
                        }
                        try {
                            $__auditService->logAction(getCurrentUser(), 'update', 'users', 'Modification de l\'utilisateur', 'users', $userId, $old_values ?: null, $new_values ?: null);
                        } catch (Exception $e) {
                            error_log('Audit logging failed: ' . $e->getMessage());
                        }

                        // update roles mapping
                        $pdo->prepare("DELETE FROM user_has_roles WHERE user_id = :uid")->execute([':uid' => $userId]);
                        if (!empty($selectedRoles) && can('role.assign')) {
                            $ins = $pdo->prepare("INSERT INTO user_has_roles (user_id, role_id) VALUES (:uid, :rid)");
                            foreach ($selectedRoles as $rid) {
                                $ins->execute([':uid' => $userId, ':rid' => intval($rid)]);
                            }
                            // update legacy users.role to first role name
                            $firstRoleStmt = $pdo->prepare("SELECT name FROM roles WHERE id = :rid");
                            $firstRoleStmt->execute([':rid' => intval($selectedRoles[0])]);
                            $rname = $firstRoleStmt->fetchColumn();
                            if ($rname) {
                                $pdo->prepare("UPDATE users SET role = :r WHERE id = :uid")->execute([':r' => $rname, ':uid' => $userId]);
                            }
                        }

                        $message = "Utilisateur mis à jour avec succès";
                        $messageType = 'success';
                    } else {
                        $message = "Erreur lors de la mise à jour";
                        $messageType = 'error';
                    }
                } else {
                    enforce_permission('user.create');
                    if (!empty($_POST['password'])) {
                        $data['password'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
                    }
                    if ($userModel->create($data)) {
                        $message = "Utilisateur créé avec succès";
                        $messageType = 'success';
                        $newId = $pdo->lastInsertId();
                        // fetch created user for audit
                        $created = $userModel->getById($newId);
                        try {
                            $__auditService->logAction(getCurrentUser(), 'create', 'users', 'Création de l\'utilisateur', 'users', $newId, null, $created ?? $data);
                        } catch (Exception $e) {
                            error_log('Audit logging failed: ' . $e->getMessage());
                        }
                        // assign roles
                        if (!empty($selectedRoles)) {
                            $ins = $pdo->prepare("INSERT INTO user_has_roles (user_id, role_id) VALUES (:uid, :rid)");
                            foreach ($selectedRoles as $rid) {
                                $ins->execute([':uid' => $newId, ':rid' => intval($rid)]);
                            }
                            // update legacy users.role to first role name for compatibility
                            $firstRoleStmt = $pdo->prepare("SELECT name FROM roles WHERE id = :rid");
                            $firstRoleStmt->execute([':rid' => intval($selectedRoles[0])]);
                            $rname = $firstRoleStmt->fetchColumn();
                            if ($rname) {
                                $pdo->prepare("UPDATE users SET role = :r WHERE id = :uid")->execute([':r' => $rname, ':uid' => $newId]);
                            }
                        }
                    } else {
                        $message = "Erreur lors de la création";
                        $messageType = 'error';
                    }
                }
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'delete_user') {
        enforce_permission('user.delete');
        $userId = intval($_POST['user_id']);
        if ($userId !== getCurrentUser()) { // Ne pas pouvoir se supprimer soi-même
            // capture old values for audit
            $userBeforeDelete = $userModel->getById($userId);
            if ($userModel->delete($userId)) {
                try {
                    $__auditService->logAction(getCurrentUser(), 'delete', 'users', 'Suppression de l\'utilisateur', 'users', $userId, $userBeforeDelete ?: null, null);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }

                $message = "Utilisateur supprimé avec succès";
                $messageType = 'success';
            }
        } else {
            $message = "Vous ne pouvez pas vous supprimer vous-même";
            $messageType = 'error';
        }
    }
}

$users = $userModel->getAll(false);

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Utilisateurs - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <!-- Messages -->
        <?php if ($message) {
            displayMsg($message, $messageType);
        } ?>

        <!-- En-tête -->
        <div class="flex flex-warp gap-3 justify-between items-center mb-8">
            <h1 class="text-3xl font-bold text-gray-800">Gestion des utilisateurs</h1>
            <?php if (can('user.create')): ?>
                <button onclick="createUser();" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg">
                    <i class="bi bi-plus"></i> Nouvel utilisateur
                </button>
            <?php endif ?>
        </div>

        <!-- Formulaire d'ajout/modification -->
        <?php if (can('user.create') || can('user.update')): ?>
            <div id="userModal" class="hidden bg-white rounded-lg shadow p-6 mb-6">
                <h3 class="text-xl font-bold mb-4">Ajouter/Modifier un utilisateur</h3>
                <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="save_user">
                    <input type="hidden" name="user_id" id="userId" value="0">

                    <div>
                        <label class="block text-gray-700 font-semibold mb-2">Nom d'utilisateur *</label>
                        <input type="text" name="username" id="username" required class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-semibold mb-2">Email</label>
                        <input type="email" name="email" id="email" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-semibold mb-2">Prénom *</label>
                        <input type="text" name="firstname" id="firstname" required class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    </div>

                    <div>
                        <label class="block text-gray-700 font-semibold mb-2">Nom</label>
                        <input type="text" name="lastname" id="lastname" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-gray-700 font-semibold mb-2" id="password_label">Mot de passe *</label>
                        <input type="password" name="password" id="password" class="w-full px-3 py-2 border border-gray-300 rounded-lg" placeholder="Mot de passe minimum 6 caractères">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-gray-700 font-semibold mb-2" id="password_confirm_label">Confirmer le mot de passe *</label>
                        <input type="password" name="password_confirm" id="password_confirm" class="w-full px-3 py-2 border border-gray-300 rounded-lg" placeholder="Confirmer le mot de passe">
                    </div>
                    <?php if (can('permission.assign')): ?>
                        <div class="md:col-span-2">
                            <label class="block text-gray-700 font-semibold mb-2">Rôles</label>
                            <div class="grid grid-cols-2 gap-2 border p-2 rounded bg-gray-50 max-h-40 overflow-auto">
                                <?php foreach ($allRoles as $r): ?>
                                    <label class="inline-flex items-center">
                                        <input type="checkbox" name="roles[]" value="<?php echo $r['id']; ?>" class="mr-2 role-checkbox">
                                        <?php echo getRoleLabel(escape($r['name'])); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif ?>

                    <div class="flex items-center">
                        <input type="checkbox" name="active" id="active" checked class="mr-2">
                        <label for="active">Utilisateur actif</label>
                    </div>

                    <div class="md:col-span-2 flex gap-2">
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg">
                            Enregistrer
                        </button>
                        <button type="button" onclick="resetUserForm()" class="bg-gray-400 hover:bg-gray-500 text-white font-bold py-2 px-4 rounded-lg">
                            Annuler
                        </button>
                    </div>
                </form>
            </div>
        <?php endif ?>

        <!-- Tableau des utilisateurs -->
        <div class="bg-white rounded-lg shadow overflow-x-auto">
            <table class="table text-sm">
                <thead class="bg-gray-50 border-b">
                    <tr>
                        <th class="px-6 py-3 text-left">Utilisateur</th>
                        <th class="px-6 py-3 text-left">Email</th>
                        <th class="px-6 py-3 text-left">Rôle</th>
                        <th class="px-6 py-3 text-center">Statut</th>
                        <th class="px-6 py-3 text-center">Créé</th>
                        <th class="px-6 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php foreach ($users as $user): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4">
                                <strong><?php echo escape($user['firstname'] . ' ' . $user['lastname']); ?></strong>
                                <br><small class="text-gray-500">@<?php echo escape($user['username']); ?></small>
                            </td>
                            <td class="px-6 py-4"><?php echo escape($user['email']); ?></td>
                            <td class="px-6 py-4">
                                <?php
                                // show DB-assigned roles
                                $uroles = getUserRoles($user['id']);
                                if (empty($uroles)) {
                                    echo '<span class="text-xs text-gray-500">(aucun)</span>';
                                } else {
                                    foreach ($uroles as $rname) {
                                        echo '<span class="inline-block bg-gray-100 text-gray-800 px-2 py-1 rounded text-xs font-semibold mr-2">' . escape(getRoleLabel($rname)) . '</span>';
                                    }
                                }
                                ?>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <?php if ($user['active']): ?>
                                    <span class="bg-green-100 text-green-800 px-2 py-1 rounded text-xs font-semibold">Actif</span>
                                <?php else: ?>
                                    <span class="bg-gray-100 text-gray-800 px-2 py-1 rounded text-xs font-semibold">Inactif</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-center text-gray-600"><?php echo formatDate($user['created_at'], 'd/m/Y'); ?></td>
                            <td class="px-6 py-4 text-center">
                                <?php
                                // include assigned role ids in JSON for client-side population
                                $assignedRoleIds = array_values(array_map('intval', (array)$pdo->prepare("SELECT role_id FROM user_has_roles WHERE user_id = :uid")->execute([':uid' => $user['id']]) ?: []));
                                // The above attempt to fetch via execute inline won't return rows; instead fetch properly
                                $stmtR = $pdo->prepare("SELECT role_id FROM user_has_roles WHERE user_id = :uid");
                                $stmtR->execute([':uid' => $user['id']]);
                                $assignedRows = $stmtR->fetchAll(PDO::FETCH_ASSOC);
                                $assignedRoleIds = array_map(function ($r) {
                                    return (int)$r['role_id'];
                                }, $assignedRows);
                                $userForJs = $user;
                                $userForJs['_roles'] = $assignedRoleIds;
                                ?>
                                <?php if (can('user.update')): ?>
                                    <button onclick='editUser(<?php echo htmlspecialchars(json_encode($userForJs)); ?>)' class="text-blue-600 hover:underline">Éditer</button>
                                <?php endif; ?>
                                <?php if ($user['id'] !== getCurrentUser() && can('user.delete')): ?>
                                    <button onclick="deleteUserConfirm(<?php echo $user['id']; ?>)" class="text-red-600 hover:underline ml-2">Supprimer</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        document.getElementById('password').setAttribute("required", "");

        function resetUserForm() {
            document.getElementById('userId').value = '0';
            document.querySelector('form').reset();
            document.getElementById('userModal').classList.add('hidden');
            document.getElementById('password_label').innerText = 'Mot de passe *';
            document.getElementById('password_confirm_label').innerText = 'Confirmer le mot de passe *';
            document.getElementById('password').setAttribute("required", "");
            document.getElementById('password_confirm').setAttribute("required", "");
        }

        function createUser() {
            resetUserForm();
            document.getElementById('userModal').classList.toggle('hidden');
        }

        function editUser(user) {
            document.getElementById('password').removeAttribute("required", "");
            document.getElementById('password_confirm').removeAttribute("required", "");
            document.getElementById('userId').value = user.id;
            document.getElementById('username').value = user.username;
            document.getElementById('email').value = user.email;
            document.getElementById('firstname').value = user.firstname;
            document.getElementById('lastname').value = user.lastname;
            document.getElementById('password_label').innerText = 'Mot de passe';
            document.getElementById('password_confirm_label').innerText = 'Confirmer le mot de passe';
            // reset role checkboxes
            document.querySelectorAll('.role-checkbox').forEach(cb => cb.checked = false);
            // set role checkboxes based on user's assigned roles (provided as user._roles JSON)
            if (user._roles) {
                try {
                    const roles = user._roles;
                    roles.forEach(rid => {
                        const cb = document.querySelector('.role-checkbox[value="' + rid + '"]');
                        if (cb) cb.checked = true;
                    });
                } catch (e) {
                    // ignore
                }
            }
            document.getElementById('active').checked = user.active == 1;
            document.getElementById('password').value = '';
            document.getElementById('userModal').classList.remove('hidden');
        }

        function deleteUserConfirm(id) {
            if (confirm('Êtes-vous sûr de vouloir supprimer cet utilisateur?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="user_id" value="${id}">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
    </script>
</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = 'Utilisateurs - ' . APP_NAME;
include 'views/layout.php';
?>