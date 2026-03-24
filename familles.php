<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();
require_once 'helpers/page_access_middleware.php';
enforce_permission('family.view');
require_once 'models/ProductFamily.php';

$familyModel = new ProductFamily($pdo);

// Audit service for traceability
require_once 'services/AuditLogService.php';
$__auditService = new AuditLogService($pdo);

$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Erreur de sécurité';
        $messageType = 'error';
    } else {
        // Enregistrer la famille
        if (isset($_POST['action']) && $_POST['action'] === 'save_family') {
            $id = intval($_POST['family_id'] ?? 0);
            $color = sanitize($_POST['color'] ?? '#3B82F6');

            // Normalize color to #XXXXXX format
            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
                // Remove # if present and readd
                $color = str_replace('#', '', $color);
                if (!preg_match('/^[0-9A-Fa-f]{6}$/', $color)) {
                    $color = '3B82F6'; // fallback blue
                }
                $color = '#' . strtoupper($color);
            } else {
                $color = strtoupper($color);
            }

            // validate required fields
            if (empty($_POST['name'])) {
                $message = 'Veuillez remplir tous les champs requis';
                $messageType = 'error';
                // skip DB operation
                exit;
            }
            $data = [
                'name' => sanitize($_POST['name'] ?? ''),
                'description' => sanitize($_POST['description'] ?? ''),
                'color' => $color,
                'active' => isset($_POST['active']) ? 1 : 0
            ];

            if ($id > 0) {
                enforce_permission('family.update');
                // capture old values for audit
                $familyBefore = $familyModel->getById($id);
                if ($familyModel->update($id, $data)) {
                    // capture new values
                    $familyAfter = $familyModel->getById($id);
                    $old_values = [];
                    $new_values = [];
                    foreach ($data as $k => $v) {
                        if (isset($familyBefore[$k]) && $familyBefore[$k] != $v) {
                            $old_values[$k] = $familyBefore[$k];
                            $new_values[$k] = $v;
                        }
                    }
                    try {
                        $__auditService->logAction(getCurrentUser(), 'update', 'product_families', 'Modification de la famille', 'product_families', $id, $old_values ?: null, $new_values ?: null);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }

                    $message = 'Famille mise à jour';
                    $messageType = 'success';
                } else {
                    $message = 'Erreur lors de la mise à jour';
                    $messageType = 'error';
                }
            } else {
                enforce_permission('family.create');
                if ($familyModel->create($data)) {
                    // fetch created record for audit
                    $lastId = $pdo->lastInsertId();
                    $created = $familyModel->getById($lastId);
                    try {
                        $__auditService->logAction(getCurrentUser(), 'create', 'product_families', 'Création de la famille', 'product_families', $lastId, null, $created ?? $data);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }

                    $message = 'Famille créée';
                    $messageType = 'success';
                } else {
                    $message = 'Erreur lors de la création';
                    $messageType = 'error';
                }
            }
        }

        // Supprimer (soft)
        if (isset($_POST['action']) && $_POST['action'] === 'delete_family') {
            enforce_permission('family.delete');
            $id = intval($_POST['family_id'] ?? 0);
            // capture old values for audit
            $familyBeforeDelete = $familyModel->getById($id);
            if ($familyModel->delete($id)) {
                try {
                    $__auditService->logAction(getCurrentUser(), 'delete', 'product_families', 'Suppression de la famille', 'product_families', $id, $familyBeforeDelete ?: null, null);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }

                $message = 'Famille supprimée';
                $messageType = 'success';
            } else {
                $message = 'Erreur lors de la suppression';
                $messageType = 'error';
            }
        }
    }
}

$families = $familyModel->getAll();

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Familles - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <?php if ($message) {
            displayMsg($message, $messageType);
        } ?>

        <div class="flex flex-col sm:flex-row gap-2 justify-between items-center mb-6">
            <h1 class="text-2xl font-bold">Gestion des familles</h1>
            <?php if (can('family.create')): ?>
                <button onclick="showFamilyFormForCreate()" id="addFamilyBtn" class="bg-blue-600 text-white px-4 py-2 rounded"><i class="bi bi-plus"></i> Nouvelle famille</button>
            <?php endif; ?>
        </div>

        <!-- Inline form (hidden by default) -->
        <?php if (can('family.create')): ?>

            <div id="familyFormContainer" class="bg-white rounded shadow p-4 mb-6 hidden">
                <form method="POST" id="familyFormInline">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="save_family">
                    <input type="hidden" name="family_id" id="family_id" value="0">

                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium">Nom</label>
                            <input name="name" id="name" required class="mt-1 block w-full border rounded px-2 py-2">
                        </div>
                        <div>
                            <label class="block text-sm font-medium">Couleur</label>
                            <div class="mt-1 flex items-center gap-3">
                                <input type="color" name="color" id="color" value="#3B82F6" required class="h-10 border rounded cursor-pointer" onchange="updateColorPreview()">
                                <div id="colorPreview" class="w-12 h-10 rounded border-2 border-gray-300 inline-flex items-center justify-center" style="background: #3B82F6;">
                                    <span id="colorHex" class="text-white text-xs font-bold mix-blend-lighten">#3B82F6</span>
                                </div>
                            </div>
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

                    <div class="mt-4 flex items-center gap-3">
                        <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Enregistrer</button>
                        <button type="button" onclick="hideFamilyForm()" class="px-4 py-2 border rounded">Annuler</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="bg-white rounded shadow overflow-x-auto">
            <table class="table">
                <thead class="bg-gray-50 border-b">
                    <tr>
                        <th class="px-6 py-3 text-left">Nom</th>
                        <th class="px-6 py-3 text-left">Description</th>
                        <th class="px-6 py-3 text-left">Couleur</th>
                        <th class="px-6 py-3 text-center">Actif</th>
                        <th class="px-6 py-3 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php foreach ($families as $f): ?>
                        <tr>
                            <td class="px-6 py-4"><?php echo escape($f['name']); ?></td>
                            <td class="px-6 py-4"><?php echo escape($f['description']); ?></td>
                            <td class="px-6 py-4"><span class="inline-block w-6 h-6 rounded" style="background: <?php echo escape($f['color'] ?? '#ddd'); ?>"></span></td>
                            <td class="px-6 py-4 text-center"><?php echo $f['active'] ? 'Oui' : 'Non'; ?></td>
                            <td class="px-6 py-4 text-center">
                                <?php if ($f['id'] === 1): ?>
                                    <span class="text-gray-500 text-sm">Système</span>
                                <?php else: ?>
                                    <?php if (can('family.update')): ?>
                                        <button onclick="editFamily(<?php echo $f['id']; ?>, '<?php echo escape($f['name']); ?>', '<?php echo escape($f['description']); ?>', '<?php echo escape($f['color']); ?>', <?php echo $f['active'] ? 'true' : 'false'; ?>)" class="text-blue-600 hover:underline">Éditer</button>
                                    <?php endif; ?>
                                    <?php if (can('family.delete')): ?>
                                        <button onclick="deleteFamily(<?php echo $f['id']; ?>)" class="text-red-600 hover:underline ml-2">Supprimer</button>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        // Ensure color value is in #XXXXXX format
        function normalizeHexColor(color) {
            if (!color) return '#3B82F6';
            color = color.trim();
            if (!color.startsWith('#')) {
                color = '#' + color;
            }
            // Ensure it's valid 6-digit hex
            if (!/^#[0-9A-Fa-f]{6}$/.test(color)) {
                return '#3B82F6'; // fallback if invalid
            }
            return color.toUpperCase();
        }

        function updateColorPreview() {
            const colorInput = document.getElementById('color');
            const colorValue = normalizeHexColor(colorInput.value);
            const preview = document.getElementById('colorPreview');
            const hexDisplay = document.getElementById('colorHex');

            preview.style.backgroundColor = colorValue;
            hexDisplay.textContent = colorValue;
            colorInput.value = colorValue;
        }

        function showFamilyFormForCreate() {
            const container = document.getElementById('familyFormContainer');
            document.getElementById('family_id').value = 0;
            document.getElementById('name').value = '';
            document.getElementById('description') && (document.getElementById('description').value = '');
            const defaultColor = '#3B82F6';
            document.getElementById('color').value = defaultColor;
            document.getElementById('colorPreview').style.backgroundColor = defaultColor;
            document.getElementById('colorHex').textContent = defaultColor;
            document.getElementById('active').checked = true;
            container.classList.remove('hidden');
            window.scrollTo({
                top: container.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function hideFamilyForm() {
            const container = document.getElementById('familyFormContainer');
            container.classList.add('hidden');
        }

        function editFamily(id, name, description, color, active) {
            const container = document.getElementById('familyFormContainer');
            document.getElementById('family_id').value = id;
            document.getElementById('name').value = name || '';
            // description field may not exist in inline form; create if needed
            if (document.getElementById('description')) {
                document.getElementById('description').value = description || '';
            }

            // Normalize and set color
            const normalizedColor = normalizeHexColor(color);
            document.getElementById('color').value = normalizedColor;
            document.getElementById('colorPreview').style.backgroundColor = normalizedColor;
            document.getElementById('colorHex').textContent = normalizedColor;

            document.getElementById('active').checked = !!active;
            container.classList.remove('hidden');
            window.scrollTo({
                top: container.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function deleteFamily(id) {
            if (!confirm('Confirmer la suppression de la famille ?')) return;
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="csrf_token" value="${document.querySelector('input[name=csrf_token]').value}">
                <input type="hidden" name="action" value="delete_family">
                <input type="hidden" name="family_id" value="${id}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    </script>
</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = 'Familles - ' . APP_NAME;
include 'views/layout.php';
?>