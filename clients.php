<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();

require_once 'helpers/page_access_middleware.php';
enforce_permission('client.view');

require_once 'models/Client.php';

$clientModel = new Client($pdo);

// Audit service for traceability
require_once 'services/AuditLogService.php';
$__auditService = new AuditLogService($pdo);

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// Récupérer la recherche
$search = sanitize($_GET['search'] ?? '');

$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Erreur de sécurité CSRF';
        $messageType = 'error';
    } else {
        // Save (create/update)
        if (isset($_POST['action']) && $_POST['action'] === 'save_client') {
            $id = intval($_POST['client_id'] ?? 0);
            if ($id > 0) {
                enforce_permission('client.update');
            } else {
                enforce_permission('client.create');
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
                'email' => sanitize($_POST['email'] ?? null),
                'phone' => sanitize($_POST['phone'] ?? null),
                'address' => sanitize($_POST['address'] ?? null),
                'city' => sanitize($_POST['city'] ?? null),
                'postal_code' => sanitize($_POST['postal_code'] ?? null),
                'tax_id' => sanitize($_POST['tax_id'] ?? null),
                'notes' => sanitize($_POST['notes'] ?? null),
                'active' => isset($_POST['active']) ? 1 : 0
            ];

            if ($id > 0) {
                if ($clientModel->checkUniqueData('email', $data['email'], $id)) {
                    $message = 'Cet email existe déjà';
                    $messageType = 'error';
                } else if ($clientModel->checkUniqueData('phone', $data['phone'], $id)) {
                    $message = 'Ce numéro existe déjà';
                    $messageType = 'error';
                } else {
                    // capture old values for audit
                    $clientBefore = $clientModel->getById($id);
                    if ($clientModel->update($id, $data)) {
                        // capture new values
                        $clientAfter = $clientModel->getById($id);
                        // compute changed fields
                        $old_values = [];
                        $new_values = [];
                        foreach ($data as $k => $v) {
                            if (isset($clientBefore[$k]) && $clientBefore[$k] != $v) {
                                $old_values[$k] = $clientBefore[$k];
                                $new_values[$k] = $v;
                            }
                        }
                        try {
                            $__auditService->logAction(getCurrentUser(), 'update', 'clients', 'Modification du client', 'clients', $id, $old_values ?: null, $new_values ?: null);
                        } catch (Exception $e) {
                            error_log('Audit logging failed: ' . $e->getMessage());
                        }

                        $message = 'Client mis à jour avec succès';
                        $messageType = 'success';
                    } else {
                        $message = 'Erreur lors de la mise à jour';
                        $messageType = 'error';
                    }
                }
            } else {
                if ($data['email'] && $clientModel->checkUniqueData('email', $data['email'])) {
                    $message = 'Cet email existe déjà';
                    $messageType = 'error';
                } else if ($data['phone'] && $clientModel->checkUniqueData('phone', $data['phone'])) {
                    $message = 'Ce numéro existe déjà';
                    $messageType = 'error';
                } else {
                    if ($clientModel->create($data)) {
                        // fetch created record for audit
                        $lastId = $pdo->lastInsertId();
                        $created = $clientModel->getById($lastId);
                        try {
                            $__auditService->logAction(getCurrentUser(), 'create', 'clients', 'Création du client', 'clients', $lastId, null, $created ?? $data);
                        } catch (Exception $e) {
                            error_log('Audit logging failed: ' . $e->getMessage());
                        }

                        $message = 'Client créé avec succès';
                        $messageType = 'success';
                    } else {
                        $message = 'Erreur lors de la création';
                        $messageType = 'error';
                    }
                }
            }
        }

        // Delete (soft)
        if (isset($_POST['action']) && $_POST['action'] === 'delete_client') {
            enforce_permission('client.delete');
            $id = intval($_POST['client_id'] ?? 0);
            // capture old values for audit
            $clientBeforeDelete = $clientModel->getById($id);
            if ($clientModel->delete($id)) {
                try {
                    $__auditService->logAction(getCurrentUser(), 'delete', 'clients', 'Suppression du client', 'clients', $id, $clientBeforeDelete ?: null, null);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }

                $message = 'Client supprimé avec succès';
                $messageType = 'success';
            } else {
                $message = 'Erreur lors de la suppression';
                $messageType = 'error';
            }
        }
    }
}

$totalClients = $search ? $clientModel->countSearch($search) : $clientModel->count();
$totalPages = ceil($totalClients / $limit);
$clients = $search ? $clientModel->searchPaginated($search, $limit, $offset) : $clientModel->getAll($limit, $offset);

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Clients - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <?php if ($message): ?>
            <?php displayMsg($message, $messageType); ?>
        <?php endif; ?>

        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
            <div>
                <h1 class="text-2xl md:text-3xl font-bold text-gray-800">Gestion des clients</h1>
                <p class="text-gray-600 text-sm md:text-base"><?php echo $totalClients; ?> client(s) au total</p>
            </div>
            <div class="flex flex-wrap md:justify-end justify-center gap-2 items-center">
                <?php if (can('client.create')): ?>
                    <button onclick="showClientFormForCreate()" class="btn-primary">
                        <i class="bi bi-plus"></i> Nouveau client
                    </button>
                <?php endif; ?>
                <?php if (can('export.clients')): ?>
                    <button type="button" id="exportClientsBtn" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded">
                        <i class="bi bi-file-earmark-spreadsheet-fill"></i> Exporter (XLSX)
                    </button>
                <?php endif; ?>


            </div>

        </div>

        <!-- Barre de recherche -->
        <div class="bg-white rounded shadow p-4 mb-6">
            <form method="GET" class="flex gap-2">
                <div class="flex-1 flex gap-2">
                    <input type="text" name="search" value="<?php echo escape($search); ?>" placeholder="Rechercher par nom, email ou téléphone..." class="flex-1 border rounded px-3 py-2 text-sm">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded text-sm flex items-center gap-2">
                        <i class="bi bi-search mr-1"></i>Rechercher
                    </button>
                </div>
                <?php if ($search): ?>
                    <a href="clients" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded text-sm">
                        <i class="bi bi-x mr-1"></i>Effacer
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Inline client form -->
        <?php if (can('client.create')): ?>
            <div id="clientFormContainer" class="bg-white rounded shadow p-4 mb-6 hidden">
                <h3 class="text-lg font-bold mb-4">Ajouter/Modifier un client</h3>
                <form method="POST" id="clientFormInline">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="save_client">
                    <input type="hidden" name="client_id" id="client_id" value="0">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700">Nom du client *</label>
                            <input name="name" id="name" required class="mt-1 block w-full border rounded px-3 py-2" placeholder="Ex: Entreprise ABC SARL">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Personne de contact</label>
                            <input name="contact_person" id="contact_person" class="mt-1 block w-full border rounded px-3 py-2" placeholder="Ex: Ama Kouassi">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Email</label>
                            <input name="email" id="email" type="email" class="mt-1 block w-full border rounded px-3 py-2" placeholder="client@example.com">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Téléphone</label>
                            <input name="phone" id="phone" class="mt-1 block w-full border rounded px-3 py-2" placeholder="+228 90 00 00 00">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Numéro d'identification fiscale(NIF)</label>
                            <input name="tax_id" id="tax_id" class="mt-1 block w-full border rounded px-3 py-2" placeholder="1001234567">
                        </div>

                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700">Adresse</label>
                            <input name="address" id="address" class="mt-1 block w-full border rounded px-3 py-2" placeholder="Rue principale 123">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Ville</label>
                            <input name="city" id="city" class="mt-1 block w-full border rounded px-3 py-2" placeholder="Lomé">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Boîte postale (BP)</label>
                            <input name="postal_code" id="postal_code" class="mt-1 block w-full border rounded px-3 py-2" placeholder="01BP 1234">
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
                                <button type="button" onclick="hideClientForm()" class="flex-1 md:flex-none px-4 py-2 border rounded hover:bg-gray-100">Annuler</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- Desktop table view -->
        <div class=" bg-white rounded shadow overflow-x-auto">
            <table class="table text-sm">
                <thead class="bg-gray-50 border-b">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">Nom</th>
                        <th class="px-4 py-3 text-left font-semibold">Contact</th>
                        <th class="px-4 py-3 text-left font-semibold">Email</th>
                        <th class="px-4 py-3 text-left font-semibold">Téléphone</th>
                        <th class="px-4 py-3 text-left font-semibold">Ville</th>
                        <th class="px-4 py-3 text-center font-semibold">Actif</th>
                        <th class="px-4 py-3 text-center font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php foreach ($clients as $c): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3"><strong><?php echo escape($c['name']); ?></strong></td>
                            <td class="px-4 py-3"><?php echo escape($c['contact_person'] ?? ''); ?></td>
                            <td class="px-4 py-3"><a href="mailto:<?php echo escape($c['email'] ?? ''); ?>" class="text-blue-600 hover:underline"><?php echo escape($c['email'] ?? ''); ?></a></td>
                            <td class="px-4 py-3"><?php echo escape($c['phone'] ?? ''); ?></td>
                            <td class="px-4 py-3"><?php echo escape($c['city'] ?? ''); ?></td>
                            <td class="px-4 py-3 text-center"><?php echo $c['active'] ? '<i class="bi bi-check text-green-600"></i>' : '<i class="bi bi-x text-red-600"></i>'; ?></td>
                            <td class="px-4 py-3 text-center space-x-2">
                                <div class="flex items-center gap-2 justify-center">
                                    <?php if ($c['id'] == 1): ?>
                                        <span class="text-gray-500">Système</span>
                                    <?php else: ?>
                                        <?php if (can('client.update')): ?>
                                            <button onclick='editClient(<?php echo json_encode($c); ?>)' class="text-blue-600 bg-blue-100 p-2 hover:underline"><i class="bi bi-pencil"></i></button>
                                        <?php endif; ?>
                                        <?php if (can('client.delete')): ?>
                                            <button onclick="deleteClient(<?php echo $c['id']; ?>)" class="text-red-600 bg-red-100 p-2 hover:underline"><i class="bi bi-trash"></i></button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>


        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="flex justify-center gap-2 mt-6 flex-wrap">
                <?php if ($page > 1): ?>
                    <a href="?page=1" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm"><i class="bi bi-arrow-left-circle-fill mr-1"></i> Première</a>
                    <a href="?page=<?php echo $page - 1; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm">Précédente</a>
                <?php endif; ?>

                <span class="px-3 py-2 text-sm">Page <?php echo $page; ?>/<?php echo $totalPages; ?></span>

                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?php echo $page + 1; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm">Suivante</a>
                    <a href="?page=<?php echo $totalPages; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm">Dernière <i class="bi bi-arrow-right-circle-fill ml-1"></i></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function showClientFormForCreate() {
            const c = document.getElementById('clientFormContainer');
            document.getElementById('client_id').value = 0;
            ['name', 'contact_person', 'email', 'phone', 'address', 'city', 'postal_code', 'tax_id', 'notes'].forEach(id => {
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

        function hideClientForm() {
            document.getElementById('clientFormContainer').classList.add('hidden');
        }

        function editClient(client) {
            const c = document.getElementById('clientFormContainer');
            document.getElementById('client_id').value = client.id || 0;
            if (document.getElementById('name')) document.getElementById('name').value = client.name || '';
            if (document.getElementById('contact_person')) document.getElementById('contact_person').value = client.contact_person || '';
            if (document.getElementById('email')) document.getElementById('email').value = client.email || '';
            if (document.getElementById('phone')) document.getElementById('phone').value = client.phone || '';
            if (document.getElementById('address')) document.getElementById('address').value = client.address || '';
            if (document.getElementById('city')) document.getElementById('city').value = client.city || '';
            if (document.getElementById('postal_code')) document.getElementById('postal_code').value = client.postal_code || '';
            if (document.getElementById('tax_id')) document.getElementById('tax_id').value = client.tax_id || '';
            if (document.getElementById('notes')) document.getElementById('notes').value = client.notes || '';
            if (document.getElementById('active')) document.getElementById('active').checked = client.active ? true : false;
            c.classList.remove('hidden');
            window.scrollTo({
                top: c.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function deleteClient(id) {
            if (!confirm('Confirmer la suppression du client ?')) return;
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="csrf_token" value="${document.querySelector('input[name=csrf_token]').value}">
                <input type="hidden" name="action" value="delete_client">
                <input type="hidden" name="client_id" value="${id}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    </script>
    <script>
        // Export clients to Excel (uses current search)
        document.getElementById('exportClientsBtn')?.addEventListener('click', function() {
            const search = document.querySelector('input[name="search"]')?.value || '';
            let url = '<?php echo BASE_URL; ?>/api/export_clients.php';
            const params = new URLSearchParams();
            if (search) params.append('search', search);
            const final = params.toString() ? url + '?' + params.toString() : url;
            window.open(final, '_blank');
        });
    </script>
</body>

</html>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Clients - ' . APP_NAME;
include 'views/layout.php';
?>