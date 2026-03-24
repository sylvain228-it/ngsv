<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();

require_once 'helpers/page_access_middleware.php';
enforce_permission('supplier.view');

require_once 'models/Supplier.php';

$supplierModel = new Supplier($pdo);

// Audit service for traceability
require_once 'services/AuditLogService.php';
$__auditService = new AuditLogService($pdo);

$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Erreur de sécurité CSRF';
        $messageType = 'error';
    } else {
        // Save (create/update)
        if (isset($_POST['action']) && $_POST['action'] === 'save_supplier') {
            $id = intval($_POST['supplier_id'] ?? 0);
            if ($id > 0) {
                enforce_permission('supplier.update');
            } else {
                enforce_permission('supplier.create');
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
                'contact_person' => sanitize($_POST['contact_person'] ?? ''),
                'address' => sanitize($_POST['address'] ?? ''),
                'city' => sanitize($_POST['city'] ?? ''),
                'postal_code' => sanitize($_POST['postal_code'] ?? ''),
                'phone' => sanitize($_POST['phone'] ?? ''),
                'email' => sanitize($_POST['email'] ?? ''),
                'website' => sanitize($_POST['website'] ?? ''),
                'notes' => sanitize($_POST['notes'] ?? ''),
                'active' => isset($_POST['active']) ? 1 : 0
            ];

            if ($id > 0) {
                // capture old values for audit
                $supplierBefore = $supplierModel->getById($id);
                if ($supplierModel->update($id, $data)) {
                    // capture new values
                    $supplierAfter = $supplierModel->getById($id);
                    // compute changed fields
                    $old_values = [];
                    $new_values = [];
                    foreach ($data as $k => $v) {
                        if (isset($supplierBefore[$k]) && $supplierBefore[$k] != $v) {
                            $old_values[$k] = $supplierBefore[$k];
                            $new_values[$k] = $v;
                        }
                    }
                    try {
                        $__auditService->logAction(getCurrentUser(), 'update', 'suppliers', 'Modification du fournisseur', 'suppliers', $id, $old_values ?: null, $new_values ?: null);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }

                    $message = 'Fournisseur mis à jour avec succès';
                    $messageType = 'success';
                } else {
                    $message = 'Erreur lors de la mise à jour';
                    $messageType = 'error';
                }
            } else {
                if ($supplierModel->create($data)) {
                    // fetch created record for audit
                    $lastId = $pdo->lastInsertId();
                    $created = $supplierModel->getById($lastId);
                    try {
                        $__auditService->logAction(getCurrentUser(), 'create', 'suppliers', 'Création du fournisseur', 'suppliers', $lastId, null, $created ?? $data);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }

                    $message = 'Fournisseur créé avec succès';
                    $messageType = 'success';
                } else {
                    $message = 'Erreur lors de la création';
                    $messageType = 'error';
                }
            }
        }

        // Delete (soft)
        if (isset($_POST['action']) && $_POST['action'] === 'delete_supplier') {
            enforce_permission('supplier.delete');
            $id = intval($_POST['supplier_id'] ?? 0);
            // capture old values for audit
            $supplierBeforeDelete = $supplierModel->getById($id);
            if ($supplierModel->delete($id)) {
                try {
                    $__auditService->logAction(getCurrentUser(), 'delete', 'suppliers', 'Suppression du fournisseur', 'suppliers', $id, $supplierBeforeDelete ?: null, null);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }

                $message = 'Fournisseur supprimé avec succès';
                $messageType = 'success';
            } else {
                $message = 'Erreur lors de la suppression';
                $messageType = 'error';
            }
        }
    }
}

$suppliers = $supplierModel->getAll();

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Fournisseurs - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <?php if ($message): ?>
            <?php displayMsg($message, $messageType); ?>
        <?php endif; ?>

        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
            <div>
                <h1 class="text-2xl md:text-3xl font-bold text-gray-800">Gestion des fournisseurs</h1>
                <p class="text-gray-600 text-sm md:text-base"><?php echo count($suppliers); ?> fournisseur(s) au total</p>
            </div>
            <div class="flex flex-wrap justify-center md:justify-end items-center gap-2">
                <?php if (can('supplier.create')): ?>
                    <button onclick="showSupplierFormForCreate()" id="addSupplierBtn" class="btn-primary">
                        <i class="bi bi-plus"></i> Nouveau fournisseur
                    </button>
                <?php endif; ?>
                <?php if (can('export.suppliers')): ?>
                    <button type="button" id="exportSuppliersBtn" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded">
                        <i class="bi bi-file-earmark-spreadsheet-fill"></i> Exporter (XLSX)
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Inline supplier form -->
        <?php if (can('supplier.create')): ?>
            <div id="supplierFormContainer" class="bg-white rounded shadow p-4 mb-6 hidden">
                <form method="POST" id="supplierFormInline">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="save_supplier">
                    <input type="hidden" name="supplier_id" id="supplier_id" value="0">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700">Nom de l'entreprise</label>
                            <input name="name" id="name" required class="mt-1 block w-full border rounded px-3 py-2" placeholder="Ex: ACME SARL">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Personne de contact</label>
                            <input name="contact_person" id="contact_person" class="mt-1 block w-full border rounded px-3 py-2" placeholder="Ex: Jean Dupont">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Email</label>
                            <input name="email" id="email" type="email" class="mt-1 block w-full border rounded px-3 py-2" placeholder="contact@example.com">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Téléphone</label>
                            <input name="phone" id="phone" class="mt-1 block w-full border rounded px-3 py-2" placeholder="+33 1 23 45 67 89">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Site web</label>
                            <input name="website" id="website" class="mt-1 block w-full border rounded px-3 py-2" placeholder="https://example.com">
                        </div>

                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700">Adresse</label>
                            <input name="address" id="address" class="mt-1 block w-full border rounded px-3 py-2" placeholder="Rue principale 123">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Ville</label>
                            <input name="city" id="city" class="mt-1 block w-full border rounded px-3 py-2" placeholder="Paris">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Code postal</label>
                            <input name="postal_code" id="postal_code" class="mt-1 block w-full border rounded px-3 py-2" placeholder="75000">
                        </div>

                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700">Notes</label>
                            <textarea name="notes" id="notes" rows="3" class="mt-1 block w-full border rounded px-3 py-2" placeholder="Notes supplémentaires..."></textarea>
                        </div>

                        <div class="md:col-span-2 flex flex-col md:flex-row items-center gap-3">
                            <label class="inline-flex items-center">
                                <input type="checkbox" name="active" id="active" checked class="rounded">
                                <span class="ml-2 text-sm">Actif</span>
                            </label>
                            <div class="flex gap-2 w-full md:w-auto md:ml-auto">
                                <button type="submit" class="flex-1 md:flex-none bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded">Enregistrer</button>
                                <button type="button" onclick="hideSupplierForm()" class="flex-1 md:flex-none px-4 py-2 border rounded hover:bg-gray-100">Annuler</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif ?>

        <!-- Suppliers table (responsive grid on mobile) -->

        <div class=" bg-white rounded shadow overflow-x-auto">
            <table class="table text-sm">
                <thead class="bg-gray-50 border-b">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">Nom</th>
                        <th class="px-4 py-3 text-left font-semibold">Contact</th>
                        <th class="px-4 py-3 text-left font-semibold">Téléphone</th>
                        <th class="px-4 py-3 text-left font-semibold">Email</th>
                        <th class="px-4 py-3 text-center font-semibold">Actif</th>
                        <th class="px-4 py-3 text-center font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php foreach ($suppliers as $s): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3"><strong><?php echo escape($s['name']); ?></strong></td>
                            <td class="px-4 py-3"><?php echo escape($s['contact_person'] ?? ''); ?></td>
                            <td class="px-4 py-3"><?php echo escape($s['phone'] ?? ''); ?></td>
                            <td class="px-4 py-3"><a href="mailto:<?php echo escape($s['email'] ?? ''); ?>" class="text-blue-600 hover:underline"><?php echo escape($s['email'] ?? ''); ?></a></td>
                            <td class="px-4 py-3 text-center"><?php echo $s['active'] ? '<i class="bi bi-check-circle text-green-500"></i>' : '<i class="bi bi-x-circle text-red-500"></i>'; ?></td>
                            <td class="px-4 py-3 text-center space-x-2">
                                <div class="flex items-center gap-2">
                                    <?php if ($s['id'] === 1): ?>
                                        <span class="text-gray-500 text-sm">Système</span>
                                    <?php else: ?>
                                        <button onclick='editSupplier(<?php echo json_encode($s); ?>)' class="bg-blue-100 text-blue-600  p-2 rounded text-sm"><i class="bi bi-pencil"></i></button>
                                        <button onclick="deleteSupplier(<?php echo $s['id']; ?>)" class="bg-red-100 text-red-600  p-2 rounded text-sm"><i class="bi bi-trash"></i></button>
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
        function showSupplierFormForCreate() {
            const c = document.getElementById('supplierFormContainer');
            document.getElementById('supplier_id').value = 0;
            ['name', 'contact_person', 'address', 'city', 'postal_code', 'phone', 'email', 'website', 'notes'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
            if (document.getElementById('active')) document.getElementById('active').checked = true;
            c.classList.remove('hidden');
            window.scrollTo({
                top: c.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function hideSupplierForm() {
            const c = document.getElementById('supplierFormContainer');
            c.classList.add('hidden');
        }

        function editSupplier(supp) {
            const c = document.getElementById('supplierFormContainer');
            document.getElementById('supplier_id').value = supp.id || 0;
            if (document.getElementById('name')) document.getElementById('name').value = supp.name || '';
            if (document.getElementById('contact_person')) document.getElementById('contact_person').value = supp.contact_person || '';
            if (document.getElementById('address')) document.getElementById('address').value = supp.address || '';
            if (document.getElementById('city')) document.getElementById('city').value = supp.city || '';
            if (document.getElementById('postal_code')) document.getElementById('postal_code').value = supp.postal_code || '';
            if (document.getElementById('phone')) document.getElementById('phone').value = supp.phone || '';
            if (document.getElementById('email')) document.getElementById('email').value = supp.email || '';
            if (document.getElementById('website')) document.getElementById('website').value = supp.website || '';
            if (document.getElementById('notes')) document.getElementById('notes').value = supp.notes || '';
            if (document.getElementById('active')) document.getElementById('active').checked = supp.active ? true : false;
            c.classList.remove('hidden');
            window.scrollTo({
                top: c.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function deleteSupplier(id) {
            if (!confirm('Confirmer la suppression du fournisseur ?')) return;
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="csrf_token" value="${document.querySelector('input[name=csrf_token]').value}">
                <input type="hidden" name="action" value="delete_supplier">
                <input type="hidden" name="supplier_id" value="${id}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    </script>
    <script>
        // Export suppliers to Excel
        document.getElementById('exportSuppliersBtn')?.addEventListener('click', function() {
            const url = '<?php echo BASE_URL; ?>/api/export_suppliers.php';
            window.open(url, '_blank');
        });
    </script>
</body>

</html>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Fournisseurs - ' . APP_NAME;
include 'views/layout.php';
?>