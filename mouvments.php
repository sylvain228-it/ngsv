<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();

require_once 'helpers/page_access_middleware.php';
enforce_permission('mouvment.view');

require_once 'models/StockMouvment.php';
require_once 'models/Product.php';
require_once 'models/Supplier.php';

$mouvmentModel = new StockMouvment($pdo);
$productModel = new Product($pdo);
$supplierModel = new Supplier($pdo);

// Audit service for traceability
require_once 'services/AuditLogService.php';
$__auditService = new AuditLogService($pdo);

// Endpoint simple pour générer une référence unique (utilisé par le formulaire client)
if (isset($_GET['generate_reference'])) {
    $typeForGen = sanitize($_GET['type'] ?? 'in');
    $prodForGen = intval($_GET['product_id'] ?? 0) ?: null;
    $ref = $mouvmentModel->generateReference($typeForGen, $prodForGen);
    header('Content-Type: application/json');
    echo json_encode(['reference' => $ref]);
    exit;
}

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// Récupérer les filtres
$filters = [
    'search' => sanitize($_GET['search'] ?? ''),
    'product_id' => intval($_GET['product_id'] ?? 0) ?: null,
    'type' => sanitize($_GET['type'] ?? ''),
    'date_from' => sanitize($_GET['date_from'] ?? ''),
    'date_to' => sanitize($_GET['date_to'] ?? '')
];

// Nets tous les filtres vides
$activeFilters = array_filter($filters);

$message = '';
$messageType = 'info';



// Handle mouvment creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_mouvment') {
    enforce_permission('mouvment.create');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Erreur de sécurité CSRF';
        $messageType = 'error';
    } else {
        $message = '';
        // validate required fields
        $newDate = (isset($_POST['date']) && $_POST['date'] !== '') ? $_POST['date'] : null;
        if (empty($_POST['product_id']) || empty($_POST['type']) || empty($_POST['quantity']) || !$newDate) {
            $message = 'Veuillez remplir tous les champs requis';
            $messageType = 'error';
            // skip DB operation
        } else if (!strtotime($newDate)) {
            $message = 'La date n\'est pas valide';
            $messageType = 'error';
        } else if ($newDate > date('Y-m-d')) {
            $message = 'La date ne peut pas être dans le futur';
            $messageType = 'error';
        } else if ($_POST['type'] === "adjustment") {
            enforce_permission('adjustment.create');
        } else if ($_POST['type'] === "in") {
            enforce_permission('mouvment.in.create');
        }
        if (empty($message)) {
            if ($_POST['type'] === "in" && empty($_POST['supplier_id'])) {
                $supplier_id = 1;
            } else {
                $supplier_id = intval($_POST['supplier_id'] ?? 0) ?: null;
            }
            $data = [
                'product_id' => intval($_POST['product_id']),
                'type' => sanitize($_POST['type']),
                'quantity' => intval($_POST['quantity']),
                'date' => $newDate,
                'reference' => sanitize($_POST['reference'] ?? ''),
                'reason' => sanitize($_POST['reason'] ?? ''),
                'user_id' => getCurrentUser(),
                'supplier_id' => $supplier_id,
                'notes' => sanitize($_POST['notes'] ?? '')
            ];

            if ($mouvmentModel->create($data)) {
                // fetch created mouvment
                $lastId = $pdo->lastInsertId();
                $stmt = $pdo->prepare("SELECT * FROM stock_mouvments WHERE id = ?");
                $stmt->execute([$lastId]);
                $created = $stmt->fetch(PDO::FETCH_ASSOC);
                try {
                    $__auditService->logAction(getCurrentUser(), 'create', 'mouvments', 'Création du mouvement de stock', 'stock_mouvments', $lastId, null, $created ?? $data);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }

                $message = 'Mouvement enregistré avec succès';
                $messageType = 'success';
            } else {
                $message = 'Erreur lors de l\'enregistrement';
                $messageType = 'error';
            }
        }
    }
}
// update mouvement date
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_mouvment_date') {
    enforce_permission('mouvment.editDate');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = 'Erreur de sécurité CSRF';
        $messageType = 'error';
    } else {
        $message = '';
        $newDate = (isset($_POST['date']) && $_POST['date'] !== '') ? $_POST['date'] : null;
        if (!$newDate || !isset($_POST['mouvment_id'])) {
            $message = 'Veuillez fournir une date valide et un ID de mouvement';
            $messageType = 'error';
        } else if (!is_numeric($_POST['mouvment_id'])) {
            $message = 'ID de mouvement invalide';
            $messageType = 'error';
        } else if (!strtotime($newDate)) {
            $message = 'La date n\'est pas valide';
            $messageType = 'error';
        } else if ($newDate > date('Y-m-d')) {
            $message = 'La date ne peut pas être dans le futur';
            $messageType = 'error';
        }
        if ($message === '') {
            // Mettre à jour les dates de tous les mouvements
            $mouvmentId = intval($_POST['mouvment_id']);
            // capture old values for audit
            $stmtOld = $pdo->prepare("SELECT * FROM stock_mouvments WHERE id = ?");
            $stmtOld->execute([$mouvmentId]);
            $old = $stmtOld->fetch(PDO::FETCH_ASSOC);
            if ($mouvmentModel->updateDate($mouvmentId, $newDate)) {
                $stmtNew = $pdo->prepare("SELECT * FROM stock_mouvments WHERE id = ?");
                $stmtNew->execute([$mouvmentId]);
                $new = $stmtNew->fetch(PDO::FETCH_ASSOC);
                try {
                    $__auditService->logAction(getCurrentUser(), 'update', 'mouvments', 'Mise à jour de la date du mouvement', 'stock_mouvments', $mouvmentId, $old ?? null, $new ?? null);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }

                $message = 'Dates des mouvements mises à jour avec succès';
                $messageType = 'success';
            } else {
                $message = 'Erreur lors de la mise à jour des dates';
                $messageType = 'error';
            }
        }
    }
}

$totalmouvments = $mouvmentModel->countFiltered($activeFilters);
$totalPages = ceil($totalmouvments / $limit);
$mouvments = $mouvmentModel->getFiltered($activeFilters, $limit, $offset);
$totalStockValue = $mouvmentModel->getTotalStockValue($activeFilters, $limit, $offset);
$products = $productModel->getAll();
$suppliers = $supplierModel->getAll();

$totalFilterdStock = 0;
$totalFilterdStockValue = 0;
if (!empty($totalStockValue)) {
    $totalFilterdStock = $totalStockValue['total_quantity'] ?? 0;
    $totalFilterdStockValue = $totalStockValue['total_value'];
}

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Mouvements de stock - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <?php if ($message): ?>
            <?php displayMsg($message, $messageType); ?>
        <?php endif; ?>

        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
            <div>
                <h1 class="text-2xl md:text-3xl font-bold text-gray-800">Mouvements de stock</h1>
                <p class="text-gray-600 text-sm md:text-base"><?php echo $totalmouvments; ?> mouvement(s) enregistré(s)</p>
            </div>
            <div class="flex flex-col md:flex-row items-center gap-4">
                <?php if (can('mouvment.create')): ?>
                    <button onclick="showmouvmentFormForCreate()" class="btn-primary">
                        <i class="bi bi-plus-circle-fill mr-2"></i>Nouveau mouvement
                    </button>
                <?php endif; ?>
                <?php if (can('pdf.mouvments.download')): ?>
                    <button type="button" id="exportmouvmentsBtn" class="btn-primary !bg-primary hover:bg-secondary">
                        <i class="bi bi-file-earmark-pdf-fill mr-1"></i>Exporter en PDF
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Filtres de recherche -->
        <div class="bg-white rounded shadow p-4 mb-6">
            <details class="<?php echo !empty($activeFilters) ? 'open' : ''; ?>">
                <summary class="cursor-pointer font-semibold text-gray-800 flex items-center gap-2">
                    <i class="bi bi-funnel"></i>
                    Filtres <?php if (!empty($activeFilters)): ?><span class="bg-blue-100 text-blue-800 px-2 py-1 rounded text-xs"><?php echo count($activeFilters); ?> actif(s)</span><?php endif; ?>
                </summary>
                <form method="GET" class="mt-4 space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                        <!-- Recherche par nom -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Rechercher produit</label>
                            <input type="text" name="search" value="<?php echo escape($filters['search']); ?>" placeholder="Nom ou SKU..." class="mt-1 form-input text-sm">
                        </div>

                        <!-- Filtre par produit -->
                        <?php if (can('product.view')): ?>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Produit</label>
                                <select name="product_id" class="mt-1 form-input text-sm searchable-select">
                                    <option value="">-- Tous --</option>
                                    <?php foreach ($products as $product): ?>
                                        <option value="<?php echo $product['id']; ?>" <?php if ($filters['product_id'] == $product['id']) echo 'selected'; ?>>
                                            <?php echo escape($product['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span>Sélectionner un produit</span>
                            </div>
                        <?php endif; ?>

                        <!-- Filtre par type -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Type</label>
                            <select name="type" class="mt-1 form-input text-sm">
                                <option value="">-- Tous --</option>
                                <?php if (can('mouvment.in.create')): ?>
                                    <option value="in" <?php if ($filters['type'] === 'in') echo 'selected'; ?>>Entrée</option>
                                <?php endif; ?>
                                <option value="out" <?php if ($filters['type'] === 'out') echo 'selected'; ?>>Sortie</option>
                                <?php if (can('adjustment.view')): ?>
                                    <option value="adjustment" <?php if ($filters['type'] === 'adjustment') echo 'selected'; ?>>Ajustement</option>
                                <?php endif; ?>
                                <?php if (can('stock.initial.view')): ?>
                                    <option value="initial" <?php if ($filters['type'] === 'initial') echo 'selected'; ?>>Initial</option>
                                <?php endif; ?>
                                <?php if (can('inventory.session.view')): ?>
                                    <option value="inventory" <?php if ($filters['type'] === 'inventory') echo 'selected'; ?>>Inventaire</option>
                                <?php endif; ?>
                            </select>
                        </div>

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

                    <div class="flex gap-2 pt-2">
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded text-sm">
                            <i class="bi bi-search mr-1"></i>Appliquer filtres
                        </button>
                        <?php if (!empty($activeFilters)): ?>
                            <a href="mouvements" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded text-sm">
                                <i class="bi bi-x mr-1"></i>Réinitialiser
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </details>
        </div>

        <!-- stock and stock total value -->

        <fieldset className="mb-6 rounded border border-gray-200 p-4">
            <legend className="text-base font-semibold text-gray-900">
                <?php if (!empty($activeFilters) && $filters['type'] === 'out'): ?>
                    Le stock et la valeur total des <b class="text-secondary">sorties</b>.
                <?php elseif (!empty($activeFilters) && $filters['type'] === 'in'): ?>
                    Le stock et la valeur total des <b class="text-primary">entrées</b>.
                <?php else : ?>
                    Le stock et la valeur total des <b>entrées</b> et <b>sorties</b>.
                <?php endif; ?>
                <?php if (!empty($activeFilters)): ?>
                    <?php if (!empty($filters['date_from'])): ?>
                        De <b><?php echo formatDate(escape($filters['date_from']), 'd-m-Y'); ?></b>
                    <?php endif; ?>
                    <?php if (!empty($filters['date_to'])): ?>
                        Au <b><?php echo formatDate(escape($filters['date_to']), 'd-m-Y'); ?></b>
                    <?php endif; ?>
                <?php endif; ?>
            </legend>
            <div class="flex flex-col mt-3 sm:flex-row gap-2 mb-6">
                <button class="btn-primary">Quantité : <?= $totalFilterdStock ?></button>
                <button class="btn-primary !bg-primary">Valeur : <?= formatPrice($totalFilterdStockValue) ?></button>
            </div>
        </fieldset>
        <!-- Inline mouvment form -->
        <?php if (can('mouvment.create')): ?>
            <div id="mouvmentFormContainer" class="bg-white rounded shadow p-4 mb-6 hidden">
                <h3 class="text-lg font-bold mb-4">Ajouter un mouvement de stock</h3>
                <form method="POST" id="mouvmentFormInline">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="add_mouvment">

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Produit *</label>
                            <div id="product_div">
                                <select name="product_id" id="product_id" required class="mt-1 form-input searchable-select">
                                    <option value="">-- Sélectionner --</option>
                                    <?php foreach ($products as $product): ?>
                                        <option value="<?php echo $product['id']; ?>">
                                            <?php echo escape($product['name'] . ' (' . number_format($product['selling_price'], 0) . ' FCFA' . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <input type="text" class="hidden form-input mt-2" readonly id="product_name_display">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Type *</label>
                            <select name="type" id="mouvment_type" required class="mt-1 form-input">
                                <?php if (can('mouvment.in.create')): ?>
                                    <option value="in">Entrée/Achat</option>
                                <?php endif; ?>
                                <option value="out">Sortie/Vente</option>
                                <?php if (can('adjustment.create')): ?>
                                    <option value="adjustment">Ajustement/Rectifier le stock</option>
                                <?php endif; ?>
                            </select>
                            <input type="text" class="form-input hidden mt-2" name="mouvment_type_display" id="mouvment_type_display">
                        </div>
                        <!-- date -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Date *</label>
                            <input type="date" value="<?php echo date('Y-m-d'); ?>" name="date" id="date" max="<?php echo date('Y-m-d'); ?>" required class="mt-1 form-input">
                        </div>

                        <div>
                            <label id="quantity_label" class="block text-sm font-medium text-gray-700">Quantité *</label>
                            <input type="number" name="quantity" id="quantity" required min="1" class="mt-1 form-input" placeholder="ex: 50" data-original-type="number">
                        </div>
                        <div class="gap-2 items-center hidden" id="valueDiv">
                            <div>
                                <label id="unit_label" class="block text-sm font-medium text-gray-700">Valeur unitaire</label>
                                <input type="number" name="unit_value" id="unit_value" class="mt-1 form-input">
                            </div>
                            <div>
                                <label id="total_label" class="block text-sm font-medium text-gray-700">Valeur total</label>
                                <input type="number" name="total_value" id="total_value" class="mt-1 form-input">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Référence</label>
                            <input type="text" name="reference" id="reference" class="mt-1 form-input" placeholder="ex: BON-001">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Raison</label>
                            <input type="text" name="reason" id="reason" class="mt-1 form-input" placeholder="ex: Restock">
                        </div>

                        <div id="supplierContainer" class="hidden">
                            <label class="block text-sm font-medium text-gray-700">Fournisseur</label>
                            <select name="supplier_id" id="supplier_id" class="mt-1 form-input">
                                <option value="">-- Aucun --</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?php echo $supplier['id']; ?>" <?= $supplier['id'] == 1 ? 'selected' : '' ?>>
                                        <?php echo escape($supplier['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="md:col-span-3">
                            <label class="block text-sm font-medium text-gray-700">Notes</label>
                            <textarea name="notes" id="notes" rows="2" class="mt-1 form-input" placeholder="Notes supplémentaires..."></textarea>
                        </div>

                        <div class="md:col-span-3 flex gap-2 flex-col md:flex-row">

                            <button type="submit" class="flex-1 md:flex-none bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded">
                                Enregistrer
                            </button>
                            <button type="button" onclick="hidemouvmentForm()" class="flex-1 md:flex-none px-4 py-2 border rounded hover:bg-gray-100">
                                Annuler
                            </button>
                        </div>
                    </div>
                </form>

                <!-- update mouvement date -->
                <?php if (can('mouvment.editDate')): ?>
                    <form action="" id="updateMouvmentDateForm" method="POST" class="mt-6 border-t pt-4 hidden">
                        <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                        <input type="hidden" name="action" value="update_mouvment_date">
                        <input type="hidden" name="mouvment_id" id="mouvment_id" value="">
                        <div class="flex flex-col md:flex-row md:items-end gap-4 mt-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Date *</label>
                                <input type="date" name="date" id="update_date" max="<?php echo date('Y-m-d'); ?>" required class="mt-1 form-input w-full">
                            </div>
                            <button type="submit" class="btn-primary">
                                Mettre à jour la date de tous les mouvements
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Desktop table view -->
        <div class=" bg-white rounded shadow overflow-x-auto">
            <table class="table text-sm">
                <thead class="bg-gray-50 border-b">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">Produit</th>
                        <th class="px-4 py-3 text-center font-semibold">Type</th>
                        <th class="px-4 py-3 text-center font-semibold">Quantité</th>
                        <th class="px-4 py-3 text-center font-semibold">Stock avant</th>
                        <th class="px-4 py-3 text-center font-semibold">Stock après</th>
                        <th class="px-4 py-3 text-left font-semibold">Valeur unitaire</th>
                        <!-- <th class="px-4 py-3 text-left font-semibold">Utilisateur</th> -->
                        <th class="px-4 py-3 text-left font-semibold">Date</th>
                        <th class="px-4 py-3 text-left font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php foreach ($mouvments as $mouvment): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <strong><?php echo escape($mouvment['product_name']); ?></strong>
                                <br><small class="text-gray-500"><?php echo escape($mouvment['sku']); ?></small>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <?php
                                $type = $mouvment['type'];
                                if ($type === 'in') {
                                    echo '<span class="bg-green-100 text-green-800 px-2 py-1 rounded text-xs font-semibold"><i class="bi bi-arrow-down-circle-fill mr-1"></i>Entrée</span>';
                                } elseif ($type === 'out') {
                                    echo '<span class="bg-red-100 text-red-800 px-2 py-1 rounded text-xs font-semibold"><i class="bi bi-arrow-up-circle-fill mr-1"></i>Sortie</span>';
                                } elseif ($type === 'adjustment') {
                                    echo '<span class="bg-yellow-100 text-yellow-800 px-2 py-1 rounded text-xs font-semibold"><i class="bi bi-tools mr-1"></i>Ajustement</span>';
                                } elseif ($type === 'inventory') {
                                    echo '<span class="bg-blue-100 text-blue-800 px-2 py-1 rounded text-xs font-semibold"><i class="bi bi-bar-chart mr-1"></i>Inventaire</span>';
                                } elseif ($type === 'initial') {
                                    echo '<span class="bg-purple-100 text-purple-800 px-2 py-1 rounded text-xs font-semibold"><i class="bi bi-box-seam mr-1"></i>Initial</span>';
                                } else {
                                    echo '<span class="bg-gray-100 text-gray-800 px-2 py-1 rounded text-xs font-semibold">?</span>';
                                }
                                ?>
                            </td>
                            <td class="px-4 py-3 text-center font-semibold"><?php echo $mouvment['quantity']; ?></td>
                            <td class="px-4 py-3 text-center font-semibold"><?php echo $mouvment['old_stock']; ?></td>
                            <td class="px-4 py-3 text-center font-semibold"><?php echo $mouvment['new_stock']; ?></td>
                            <td class="px-4 py-3 text-center font-semibold"><?php echo formatPrice($mouvment['unit_value']); ?></td>
                            <td class="px-4 py-3 text-gray-600"><?php echo $mouvment['date'] ?? formatDate($mouvment['created_at'], 'd/m/Y H:i'); ?></td>
                            <td class="px-4 py-3">
                                <button onclick="viewMouvmentDetails(<?php echo htmlspecialchars(json_encode($mouvment), ENT_QUOTES, 'UTF-8'); ?>)" class="text-blue-600 hover:text-blue-800 text-sm">
                                    <i class="bi bi-eye-fill mr-1"></i>Voir
                                </button>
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
        // Exporter les mouvements en PDF via Dompdf (conserve les mêmes filtres que le formulaire)
        document.getElementById('exportmouvmentsBtn').addEventListener('click', function() {
            const form = this.closest('form');
            const params = new URLSearchParams(new FormData(form));
            const url = 'api/mouvments_report.php?' + params.toString();
            window.open(url, '_blank');
        });

        function formatDateForInput(dateStr) {
            const date = new Date(dateStr);
            if (isNaN(date.getTime())) return '';
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');
            return `${year}-${month}-${day}`;
        }

        function mouvTypeToDisplay(type) {
            switch (type) {
                case 'in':
                    return 'Entrée';
                case 'out':
                    return 'Sortie';
                case 'adjustment':
                    return 'Ajustement';
                case 'inventory':
                    return 'Inventaire';
                case 'initial':
                    return 'Initial';
                default:
                    return type;
            }
        }

        function resetmouvmentForm() {
            const form = document.getElementById('mouvmentFormInline');
            const updateMouvmentDateForm = document.getElementById('updateMouvmentDateForm');
            form.reset();
            if (updateMouvmentDateForm) {
                updateMouvmentDateForm.reset();
            }
            const valueDiv = document.getElementById('valueDiv');
            if (valueDiv) {
                valueDiv.classList.add('hidden');
                valueDiv.classList.remove('flex');
            }
            updateMouvmentDateForm.style.display = 'none';
            document.getElementById('product_div').style.display = 'block';
            document.getElementById('mouvment_type').style.display = 'block';
            document.getElementById('mouvment_type_display').classList.add('hidden');
            document.getElementById('product_name_display').classList.add('hidden');
            document.getElementById('product_name_display').value = '';
            document.getElementById('mouvment_type').value = '';
            document.getElementById('quantity').value = '1';
            document.getElementById('reason').value = '';
            document.getElementById('supplier_id').value = '';
            document.getElementById('reference').value = '';
            // document.getElementById('date').value = new Date("Y-m-d");

            // Désactiver les champs en mode lecture seule
            document.getElementById('quantity').removeAttribute('readonly', 'readonly');
            document.getElementById('reason').removeAttribute('readonly', 'readonly');
            document.getElementById('supplier_id').removeAttribute('disabled', 'disabled');
            document.getElementById('reference').removeAttribute('readonly', 'readonly');
            document.getElementById('date').removeAttribute('readonly', 'readonly');
            document.getElementById('notes').removeAttribute('readonly', 'readonly');

            // Masquer le bouton de soumission
            const submitButton = document.querySelector('#mouvmentFormInline button[type="submit"]');
            if (submitButton) {
                submitButton.style.display = 'block';
            }
        }

        function showmouvmentFormForCreate() {
            resetmouvmentForm();
            updatemouvmentForm();
            const c = document.getElementById('mouvmentFormContainer');
            ['product_id', 'mouvment_type', 'quantity', 'reference', 'reason', 'supplier_id', 'notes'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = id === 'mouvment_type' ? 'in' : '';
            });

            // Prefill reference with generated value (editable)
            const productId = document.getElementById('product_id') ? document.getElementById('product_id').value : '';
            fetch('mouvments.php?generate_reference=1&type=' + encodeURIComponent('in') + '&product_id=' + encodeURIComponent(productId))
                .then(res => res.json())
                .then(data => {
                    if (data && data.reference) {
                        const refEl = document.getElementById('reference');
                        if (refEl) refEl.value = data.reference;
                    }
                }).catch(() => {});

            c.classList.remove('hidden');
            window.scrollTo({
                top: c.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function hidemouvmentForm() {
            document.getElementById('mouvmentFormContainer').classList.add('hidden');
        }

        function updatemouvmentForm() {
            const mouvmentType = document.getElementById('mouvment_type').value;
            const supplierContainer = document.getElementById('supplierContainer');
            const quantityLabel = document.getElementById('quantity_label');
            const quantityInput = document.getElementById('quantity');

            // Afficher/masquer le champ fournisseur selon le type
            if (mouvmentType === 'in') {
                supplierContainer.classList.remove('hidden');
            } else {
                supplierContainer.classList.add('hidden');
            }

            // Changer le label et placeholder pour les ajustements
            if (mouvmentType === 'adjustment') {
                quantityLabel.textContent = 'Écart *';
                quantityInput.placeholder = 'ex: +5 ou -10';
                // Changer le type à text avec pattern pour forcer le signe
                quantityInput.type = 'text';
                quantityInput.pattern = '[+-]\\d+';
                quantityInput.removeAttribute('min');
                quantityInput.removeAttribute('max');
                // Message d'aide
                quantityInput.title = 'Entrez un nombre avec le signe + ou - (ex: +5, -10)';
            } else {
                quantityLabel.textContent = 'Quantité *';
                quantityInput.placeholder = 'ex: 50';
                // Remettre au type number avec min pour les autres types
                quantityInput.type = 'number';
                quantityInput.removeAttribute('pattern');
                quantityInput.setAttribute('min', '1');
                quantityInput.title = '';
            }
        }

        // Afficher les détails d'un mouvement dans le formulaire (fonction à implémenter)
        function viewMouvmentDetails(mouvment) {
            // formulaire de création réutilisé pour afficher les détails (en mode lecture seule)
            const c = document.getElementById('mouvmentFormContainer');
            const mouvmentType = document.getElementById('mouvment_type').value;
            const supplierContainer = document.getElementById('supplierContainer');
            const updateMouvmentDateForm = document.getElementById('updateMouvmentDateForm');
            const valueDiv = document.getElementById('valueDiv');
            if (valueDiv) {
                valueDiv.classList.remove('hidden');
                valueDiv.classList.add('flex');
                document.getElementById('unit_value').value = mouvment.unit_value;
                document.getElementById('total_value').value = mouvment.unit_value * mouvment.quantity;
            }
            console.log(mouvment);
            if (updateMouvmentDateForm) {
                updateMouvmentDateForm.style.display = 'block';
                document.getElementById('mouvment_id').value = mouvment.id;
                document.getElementById('update_date').value = formatDateForInput(mouvment.date || mouvment.created_at);
            }
            document.getElementById('product_div').style.display = 'none';
            document.getElementById('mouvment_type').style.display = 'none';
            document.getElementById('product_name_display').classList.remove('hidden');
            document.getElementById('product_name_display').value = mouvment.product_name;
            document.getElementById('mouvment_type_display').classList.remove('hidden');
            document.getElementById('mouvment_type_display').value = mouvTypeToDisplay(mouvment.type);
            document.getElementById('mouvment_type').value = mouvment.type;
            document.getElementById('quantity').value = mouvment.quantity;
            document.getElementById('reason').value = mouvment.reason;
            document.getElementById('notes').value = mouvment.notes;
            if (mouvmentType === 'in') {
                supplierContainer.classList.remove('hidden');
                document.getElementById('supplier_id').value = mouvment.supplier_id;
            } else {
                supplierContainer.classList.add('hidden');
            }

            document.getElementById('reference').value = mouvment.reference;
            document.getElementById('date').value = formatDateForInput(mouvment.date || mouvment.created_at);

            // Désactiver les champs en mode lecture seule
            document.getElementById('mouvment_type_display').setAttribute('readonly', 'readonly');
            document.getElementById('quantity').setAttribute('readonly', 'readonly');
            document.getElementById('reason').setAttribute('readonly', 'readonly');
            document.getElementById('supplier_id').setAttribute('disabled', 'disabled');
            document.getElementById('reference').setAttribute('readonly', 'readonly');
            document.getElementById('date').setAttribute('readonly', 'readonly');
            document.getElementById('notes').setAttribute('readonly', 'readonly');
            document.getElementById('product_name_display').setAttribute('readonly', 'readonly');

            // Masquer le bouton de soumission
            const submitButton = document.querySelector('#mouvmentFormInline button[type="submit"]');
            if (submitButton) {
                submitButton.style.display = 'none';
            }
            c.classList.remove('hidden');
            window.scrollTo({
                top: c.offsetTop - 20,
                behavior: 'smooth'
            });

        }

        // Initialiser au chargement
        document.addEventListener('DOMContentLoaded', function() {
            const mouvmentTypeSelect = document.getElementById('mouvment_type');
            const mouvmentForm = document.getElementById('mouvmentFormInline');

            mouvmentTypeSelect.addEventListener('change', updatemouvmentForm);
            updatemouvmentForm();

            // Valider le formulaire avant la soumission
            if (mouvmentForm) {
                mouvmentForm.addEventListener('submit', function(e) {
                    const mouvmentType = document.getElementById('mouvment_type').value;
                    const quantityValue = document.getElementById('quantity').value.trim();

                    if (mouvmentType === 'adjustment') {
                        // Pour les ajustements, vérifier que la valeur commence par + ou -
                        if (!/^[+-]\d+$/.test(quantityValue)) {
                            e.preventDefault();
                            alert('Pour un ajustement, vous devez entrer une valeur signée (ex: +5 ou -10)');
                            return false;
                        }
                    } else {
                        // Pour les autres types, vérifier que la valeur est positive
                        const qty = parseInt(quantityValue, 10);
                        if (isNaN(qty) || qty <= 0) {
                            e.preventDefault();
                            alert('La quantité doit être un nombre positif');
                            return false;
                        }
                    }
                });
            }
        });
    </script>
</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = 'Mouvements - ' . APP_NAME;
include 'views/layout.php';
?>