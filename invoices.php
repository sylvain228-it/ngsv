<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();

require_once 'helpers/page_access_middleware.php';
enforce_permission('invoice.view');

require_once 'models/Invoice.php';
require_once 'models/Product.php';
require_once 'models/Client.php';
require_once 'services/AuditLogService.php';

$__auditService = new AuditLogService($pdo);

// AJAX endpoint for generating invoice number
if (isset($_GET['action']) && $_GET['action'] === 'generate_invoice_number') {
    $invoiceModel = new Invoice($pdo);

    $response = [
        'invoice_number' => $invoiceModel->generateUniqueInvoiceNumber()
    ];

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

$invoiceModel = new Invoice($pdo);
$productModel = new Product($pdo);
$clientModel = new Client($pdo);

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// Get search and filter parameters
// Récupérer les filtres
$filters = [
    'search' => sanitize($_GET['search'] ?? ''),
    'type' => intval($_GET['type'] ?? 0) ?: null,
    'client_id' => intval($_GET['client_id'] ?? 0) ?: null,
    'date_from' => sanitize($_GET['date_from'] ?? ''),
    'date_to' => sanitize($_GET['date_to'] ?? '')
];

// Nets tous les filtres vides
$activeFilters = array_filter($filters);

$message = '';
$messageType = 'info';


// Traiter les actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'create_invoice') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            $message = '';
            // validate required fields
            if (empty($_POST['type']) || empty($_POST['invoice_number']) || empty($_POST['client_id']) || empty($_POST['invoice_date'])) {
                $message = 'Veuillez remplir tous les champs requis';
                $messageType = 'error';
            } else if (!strtotime($_POST['invoice_date'])) {
                $message = 'La date n\'est pas valide';
                $messageType = 'error';
            } else if ($_POST['invoice_date'] > date('Y-m-d')) {
                $message = 'La date ne peut pas être dans le futur';
                $messageType = 'error';
            }
            $type = sanitize($_POST['type'] ?? 'direct_sale');
            if ($type === 'proforma') {
                enforce_permission('invoice.proforma.create');
            } else {
                enforce_permission('invoice.create');
            }

            if (!in_array($type, ['direct_sale', 'proforma'])) {
                $message = "Type de facture invalide";
                $messageType = 'error';
            } else if (empty($_POST['client_id']) || intval($_POST['client_id']) <= 0 || $_POST['invoice_number'] === '') {
                $message = "Le numéro de facture et le client sont obligatoires";
                $messageType = 'error';
            } else if ($type === 'proforma' && !can('invoice.proforma.create')) {
                $message = "Vous n'avez pas la permission de créer des factures proforma";
                $messageType = 'error';
            }
            if ($message == "") {
                // Prepare invoice data
                $invoiceData = [
                    'invoice_number' => sanitize($_POST['invoice_number'] ?? ''),
                    'user_id' => getCurrentUser(),
                    'client_id' => intval($_POST['client_id'] ?? 0) ?: null,
                    'notes' => sanitize($_POST['notes'] ?? ''),
                    'invoice_date' => $_POST['invoice_date'],
                    'type' => $type,
                    'due_date' => !empty($_POST['due_date']) ? sanitize($_POST['due_date']) : null,
                    'delivery_date' => !empty($_POST['delivery_date']) ? sanitize($_POST['delivery_date']) : null,
                    'delivery_address' => !empty($_POST['delivery_address']) ? sanitize($_POST['delivery_address']) : null,
                    'payment_mode' => !empty($_POST['payment_mode']) ? sanitize($_POST['payment_mode']) : null,
                    'requirements' => !empty($_POST['requirements']) ? sanitize($_POST['requirements']) : null
                ];

                // L'invoice_number sera auto-généré s'il est vide
                $invoiceId = $invoiceModel->create($invoiceData);

                if ($invoiceId) {
                    try {
                        $newInvoice = $invoiceModel->getById($invoiceId);
                        $__auditService->logAction(getCurrentUser(), 'create', 'invoices', 'Création de la facture', 'invoices', $invoiceId, null, $newInvoice ?: null);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }
                    header("Location: " . BASE_URL . "/invoice-detail.php?id=" . $invoiceId);
                    exit;
                } else {
                    $message = "Erreur lors de la création de la facture";
                    $messageType = 'error';
                }
            }
        }
    }
}

// Get invoices with filters
$totalInvoices = $invoiceModel->countWithFilter($filters) ?? 0;
$totalPages = ceil($totalInvoices / $limit) ?: 1;
$invoices = $invoiceModel->searchAndFilter($filters, $limit, $offset);
$clients = $clientModel->getAll();

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Factures - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <!-- Messages -->
        <?php if ($message): ?>
            <?php displayMsg($message, $messageType); ?>
        <?php endif; ?>

        <!-- En-tête -->
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
            <div>
                <h1 class="text-2xl md:text-3xl font-bold text-gray-800">Factures</h1>
                <p class="text-gray-600 text-sm md:text-base">
                    <?php echo $totalInvoices; ?> facture(s)
                    <?php if ($filters['search'] ?? '' || $filters['type'] ?? ''): ?>
                        <span class="text-blue-600">(filtrée)</span>
                    <?php endif; ?>
                </p>
            </div>
            <?php if (can('invoice.create') || can('invoice.proforma.create')): ?>
                <button onclick="showInvoiceFormForCreate()" class="btn-primary">
                    <i class="bi bi-plus"></i> Nouvelle facture
                </button>
            <?php endif; ?>

        </div>

        <!-- Search and Filter Bar -->
        <div class="bg-white rounded shadow p-4 mb-6">
            <details class="<?php echo !empty($activeFilters) ? 'open' : ''; ?>">
                <summary class="cursor-pointer font-semibold text-gray-800 flex items-center gap-2">
                    <i class="bi bi-funnel"></i>
                    Filtres <?php if (!empty($activeFilters)): ?><span class="bg-blue-100 text-blue-800 px-2 py-1 rounded text-xs"><?php echo count($activeFilters); ?> actif(s)</span><?php endif; ?>
                </summary>
                <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4 md:items-center">
                    <!-- Search Input -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Rechercher</label>
                        <input
                            type="text"
                            name="search"
                            placeholder="N° facture, client, téléphone..."
                            value="<?php echo escape($filters['search'] ?? ''); ?>"
                            class="form-input">
                        <small class="text-gray-500 mt-1 block">Références, noms de clients, téléphones</small>
                    </div>

                    <!-- Client Filter -->
                    <?php if (can('client.link_invoices')): ?>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Client factures</label>
                            <select name="client_id" id="client_id" class="mt-1 form-input searchable-select">
                                <option value="" hidden>-- Sélectionner un client --</option>
                                <?php foreach ($clients as $client): ?>
                                    <option value="<?= $client['id']; ?>" <?= isset($_GET['client_id']) && $_GET['client_id'] == $client['id'] ? 'selected' : '' ?>>
                                        <?= escape($client['name']); ?> <?= escape($client['phone'] ?? ''); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-gray-500 mt-1 block">Sélectionnez un client pour voir ces factures</small>
                        </div>
                    <?php endif ?>

                    <!-- Type Filter -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Type de facture</label>
                        <select name="type" class="form-input">
                            <option value="">-- Tous les types --</option>
                            <option value="direct_sale" <?php echo $filters['type'] === 'direct_sale' ? 'selected' : ''; ?>>
                                Vente directe
                            </option>
                            <option value="proforma" <?php echo $filters['type'] === 'proforma' ? 'selected' : ''; ?>>
                                Proforma
                            </option>
                        </select>
                        <small class="text-gray-500 mt-1 block">Sélectionnez le type de facture</small>
                    </div>

                    <div class="flex flex-col md:flex-row gap-2">
                        <!-- Filtre par date depuis -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Depuis</label>
                            <input type="date" name="date_from" value="<?php echo escape($filters['date_from']); ?>" class="mt-1 form-input text-sm">
                        </div>

                        <!-- Filtre par date jusqu'à -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Jusqu'à</label>
                            <input type="date" name="date_to" value="<?php echo escape($filters['date_to']); ?>" class="mt-1 form-input text-sm">
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex gap-2">
                        <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded text-sm font-medium">
                            <i class="bi bi-search"></i> Filtrer
                        </button>
                        <?php if (!empty($activeFilters)): ?>
                            <a href="factures" class="flex-1 bg-gray-300 hover:bg-gray-400 text-gray-800 px-4 py-2 rounded text-sm font-medium text-center">
                                <i class="bi bi-x"></i> Réinitialiser
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </details>
        </div>

        <!-- Inline invoice creation form -->
        <?php if (can('invoice.create') || can('invoice.proforma.create')): ?>
            <div id="invoiceFormContainer" class="bg-white rounded shadow p-4 mb-6 hidden">
                <h3 class="text-lg font-bold mb-4">Créer une nouvelle facture</h3>
                <form method="POST" id="invoiceFormInline">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="create_invoice">

                    <!-- Type de facture -->
                    <div class="mb-6 pb-6 border-b">
                        <label class="form-label">Type de facture *</label>
                        <div class="flex gap-6">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="type" value="direct_sale" checked onchange="toggleProformaFields()">
                                <span class="text-sm font-medium">Vente directe</span>
                                <span class="text-xs text-gray-500">(Impacte le stock)</span>
                            </label>
                            <?php if (can('invoice.proforma.create')): ?>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="radio" name="type" value="proforma" onchange="toggleProformaFields()">
                                    <span class="text-sm font-medium">Facture Proforma</span>
                                    <span class="text-xs text-gray-500">(Informative)</span>
                                </label>
                            <?php endif; ?>

                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Numéro de facture *</label>
                            <div class="flex gap-2 mt-1">
                                <input name="invoice_number" id="invoice_number" class="flex-1 form-input" placeholder="Auto-généré" required>
                                <button type="button" onclick="generateInvoiceNumber()" class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-2 rounded text-sm font-medium" title="Générer un numéro unique">
                                    <i class="bi bi-arrow-repeat"></i> Générer
                                </button>
                            </div>
                            <small class="text-gray-500 mt-1 block">Laisser vide ou cliquer sur Générer pour auto-générer</small>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Client</label>
                            <select name="client_id" id="client_id" class="mt-1 form-input searchable-select">
                                <option value="">-- Aucun client --</option>
                                <?php foreach ($clients as $client): ?>
                                    <option value="<?= $client['id']; ?>" <?= $client['id'] == 1 ? 'selected' : ''; ?>>
                                        <?= escape($client['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Date de la facture *</label>
                            <input type="date" value="<?php echo date('Y-m-d'); ?>" name="invoice_date" id="invoice_date" max="<?php echo date('Y-m-d'); ?>" required class="mt-1 form-input">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700">Notes</label>
                            <textarea name="notes" id="notes" rows="3" class="mt-1 form-input" placeholder="Notes supplémentaires..."></textarea>
                        </div>

                        <!-- Proforma-specific fields -->
                        <?php if (can('invoice.proforma.create')): ?>
                            <div id="proformaFields" class="md:col-span-2 hidden p-4 bg-blue-50 border border-blue-200 rounded space-y-4">
                                <h4 class="font-semibold text-blue-900">Champs spécifiques à la Facture Proforma</h4>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700">Date d'échéance</label>
                                        <input type="date" name="due_date" id="due_date" class="mt-1 form-input">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700">Date de livraison</label>
                                        <input type="date" name="delivery_date" id="delivery_date" class="mt-1 form-input">
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Adresse de livraison</label>
                                    <textarea name="delivery_address" id="delivery_address" rows="2" class="mt-1 form-input" placeholder="Adresse complète de livraison..."></textarea>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Mode de paiement</label>
                                    <input type="text" name="payment_mode" id="payment_mode" class="mt-1 form-input" placeholder="Ex: Virement, Chèque, Espèces...">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Exigences / Conditions particulières</label>
                                    <textarea name="requirements" id="requirements" rows="2" class="mt-1 form-input" placeholder="Conditions particulières, exigences..."></textarea>
                                </div>
                            </div>
                        <?php endif; ?>
                        <div class="md:col-span-2 flex gap-2 flex-col md:flex-row">
                            <button type="submit" class="btn-primary">
                                Créer la facture
                            </button>
                            <button type="button" onclick="hideInvoiceForm()" class="flex-1 md:flex-none px-4 py-2 border rounded hover:bg-gray-100">
                                Annuler
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- Tableau des factures -->
        <div class="bg-white rounded shadow overflow-x-auto">
            <table class="table text-sm">
                <thead class="bg-gray-50 border-b">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">Numéro</th>
                        <th class="px-4 py-3 text-left font-semibold">Date</th>
                        <th class="px-4 py-3 text-left font-semibold">Client</th>
                        <th class="px-4 py-3 text-left font-semibold">Type</th>
                        <th class="px-4 py-3 text-right font-semibold">Montant</th>
                        <th class="px-4 py-3 text-right font-semibold">Reste à payer</th>
                        <th class="px-4 py-3 text-center font-semibold">Statut</th>
                        <th class="px-4 py-3 text-center font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php if (count($invoices) > 0): ?>
                        <?php foreach ($invoices as $invoice): ?>
                            <?php if ($invoice['type'] === 'proforma' && !can('invoice.proforma.view'))
                                continue; ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-4">
                                    <a href="invoice-detail.php?id=<?php echo $invoice['id']; ?>" class="text-blue-600 hover:underline font-semibold">
                                        <?php echo escape($invoice['invoice_number']); ?>
                                    </a>
                                </td>
                                <td class="px-4 py-4"><?php echo formatDate($invoice['invoice_date'], 'd/m/Y'); ?></td>
                                <td class="px-4 py-4"><?php echo escape($invoice['client_name'] ?? 'Sans client'); ?></td>
                                <td class="px-4 py-4">
                                    <?php
                                    $invoiceType = $invoice['type'] ?? 'direct_sale';
                                    $typeLabels = ['direct_sale' => 'Vente directe', 'proforma' => 'Proforma'];
                                    $typeColors = ['direct_sale' => 'blue', 'proforma' => 'gray'];
                                    $colorClass = $typeColors[$invoiceType] ?? 'gray';
                                    ?>
                                    <span class="bg-<?php echo $colorClass; ?>-100 text-<?php echo $colorClass; ?>-800 px-2 py-1 rounded text-xs font-semibold">
                                        <?php echo $typeLabels[$invoiceType] ?? 'Inconnu'; ?>
                                    </span>
                                </td>
                                <td class="px-4 py-4 text-right font-semibold"><?php echo formatPrice($invoice['total_amount']); ?></td>
                                <td class="px-4 py-4 text-right font-semibold"><?php echo formatPrice($invoice['balance']); ?></td>
                                <td class="px-4 py-4 text-center">
                                    <?php
                                    $statusLabels = ['draft' => 'Brouillon', 'pending' => 'En attente', 'completed' => 'Complétée', 'cancelled' => 'Annulée'];
                                    $statusColors = ['draft' => 'yellow', 'pending' => 'orange', 'completed' => 'green', 'cancelled' => 'red'];
                                    $status = $invoice['status'];
                                    $colorClass = $statusColors[$status] ?? 'gray';
                                    ?>
                                    <span class="bg-<?php echo $colorClass; ?>-100 text-<?php echo $colorClass; ?>-800 px-2 py-1 rounded text-xs font-semibold">
                                        <?php echo $statusLabels[$status] ?? 'Inconnu'; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 flex gap-2 justify-center">
                                    <?php if (($invoice['type'] === 'proforma' && can('invoice.proforma.view')) || $invoice['type'] === 'direct_sale') : ?>
                                        <a href="facture-detail?id=<?php echo $invoice['id']; ?>" class="text-blue-600 hover:underline"><i class="bi bi-eye text-xl"></i></a>
                                    <?php endif ?>
                                    <?php if (($invoice['type'] === 'proforma' && can('invoice.proforma.print')) || ($invoice['type'] === 'direct_sale' && can('invoice.print'))) : ?>
                                        <button onclick="window.open('<?= BASE_URL; ?>/facture-detail?id=<?php echo $invoice['id']; ?>&print=1', '_blank')" class="text-gray-600 hover:underline">
                                            <i class="bi bi-printer text-xl"></i>
                                        </button>
                                    <?php endif ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="px-4 py-4 text-center text-gray-500">
                                <?php if ($filters['search'] || $filters['type']): ?>
                                    Aucune facture ne correspond à votre recherche
                                    <?php if ($filters['search'] && $filters['type']): ?>
                                        pour "<strong><?php echo escape($filters['search']); ?></strong>" et le type "<strong><?php echo $filters['type'] === 'direct_sale' ? 'Vente directe' : 'Proforma'; ?></strong>"
                                    <?php elseif ($filters['search']): ?>
                                        pour "<strong><?php echo escape($filters['search']); ?></strong>"
                                    <?php elseif ($filters['type']): ?>
                                        de type "<strong><?php echo $filters['type'] === 'direct_sale' ? 'Vente directe' : 'Proforma'; ?></strong>"
                                    <?php endif; ?>
                                    <br><a href="invoices.php" class="text-blue-600 hover:underline text-sm">← Réinitialiser les filtres</a>
                                <?php else: ?>
                                    Aucune facture créée
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="flex justify-center gap-2 mt-6 flex-wrap">
                <?php
                $paginationParams = '';
                if ($filters['search']) $paginationParams .= '&search=' . urlencode($filters['search']);
                if ($filters['type']) $paginationParams .= '&type=' . urlencode($filters['type']);
                ?>
                <?php if ($page > 1): ?>
                    <a href="?page=1<?php echo $paginationParams; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm"><i class="bi bi-arrow-left-circle-fill mr-1"></i> Première</a>
                    <a href="?page=<?php echo $page - 1; ?><?php echo $paginationParams; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm">Précédente</a>
                <?php endif; ?>

                <span class="px-3 py-2 text-sm">Page <?php echo $page; ?>/<?php echo $totalPages; ?></span>

                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?php echo $page + 1; ?><?php echo $paginationParams; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm">Suivante</a>
                    <a href="?page=<?php echo $totalPages; ?><?php echo $paginationParams; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm">Dernière <i class="bi bi-arrow-right-circle-fill ml-1"></i></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function showInvoiceFormForCreate() {
            const c = document.getElementById('invoiceFormContainer');
            document.getElementById('invoice_number').value = '';
            document.getElementById('client_id').value = '1';
            document.getElementById('notes').value = '';
            document.querySelector('input[name="type"][value="direct_sale"]').checked = true;
            toggleProformaFields();
            c.classList.remove('hidden');
            window.scrollTo({
                top: c.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function hideInvoiceForm() {
            document.getElementById('invoiceFormContainer').classList.add('hidden');
        }

        function toggleProformaFields() {
            const type = document.querySelector('input[name="type"]:checked').value;
            const proformaFields = document.getElementById('proformaFields');
            if (type === 'proforma') {
                proformaFields.classList.remove('hidden');
            } else {
                proformaFields.classList.add('hidden');
            }
        }

        function generateInvoiceNumber() {
            fetch('<?php echo BASE_URL; ?>/invoices.php?action=generate_invoice_number')
                .then(response => response.json())
                .then(data => {
                    if (data.invoice_number) {
                        document.getElementById('invoice_number').value = data.invoice_number;
                    }
                })
                .catch(error => console.error('Erreur:', error));
        }
    </script>
</body>

</html>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Factures - ' . APP_NAME;
include 'views/layout.php';
?>