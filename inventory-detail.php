<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/helpers/functions.php';
require_once __DIR__ . '/models/Inventory.php';
require_once 'helpers/page_access_middleware.php';
enforce_permission('inventory.session.view');
enforce_permission('inventory.session.create');
// Vérification CSRF et authentification
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$message = '';
$messageType = 'success';
$detailId = (int)($_GET['id'] ?? 0);
$sessionId = (int)($_GET['session'] ?? 0);

$inventoryModel = new Inventory($pdo);
$detail = null;
$session = null;

// Audit service for traceability
require_once 'services/AuditLogService.php';
$__auditService = new AuditLogService($pdo);

try {
    // Récupérer la session et le détail
    $sessionData = $inventoryModel->getSession($sessionId);
    if (!$sessionData) {
        $message = "Session non trouvée (ID: $sessionId)";
        $messageType = 'error';
    } else {
        $session = $sessionData;

        // Vérifier que le détail appartient à cette session
        $detailData = $inventoryModel->getDetail($detailId);
        if (!$detailData) {
            $message = "Détail non trouvé (ID: $detailId)";
            $messageType = 'error';
        } elseif ($detailData['session_id'] != $sessionId) {
            $message = "Ce détail n'appartient pas à cette session";
            $messageType = 'error';
        } else {
            $detail = $detailData;
        }
    }

    // Traitement du formulaire POST
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Vérifier CSRF
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            throw new Exception('Token CSRF invalide');
        }

        // Empêcher la modification si la session est clôturée
        if ($session['status'] === 'validated') {
            throw new Exception('Impossible de modifier un inventaire clôturé');
        }

        $actualQuantity = (int)($_POST['actual_quantity'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');

        if ($actualQuantity < 0) {
            throw new Exception('La quantité réelle ne peut pas être négative');
        }

        // Vérifier si une raison est requise en cas d'écart
        $theoreticalQty = (int)$detail['theoretical_quantity'];
        if ($actualQuantity != $theoreticalQty && empty($reason)) {
            throw new Exception('Une raison est requise en cas d\'écart');
        }
        enforce_permission('inventory.session.update');
        // capture old detail for audit
        $oldDetail = $inventoryModel->getDetail($detailId);
        // Enregistrer l'inventorisation
        $ok = $inventoryModel->recordProductInventory($detailId, $actualQuantity, $reason);
        if ($ok) {
            // fetch new detail
            $newDetail = $inventoryModel->getDetail($detailId);
            try {
                $__auditService->logAction(getCurrentUser(), 'update', 'inventory', 'Inventorisation d\'un produit', 'inventory_details', $detailId, $oldDetail ?: null, $newDetail ?: null);
            } catch (Exception $e) {
                error_log('Audit logging failed: ' . $e->getMessage());
            }

            // Rediriger vers la session avec message
            header('Location: inventory-session.php?id=' . $sessionId . '&success=inventorie');
            exit;
        } else {
            throw new Exception('Erreur lors de l\'enregistrement de l\'inventaire');
        }
    }
} catch (Exception $e) {
    $message = $e->getMessage();
    $messageType = 'error';
}

// Démarrer le buffer de sortie pour la mise en page
ob_start();
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventoriser un produit - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <!-- Messages -->
        <?php if ($message) {
            displayMsg($message, $messageType);
        } ?>

        <!-- En-tête -->
        <div class="max-w-2xl mx-auto">
            <a href="inventory-session?id=<?php echo $sessionId; ?>" class="text-blue-600 hover:underline mb-4 inline-block">
                <i class="bi bi-arrow-left-circle-fill mr-2"></i> Retour à la session
            </a>

            <h1 class="text-3xl font-bold text-gray-800 mb-2">Inventoriser un produit</h1>
            <?php if ($session): ?>
                <p class="text-gray-600 mb-8">Session <?php echo htmlspecialchars($session['session_number']); ?></p>
            <?php endif; ?>
        </div>

        <!-- Formulaire -->
        <?php if ($detail && $session): ?>
            <div class="max-w-2xl mx-auto bg-white rounded-lg shadow p-8">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8 pb-8 border-b">
                    <!-- Informations du produit -->
                    <div>
                        <h2 class="text-lg font-bold text-gray-800 mb-4">Produit</h2>
                        <div class="space-y-3">
                            <div>
                                <label class="block text-sm font-semibold text-gray-700">Nom</label>
                                <p class="text-lg font-bold text-gray-800"><?php echo htmlspecialchars($detail['name']); ?></p>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-gray-700">Code (SKU)</label>
                                <p class="text-gray-700"><?php echo htmlspecialchars($detail['sku']); ?></p>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-gray-700">Famille</label>
                                <p class="text-gray-700"><?php echo htmlspecialchars($detail['family_name']); ?></p>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-gray-700">Unité</label>
                                <p class="text-gray-700"><?php echo htmlspecialchars($detail['unit_symbol'] ?? '-'); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Informations du stock -->
                    <div>
                        <h2 class="text-lg font-bold text-gray-800 mb-4">Stock</h2>
                        <div class="space-y-4">
                            <div class="bg-blue-50 rounded-lg p-4 border-l-4 border-blue-500">
                                <label class="block text-sm font-semibold text-blue-800">Stock théorique</label>
                                <p class="text-2xl font-bold text-blue-700"><?php echo $detail['theoretical_quantity']; ?> <?php echo htmlspecialchars($detail['unit_symbol'] ?? ''); ?></p>
                            </div>
                            <div id="discrepancyInfo" class="hidden bg-yellow-50 rounded-lg p-4 border-l-4 border-yellow-500">
                                <label class="block text-sm font-semibold text-yellow-800">Écart détecté</label>
                                <p id="discrepancyAmount" class="text-2xl font-bold text-yellow-700"></p>
                                <p class="text-xs text-yellow-700 mt-1">Une raison est requise</p>
                            </div>
                            <div id="conformInfo" class="hidden bg-green-50 rounded-lg p-4 border-l-4 border-green-500">
                                <label class="block text-sm font-semibold text-green-800"><i class="bi bi-check-circle-fill text-green-600 mr-2"></i> Quantité conforme</label>
                                <p class="text-lg font-bold text-green-700">Stock correct</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Formulaire de saisie -->
                <?php if (can('inventory.session.update')): ?>
                    <form method="POST" class="space-y-6">
                        <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">

                        <div>
                            <label for="actual_quantity" class="block text-sm font-semibold text-gray-700 mb-2">
                                Quantité réelle
                                <span class="text-red-600">*</span>
                            </label>
                            <input type="number" id="actual_quantity" name="actual_quantity" min="0" required
                                value="<?php echo (int)$detail['actual_quantity'] > 0 ? $detail['actual_quantity'] : ''; ?>"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                placeholder="Ex: 45">
                            <p class="mt-2 text-sm text-gray-600">Saisissez la quantité réelle trouvée lors de l'inventaire</p>
                        </div>

                        <div id="reasonContainer" class="hidden">
                            <label for="reason" class="block text-sm font-semibold text-gray-700 mb-2">
                                Raison de l'écart
                                <span class="text-red-600">*</span>
                            </label>
                            <textarea id="reason" name="reason" rows="4" required
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                placeholder="Expliquez l'écart détecté..."></textarea>
                            <p class="mt-2 text-sm text-gray-600">Casse, perte, surstock, erreur, etc.</p>
                        </div>

                        <!-- Boutons d'action -->
                        <div class="flex gap-3 pt-6 border-t">
                            <button type="submit" class="flex-1 bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded-lg transition">
                                <i class="bi bi-check-circle-fill mr-2"></i> Inventoriser
                            </button>
                            <a href="inventory-session?id=<?php echo $sessionId; ?>" class="flex-1 text-center bg-gray-200 hover:bg-gray-300 text-gray-800 font-bold py-2 px-4 rounded-lg transition">
                                <i class="bi bi-x-circle-fill mr-2"></i> Annuler
                            </a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="max-w-2xl mx-auto">
                <div class="bg-red-50 border border-red-200 rounded-lg p-6">
                    <p class="text-red-800"><i class="bi bi-exclamation-circle-fill mr-2"></i> Impossible de charger le formulaire. Vérifiez que la session et le produit existent.</p>
                    <a href="inventory.php" class="mt-4 inline-block text-blue-600 hover:underline">Retour aux inventaires</a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($detail && $session): ?>
        <script>
            (function() {
                const theoreticalQty = <?php echo (int)$detail['theoretical_quantity']; ?>;
                const actualInput = document.getElementById('actual_quantity');
                const reasonContainer = document.getElementById('reasonContainer');
                const reasonField = document.getElementById('reason');
                const discrepancyInfo = document.getElementById('discrepancyInfo');
                const discrepancyAmount = document.getElementById('discrepancyAmount');
                const conformInfo = document.getElementById('conformInfo');

                function updateDisplay() {
                    const actualValue = actualInput.value.trim();
                    if (actualValue === '') {
                        reasonContainer.classList.add('hidden');
                        discrepancyInfo.classList.add('hidden');
                        conformInfo.classList.add('hidden');
                        if (reasonField) {
                            reasonField.removeAttribute('required');
                            reasonField.value = '';
                        }
                        return;
                    }

                    const actual = parseInt(actualValue, 10);
                    if (isNaN(actual)) {
                        reasonContainer.classList.add('hidden');
                        discrepancyInfo.classList.add('hidden');
                        conformInfo.classList.add('hidden');
                        if (reasonField) {
                            reasonField.removeAttribute('required');
                        }
                        return;
                    }

                    const difference = actual - theoreticalQty;

                    if (difference === 0) {
                        // Conforme
                        reasonContainer.classList.add('hidden');
                        discrepancyInfo.classList.add('hidden');
                        conformInfo.classList.remove('hidden');
                        if (reasonField) {
                            reasonField.removeAttribute('required');
                            reasonField.value = '';
                        }
                    } else {
                        // Écart détecté
                        reasonContainer.classList.remove('hidden');
                        conformInfo.classList.add('hidden');
                        discrepancyInfo.classList.remove('hidden');

                        if (difference > 0) {
                            discrepancyAmount.textContent = '+' + difference + ' ' + '<?php echo htmlspecialchars($detail['unit_symbol'] ?? ''); ?>';
                            discrepancyAmount.className = 'text-2xl font-bold text-green-700';
                        } else {
                            discrepancyAmount.textContent = difference + ' ' + '<?php echo htmlspecialchars($detail['unit_symbol'] ?? ''); ?>';
                            discrepancyAmount.className = 'text-2xl font-bold text-red-700';
                        }

                        if (reasonField) {
                            reasonField.setAttribute('required', 'required');
                        }
                    }
                }

                actualInput.addEventListener('input', updateDisplay);
                actualInput.addEventListener('change', updateDisplay);

                // Validation supplémentaire au submit
                const form = document.querySelector('form');
                if (form) {
                    form.addEventListener('submit', function(e) {
                        const actualValue = actualInput.value.trim();
                        if (actualValue === '') {
                            return; // La validation HTML5 handle
                        }

                        const actual = parseInt(actualValue, 10);
                        if (isNaN(actual)) {
                            return;
                        }

                        const difference = actual - theoreticalQty;
                        if (difference !== 0) {
                            if (!reasonField || !reasonField.value.trim()) {
                                e.preventDefault();
                                alert('Veuillez fournir une raison pour l\'écart détecté.');
                                if (reasonField) reasonField.focus();
                            }
                        }
                    });
                }

                // Initialiser le display au chargement
                updateDisplay();
            })();
        </script>
    <?php endif; ?>

</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = 'Inventoriser un produit - ' . APP_NAME;
include 'views/layout.php';
?>