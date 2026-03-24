<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireRole([ROLE_ADMIN, ROLE_MANAGER]);
require_once 'helpers/page_access_middleware.php';
enforce_permission('inventory.session.view');
require_once 'models/Inventory.php';
require_once 'models/Product.php';

$inventoryModel = new Inventory($pdo);
$productModel = new Product($pdo);

// Audit service for traceability
require_once 'services/AuditLogService.php';
$__auditService = new AuditLogService($pdo);

$sessionId = intval($_GET['id'] ?? 0);

if ($sessionId <= 0) {
    header("Location: " . BASE_URL . "/inventaire");
    exit;
}

$session = $inventoryModel->getSession($sessionId);
if (!$session) {
    header("Location: " . BASE_URL . "/inventaire");
    exit;
}

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

$stats = $inventoryModel->getSessionStats($sessionId);
$allInventoried = $inventoryModel->allProductsInventoried($sessionId);
$message = '';
$messageType = 'info';

// Search and state filter (GET)
$search = trim(sanitize($_GET['q'] ?? ''));
$allowedStates = ['all', 'inventoried', 'not_inventoried'];
$state = $_GET['state'] ?? 'all';
$stateFilter = in_array($state, $allowedStates) ? $state : 'all';

$totalDetails = $inventoryModel->countWithFilter($sessionId, $search, $stateFilter);
$details = $inventoryModel->getSessionDetails($sessionId, $offset, $limit, $search, $stateFilter);
$totalPages = ceil($totalDetails / $limit) ?: 1;


// Démarrer l'inventaire
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'start_session') {
    enforce_permission('inventory.session.update');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = "Erreur de sécurité";
        $messageType = 'error';
    } else {
        $before = $inventoryModel->getSession($sessionId);
        if ($inventoryModel->updateStatus($sessionId, 'in_progress')) {
            $after = $inventoryModel->getSession($sessionId);
            try {
                $__auditService->logAction(getCurrentUser(), 'update', 'inventory', 'Démarrage de la session d\'inventaire', 'inventory_sessions', $sessionId, $before ?? null, $after ?? null);
            } catch (Exception $e) {
                error_log('Audit logging failed: ' . $e->getMessage());
            }

            $message = "Session démarrée";
            $messageType = 'success';
            header("Refresh:0");
        }
    }
}

// Clôturer l'inventaire (validation)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'close_session') {
    enforce_permission('inventory.session.close');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = "Erreur de sécurité";
        $messageType = 'error';
    } else {
        if (!$allInventoried) {
            $message = "Tous les produits doivent être inventorieds avant de clôturer";
            $messageType = 'error';
        } else {
            $message = '';
            $finalNotes = sanitize($_POST['final_notes'] ?? '');
            $endDate = sanitize($_POST['end_date'] ?? '');

            if (empty($endDate)) {
                $message = "Veuillez fournir une date valide";
                $messageType = 'error';
            } else if (!strtotime($endDate)) {
                $message = 'La date n\'est pas valide';
                $messageType = 'error';
            } else if ($endDate > date('Y-m-d')) {
                $message = 'La date ne peut pas être dans le futur';
                $messageType = 'error';
            }
            if ($message == '') {
                $before = $inventoryModel->getSession($sessionId);
                if ($inventoryModel->validateSession($sessionId, $finalNotes)) {
                    $after = $inventoryModel->getSession($sessionId);
                    try {
                        $__auditService->logAction(getCurrentUser(), 'validate', 'inventory', 'Clôture et validation de la session d\'inventaire', 'inventory_sessions', $sessionId, $before ?? null, $after ?? null);
                    } catch (Exception $e) {
                        error_log('Audit logging failed: ' . $e->getMessage());
                    }

                    $message = "Session clôturée et validée avec succès";
                    $messageType = 'success';
                    header("Refresh:0");
                } else {
                    $message = "Erreur lors de la clôture";
                    $messageType = 'error';
                }
            }
        }
    }
}

?>


<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Session d'inventaire <?php echo escape($session['session_number']); ?> - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <!-- Messages -->
        <?php if ($message) {
            displayMsg($message, $messageType);
        } ?>

        <!-- En-tête -->
        <div class="flex justify-between items-start mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">Session d'inventaire</h1>
                <p class="text-gray-600 text-lg"><?php echo escape($session['session_number']); ?></p>
            </div>
            <span class="px-4 py-2 rounded-lg text-sm font-semibold 
                <?php
                $statusColors = [
                    'draft' => 'bg-gray-100 text-gray-800',
                    'in_progress' => 'bg-blue-100 text-blue-800',
                    'validated' => 'bg-green-100 text-green-800'
                ];
                echo $statusColors[$session['status']] ?? 'bg-gray-100 text-gray-800';
                ?>">
                <?php
                $statusLabels = [
                    'draft' => 'Brouillon',
                    'in_progress' => 'En cours',
                    'validated' => 'Clôturée'
                ];
                echo $statusLabels[$session['status']] ?? 'Inconnu';
                ?>
            </span>
        </div>

        <!-- Statistiques -->
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-8">
            <div class="bg-white rounded-lg shadow p-4">
                <p class="text-gray-600 text-sm">Total produits</p>
                <p class="text-2xl font-bold text-gray-800"><?php echo $stats['total_products'] ?? 0; ?></p>
            </div>
            <div class="bg-white rounded-lg shadow p-4">
                <p class="text-gray-600 text-sm">inventorieds</p>
                <p class="text-2xl font-bold text-green-600"><?php echo $stats['inventoried'] ?? 0; ?></p>
            </div>
            <div class="bg-white rounded-lg shadow p-4">
                <p class="text-gray-600 text-sm">En attente</p>
                <p class="text-2xl font-bold text-yellow-600"><?php echo $stats['not_inventoried'] ?? 0; ?></p>
            </div>
            <div class="bg-white rounded-lg shadow p-4">
                <p class="text-gray-600 text-sm">Conformes</p>
                <p class="text-2xl font-bold text-green-600"><?php echo $stats['conformes'] ?? 0; ?></p>
            </div>
            <div class="bg-white rounded-lg shadow p-4">
                <p class="text-gray-600 text-sm">Avec écart</p>
                <p class="text-2xl font-bold text-red-600"><?php echo $stats['with_discrepancies'] ?? 0; ?></p>
            </div>
        </div>

        <!-- Tableau des produits -->
        <div class="bg-white rounded-lg shadow mb-8">
            <div class="p-6 border-b">
                <h2 class="text-xl font-bold">Détail des produits</h2>
                <form method="GET" class="mt-4 flex flex-col md:flex-row md:items-center md:space-x-3">
                    <input type="hidden" name="id" value="<?php echo $sessionId; ?>">
                    <input type="text" name="q" value="<?php echo escape($search); ?>" placeholder="Rechercher par nom de produit"
                        class="w-full md:w-1/2 form-input" />
                    <select name="state" class="w-full md:w-1/4 px-3 py-2 border border-gray-300 rounded-lg">
                        <option value="all" <?php echo $stateFilter === 'all' ? 'selected' : ''; ?>>Tous</option>
                        <option value="not_inventoried" <?php echo $stateFilter === 'not_inventoried' ? 'selected' : ''; ?>>Non inventorisé</option>
                        <option value="inventoried" <?php echo $stateFilter === 'inventoried' ? 'selected' : ''; ?>>Inventorisé</option>
                    </select>
                    <div class="flex items-center space-x-2 mt-3 md:mt-0">
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-4 py-2 rounded-lg">Rechercher</button>
                        <?php if ($search !== '' || $stateFilter !== 'all'): ?>
                            <a href="inventory-session?id=<?php echo $sessionId; ?>" class="text-gray-600 hover:underline">Réinitialiser</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <?php if (can('inventory.item.view')): ?>
                <div class="overflow-x-auto">
                    <?php if (empty($details)): ?>
                        <div class="p-6 text-center text-gray-600">
                            <p class="font-semibold">Aucun produit trouvé</p>
                            <?php if ($search !== '' || $stateFilter !== 'all'): ?>
                                <p class="mt-2 text-sm">Essayez d'élargir vos critères ou <a href="inventory-session?id=<?php echo $sessionId; ?>" class="text-blue-600 hover:underline">réinitialisez</a> les filtres.</p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <table class="table text-sm">
                            <thead class="bg-gray-50 border-b">
                                <tr>
                                    <th class="px-6 py-3 text-left font-semibold">Produit</th>
                                    <th class="px-6 py-3 text-center font-semibold">Stock théorique</th>
                                    <th class="px-6 py-3 text-center font-semibold">Stock réel</th>
                                    <th class="px-6 py-3 text-center font-semibold">Écart</th>
                                    <th class="px-6 py-3 text-left font-semibold">État</th>
                                    <th class="px-6 py-3 text-left font-semibold">Note</th>
                                    <th class="px-6 py-3 text-center font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <?php foreach ($details as $detail): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4">
                                            <div class="font-semibold text-gray-800"><?php echo escape($detail['name']); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo escape($detail['sku']); ?></div>
                                        </td>
                                        <td class="px-6 py-4 text-center"><?php echo $detail['theoretical_quantity']; ?></td>
                                        <td class="px-6 py-4 text-center">
                                            <?php if ($detail['state'] === 'inventoried'): ?>
                                                <span class="font-semibold"><?php echo $detail['actual_quantity']; ?></span>
                                            <?php else: ?>
                                                <span class="text-gray-500">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 text-center font-semibold 
                                        <?php echo $detail['difference'] > 0 ? 'text-green-600' : ($detail['difference'] < 0 ? 'text-red-600' : 'text-gray-600'); ?>">
                                            <?php echo ($detail['difference'] > 0 ? '+' : '') . $detail['difference']; ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="px-2 py-1 rounded text-xs font-semibold 
                                            <?php echo $detail['state'] === 'inventoried' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'; ?>">
                                                <?php echo $detail['state'] === 'inventoried' ? 'Inventorisé' : 'Non inventorisé'; ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-600">
                                            <?php echo escape($detail['notes'] ?? ''); ?>
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <?php if ($session['status'] !== 'validated' && can('inventory.item.update')): ?>
                                                <a href="<?php echo BASE_URL; ?>/inventory-detail?id=<?php echo $detail['id']; ?>&session=<?php echo $sessionId; ?>"
                                                    class="text-blue-600 hover:underline font-semibold">
                                                    <?php echo $detail['state'] === 'inventoried' ? 'Modifier' : 'Inventoriser'; ?>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>

            <?php endif; ?>
        </div>
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="flex justify-center gap-2 mt-6 mb-4 flex-wrap">
                <?php
                $paginationParams = '';
                if ($search) $paginationParams .= '&search=' . urlencode($search);
                ?>
                <?php if ($page > 1): ?>
                    <a href="?id=<?= $sessionId ?>&page=1<?php echo $paginationParams; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm"><i class="bi bi-arrow-left-circle-fill mr-1"></i> Première</a>
                    <a href="?id=<?= $sessionId ?>&page=<?php echo $page - 1; ?><?php echo $paginationParams; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm">Précédente</a>
                <?php endif; ?>

                <span class="px-3 py-2 text-sm">Page <?php echo $page; ?>/<?php echo $totalPages; ?></span>

                <?php if ($page < $totalPages): ?>
                    <a href="?id=<?= $sessionId ?>&page=<?php echo $page + 1; ?><?php echo $paginationParams; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm">Suivante</a>
                    <a href="?id=<?= $sessionId ?>&page=<?php echo $totalPages; ?><?php echo $paginationParams; ?>" class="px-3 py-2 border rounded hover:bg-gray-100 text-sm">Dernière <i class="bi bi-arrow-right-circle-fill ml-1"></i></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Actions -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <!-- Messages d'action selon statut -->
                <?php if ($session['status'] === 'draft' && can('inventory.session.create')): ?>
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-6 mb-6">
                        <h3 class="text-lg font-bold text-blue-900 mb-2"><i class="bi bi-info-circle mr-2"></i>Prêt à démarrer</h3>
                        <p class="text-blue-800 mb-4">Cliquez sur "Démarrer l'inventaire" pour commencer la saisie des stocks. Une session d'inventaire contient <?php echo count($details); ?> produit(s) actif(s).</p>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                            <input type="hidden" name="action" value="start_session">
                            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg">
                                <i class="bi bi-play-circle-fill mr-2"></i> Démarrer l'inventaire
                            </button>
                        </form>
                    </div>
                <?php elseif ($session['status'] === 'in_progress'): ?>
                    <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-6 mb-6">
                        <h3 class="text-lg font-bold text-yellow-900 mb-2"><i class="bi bi-hourglass-split mr-2"></i>Inventaire en cours</h3>
                        <p class="text-yellow-800 mb-4">
                            <?php echo $stats['inventoried']; ?> produit(s) inventorisé(s) sur <?php echo $stats['total_products']; ?>.
                            <?php if (!$allInventoried): ?>
                                Complétez l'inventaire de tous les produits avant de clôturer.
                            <?php else: ?>
                                <strong><i class="bi bi-check-circle-fill text-green-500 mr-2"></i> Tous les produits sont inventorisés. Vous pouvez clôturer la session.</strong>
                            <?php endif; ?>
                        </p>
                        <?php if ($allInventoried && can('inventory.session.close')): ?>
                            <button onclick="toggleCloseForm()" class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded-lg">
                                <i class="bi bi-check-circle-fill mr-2"></i> Clôturer l'inventaire
                            </button>
                        <?php endif; ?>
                    </div>
                <?php elseif ($session['status'] === 'validated'): ?>
                    <div class="bg-green-50 border border-green-200 rounded-lg p-6 mb-6">
                        <h3 class="text-lg font-bold text-green-900 mb-2"><i class="bi bi-check2-circle mr-2"></i>Inventaire clôturé</h3>
                        <p class="text-green-800">
                            Cet inventaire a été clôturé le <?php echo formatDate($session['end_date'], 'd/m/Y à H:i'); ?>.
                        </p>
                        <?php if ($session['final_notes']): ?>
                            <p class="text-green-800 mt-3"><strong>Notes finales:</strong> <?php echo escape($session['final_notes']); ?></p>
                        <?php endif; ?>
                        <?php if (can('pdf.inventory.download')): ?>
                            <div class="mt-4">
                                <a href="api/inventory_report.php?id=<?php echo $sessionId; ?>" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg" target="_blank">
                                    <i class="bi bi-download mr-2"></i> Télécharger le rapport PDF
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-bold mb-4">Informations</h3>
                    <div class="space-y-3 text-sm">
                        <p><strong>Créée par:</strong> <?php echo escape($session['user_name']); ?></p>
                        <p><strong>Date de création:</strong> <?php echo formatDate($session['created_at'], 'd/m/Y H:i'); ?></p>
                        <?php if ($session['notes']): ?>
                            <p><strong>Notes:</strong> <?php echo escape($session['notes']); ?></p>
                        <?php endif; ?>
                    </div>

                    <a href="inventaires" class="block mt-6 text-center bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold py-2 px-4 rounded-lg">
                        <i class="bi bi-arrow-left-circle-fill mr-2"></i> Retour
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de clôture -->
    <?php if (can('inventory.session.close')): ?>
        <div id="closeFormContainer" class="fixed inset-0 bg-black bg-opacity-50 hidden flex items-center justify-center p-4 z-50">
            <div class="bg-white rounded-lg shadow-lg max-w-md w-full">
                <div class="p-6">
                    <h2 class="text-xl font-bold mb-4">Clôturer l'inventaire</h2>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                        <input type="hidden" name="action" value="close_session">

                        <!-- date -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Date de fin *</label>
                            <input type="date" value="<?php echo date('Y-m-d'); ?>" name="end_date" id="end_date" max="<?php echo date('Y-m-d'); ?>" required class="mt-1 form-input">
                        </div>

                        <div class="mb-4">
                            <label class="block text-sm font-semibold mb-2">Notes finales (optionnel)</label>
                            <textarea name="final_notes" rows="4" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-green-500" placeholder="Ajoutez des commentaires finaux..."></textarea>
                        </div>

                        <div class="flex gap-3">
                            <button type="submit" class="flex-1 bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded-lg">
                                <i class="bi bi-check-circle-fill mr-2"></i> Clôturer
                            </button>
                            <button type="button" onclick="toggleCloseForm()" class="flex-1 bg-gray-300 hover:bg-gray-400 text-gray-800 font-bold py-2 px-4 rounded-lg">
                                Annuler
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <script>
        function toggleCloseForm() {
            const modal = document.getElementById('closeFormContainer');
            modal.classList.toggle('hidden');
        }
    </script>

</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = 'Session d\'inventaire - ' . APP_NAME;
include 'views/layout.php';
?>