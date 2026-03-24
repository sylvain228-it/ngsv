<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();

require_once 'helpers/page_access_middleware.php';
enforce_permission('category.view');

require_once 'models/Category.php';
require_once 'models/ProductFamily.php';
// Audit service for traceability
require_once 'services/AuditLogService.php';
$__auditService = new AuditLogService($pdo);

$categoryModel = new Category($pdo);
$familyModel = new ProductFamily($pdo);

$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Erreur de sécurité';
        $messageType = 'error';
    } else {
        if (isset($_POST['action']) && $_POST['action'] === 'save_category') {
            $id = intval($_POST['category_id'] ?? 0);
            if ($id > 0) {
                enforce_permission('category.update');
            } else {
                enforce_permission('category.create');
            }
            // validate required fields
            if (empty($_POST['name']) || empty($_POST['family_id'])) {
                $message = 'Veuillez remplir tous les champs requis';
                $messageType = 'error';
                // skip DB operation
                exit;
            }
            $data = [
                'family_id' => intval($_POST['family_id'] ?? 0),
                'name' => sanitize($_POST['name'] ?? ''),
                'description' => sanitize($_POST['description'] ?? ''),
                'active' => isset($_POST['active']) ? 1 : 0
            ];

            if ($id > 0) {
                // capture old values
                $categoryBefore = $categoryModel->getById($id);
                if ($categoryModel->update($id, $data)) {
                    // capture new values
                    $categoryAfter = $categoryModel->getById($id);
                    // compute changed fields
                    $old_values = [];
                    $new_values = [];
                    foreach ($data as $k => $v) {
                        if (isset($categoryBefore[$k]) && $categoryBefore[$k] != $v) {
                            $old_values[$k] = $categoryBefore[$k];
                            $new_values[$k] = $v;
                        }
                    }
                    try {
                        $__auditService->logAction(getCurrentUser(), 'update', 'categories', 'Modification de la catégorie', 'categories', $id, $old_values ?: null, $new_values ?: null);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }

                    $message = 'Catégorie mise à jour';
                    $messageType = 'success';
                } else {
                    $message = 'Erreur lors de la mise à jour';
                    $messageType = 'error';
                }
            } else {
                if ($categoryModel->create($data)) {
                    // fetch created record for audit
                    $lastId = $pdo->lastInsertId();
                    $created = $categoryModel->getById($lastId);
                    try {
                        $__auditService->logAction(getCurrentUser(), 'create', 'categories', 'Création de la catégorie', 'categories', $lastId, null, $created ?? $data);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }

                    $message = 'Catégorie créée';
                    $messageType = 'success';
                } else {
                    $message = 'Erreur lors de la création';
                    $messageType = 'error';
                }
            }
        }

        if (isset($_POST['action']) && $_POST['action'] === 'delete_category') {
            enforce_permission('category.delete');
            $id = intval($_POST['category_id'] ?? 0);
            // capture old values for audit
            $categoryBeforeDelete = $categoryModel->getById($id);
            if ($categoryModel->delete($id)) {
                try {
                    $__auditService->logAction(getCurrentUser(), 'delete', 'categories', 'Suppression de la catégorie', 'categories', $id, $categoryBeforeDelete ?: null, null);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }

                $message = 'Catégorie supprimée';
                $messageType = 'success';
            } else {
                $message = 'Erreur lors de la suppression';
                $messageType = 'error';
            }
        }
    }
}

$categories = $categoryModel->getAll();
$families = $familyModel->getAll();

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Catégories - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <?php if ($message): ?>
            <?php displayMsg($message, $messageType); ?>
        <?php endif; ?>

        <div class="flex flex-col sm:flex-row gap-2 justify-between items-center mb-6">
            <h1 class="text-2xl font-bold">Gestion des catégories</h1>
            <?php if (can('category.create')): ?>
                <button onclick="showCategoryFormForCreate()" id="addCategoryBtn" class="bg-blue-600 text-white px-4 py-2 rounded"><i class="bi bi-plus-circle-fill mr-2"></i> Nouvelle catégorie</button>
            <?php endif; ?>
        </div>

        <!-- Inline form -->
        <?php if (can('category.create')): ?>
            <div id="categoryFormContainer" class="bg-white rounded shadow p-4 mb-6 hidden">
                <form method="POST" id="categoryFormInline">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="save_category">
                    <input type="hidden" name="category_id" id="category_id" value="0">

                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium">Famille</label>
                            <select name="family_id" id="family_id" required class="mt-1 block w-full border rounded px-2 py-2">
                                <option value="">-- Choisir --</option>
                                <?php foreach ($families as $f): ?>
                                    <option value="<?php echo $f['id']; ?>"><?php echo escape($f['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium">Nom</label>
                            <input name="name" id="name" required class="mt-1 block w-full border rounded px-2 py-2">
                        </div>
                        <div>
                            <label class="block text-sm font-medium">Actif</label>
                            <div class="mt-1">
                                <label class="inline-flex items-center">
                                    <input type="checkbox" name="active" id="active" checked>
                                    <span class="ml-2">Actif</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4">
                        <label class="block text-sm font-medium">Description</label>
                        <textarea name="description" id="description" class="mt-1 block w-full border rounded px-2 py-2"></textarea>
                    </div>

                    <div class="mt-4 flex items-center gap-3">
                        <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Enregistrer</button>
                        <button type="button" onclick="hideCategoryForm()" class="px-4 py-2 border rounded">Annuler</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="bg-white rounded shadow overflow-x-auto">
            <table class="table text-sm ">
                <thead>
                    <tr>
                        <th>Famille</th>
                        <th>Nom</th>
                        <th>Description</th>
                        <th>Actif</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php foreach ($categories as $c): ?>
                        <tr>
                            <td class="px-6 py-4"><?php echo escape($c['family_name'] ?? ''); ?></td>
                            <td class="px-6 py-4"><?php echo escape($c['name']); ?></td>
                            <td class="px-6 py-4"><?php echo escape($c['description']); ?></td>
                            <td class="px-6 py-4 text-center"><?php echo $c['active'] ? 'Oui' : 'Non'; ?></td>
                            <td class="px-6 py-4 text-center">
                                <div class="flex items-center gap-2 justify-center">
                                    <?php if ($c['id'] == 1): ?>
                                        <span class="text-gray-500">Système</span>
                                    <?php else: ?>
                                        <?php if (can('category.update')): ?>
                                            <button onclick="editCategory(<?php echo $c['id']; ?>, '<?php echo $c['family_id']; ?>', '<?php echo escape($c['name']); ?>', '<?php echo escape($c['description']); ?>', <?php echo $c['active'] ? 'true' : 'false'; ?>)" class="text-blue-600 bg-blue-100 p-2 hover:underline"><i class="bi bi-pencil"></i></button>
                                        <?php endif; ?>
                                        <?php if (can('category.delete')): ?>
                                            <button onclick="deleteCategory(<?php echo $c['id']; ?>)" class="text-red-600 p-2 bg-red-100 hover:underline ml-2"><i class="bi bi-trash"></i></button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        function showCategoryFormForCreate() {
            const container = document.getElementById('categoryFormContainer');
            document.getElementById('category_id').value = 0;
            document.getElementById('family_id').value = '1';
            document.getElementById('name').value = '';
            document.getElementById('description').value = '';
            document.getElementById('active').checked = true;
            container.classList.remove('hidden');
            window.scrollTo({
                top: container.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function hideCategoryForm() {
            const container = document.getElementById('categoryFormContainer');
            container.classList.add('hidden');
        }

        function editCategory(id, familyId, name, description, active) {
            const container = document.getElementById('categoryFormContainer');
            document.getElementById('category_id').value = id;
            document.getElementById('family_id').value = familyId;
            document.getElementById('name').value = name || '';
            document.getElementById('description').value = description || '';
            document.getElementById('active').checked = !!active;
            container.classList.remove('hidden');
            window.scrollTo({
                top: container.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function deleteCategory(id) {
            if (!confirm('Confirmer la suppression de la catégorie ?')) return;
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="csrf_token" value="${document.querySelector('input[name=csrf_token]').value}">
                <input type="hidden" name="action" value="delete_category">
                <input type="hidden" name="category_id" value="${id}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    </script>
</body>

</html>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Catégories - ' . APP_NAME;
include 'views/layout.php';
?>