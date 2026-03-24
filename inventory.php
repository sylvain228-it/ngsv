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

$message = '';
$messageType = 'info';

// Créer une session d'inventaire
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_session') {
    enforce_permission('inventory.session.create');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = "Erreur de sécurité";
        $messageType = 'error';
    } else {
        $message = '';
        $sessionName = sanitize($_POST['session_name'] ?? '');
        $sessionNotes = sanitize($_POST['session_notes'] ?? '');

        $startDate = (isset($_POST['start_date']) && $_POST['start_date'] !== '') ? $_POST['start_date'] : null;

        if (!$startDate || empty($sessionName)) {
            $message = "Veuillez fournir une date valide et un nom de la session";
            $messageType = 'error';
        } else if (!strtotime($startDate)) {
            $message = 'La date n\'est pas valide';
            $messageType = 'error';
        } else if ($startDate > date('Y-m-d')) {
            $message = 'La date ne peut pas être dans le futur';
            $messageType = 'error';
        } else {
            $sessionId = $inventoryModel->createSession([
                'start_date' => $startDate,
                'name' => $sessionName,
                'user_id' => getCurrentUser(),
                'notes' => $sessionNotes
            ]);

            if ($sessionId) {
                // fetch created session for audit
                $stmt = $pdo->prepare("SELECT * FROM inventory_sessions WHERE id = ?");
                $stmt->execute([$sessionId]);
                $created = $stmt->fetch(PDO::FETCH_ASSOC);
                try {
                    $__auditService->logAction(getCurrentUser(), 'create', 'inventory', 'Création de session d\'inventaire', 'inventory_sessions', $sessionId, null, $created ?? ['start_date' => $startDate, 'name' => $sessionName]);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }

                $message = "Session créée avec succès";
                $messageType = 'success';
                header("Location: " . BASE_URL . "/inventory-session.php?id=" . $sessionId);
                exit;
            } else {
                $message = "Erreur lors de la création de la session";
                $messageType = 'error';
            }
        }
    }
}

// Supprimer une session d'inventaire
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_session') {
    enforce_permission('inventory.session.delete');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $message = "Erreur de sécurité";
        $messageType = 'error';
    } else {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        if ($sessionId && $inventoryModel->deleteSession($sessionId)) {
            // capture deleted session for audit
            $stmt = $pdo->prepare("SELECT * FROM inventory_sessions WHERE id = ?");
            $stmt->execute([$sessionId]);
            $before = $stmt->fetch(PDO::FETCH_ASSOC);
            try {
                $__auditService->logAction(getCurrentUser(), 'delete', 'inventory', 'Suppression de session d\'inventaire', 'inventory_sessions', $sessionId, $before ?: null, null);
            } catch (Exception $e) {
                error_log('Audit logging failed: ' . $e->getMessage());
            }

            $message = "Session d'inventaire supprimée avec succès";
            $messageType = 'success';
        } else {
            $message = "Impossible de supprimer cette session (vérifiez que le statut est en Brouillon)";
            $messageType = 'error';
        }
    }
}

$sessions = $inventoryModel->getSessions();

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventaire - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <!-- Messages -->
        <?php if ($message): ?>
            <?php displayMsg($message, $messageType); ?>
        <?php endif; ?>

        <!-- En-tête -->
        <div class="flex flex-col sm:flex-row gap-2 justify-between items-center mb-8">
            <h1 class="text-3xl font-bold text-gray-800">Sessions d'inventaire</h1>
            <?php if (can('inventory.session.create')): ?>
                <button onclick="toggleCreateForm()" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg">
                    <i class="bi bi-plus"></i> Nouvelle session
                </button>
            <?php endif; ?>
        </div>

        <!-- Formulaire de création (caché par défaut) -->
        <?php if (can('inventory.session.create')): ?>
            <div id="createFormContainer" class="bg-white rounded-lg shadow p-6 mb-8 hidden">
                <h2 class="text-xl font-bold mb-4">Créer une nouvelle session d'inventaire</h2>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="create_session">

                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Nom de la session *</label>
                            <input type="text" name="session_name" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" placeholder="Ex: Inventaire février 2026">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Notes (optionnel)</label>
                            <input type="text" name="session_notes" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" placeholder="Notes supplémentaires">
                        </div>
                        <!-- date -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Date du début *</label>
                            <input type="date" value="<?php echo date('Y-m-d'); ?>" name="start_date" id="start_date" max="<?php echo date('Y-m-d'); ?>" required class="mt-1 form-input">
                        </div>
                    </div>

                    <div class="flex gap-2">
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-6 rounded-lg">
                            <i class="bi bi-check"></i> Créer la session
                        </button>
                        <button type="button" onclick="toggleCreateForm()" class="bg-gray-300 hover:bg-gray-400 text-gray-800 font-bold py-2 px-6 rounded-lg">
                            Annuler
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- Sessions -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <?php foreach ($sessions as $session): ?>
                <div class="bg-white rounded-lg shadow p-6 hover:shadow-lg transition">
                    <div class="flex justify-between items-start mb-4">
                        <div>
                            <h3 class="text-lg font-bold"><?php echo escape($session['session_number']); ?></h3>
                            <p class="text-sm text-gray-600">Créée par <?php echo escape($session['user_name']); ?></p>
                        </div>
                        <span class="px-2 py-1 rounded text-xs font-semibold 
                            <?php
                            $statusColors = [
                                'draft' => 'bg-gray-100 text-gray-800',
                                'in_progress' => 'bg-blue-100 text-blue-800',
                                'completed' => 'bg-green-100 text-green-800',
                                'validated' => 'bg-purple-100 text-purple-800'
                            ];
                            echo $statusColors[$session['status']] ?? 'bg-gray-100 text-gray-800';
                            ?>">
                            <?php
                            $statusLabels = [
                                'draft' => 'Brouillon',
                                'in_progress' => 'En cours',
                                'completed' => 'Complétée',
                                'validated' => 'Validée'
                            ];
                            echo $statusLabels[$session['status']] ?? 'Inconnu';
                            ?>
                        </span>
                    </div>

                    <div class="space-y-2 text-sm mb-4">
                        <p><strong>Créée:</strong> <?php echo formatDate($session['created_at'], 'd/m/Y H:i'); ?></p>
                        <?php if ($session['start_date']): ?>
                            <p><strong>Débutée:</strong> <?php echo formatDate($session['start_date'], 'd/m/Y'); ?></p>
                        <?php endif; ?>
                        <?php if ($session['end_date']): ?>
                            <p><strong>Terminée:</strong> <?php echo formatDate($session['end_date'], 'd/m/Y'); ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="flex gap-2">
                        <?php if (can('inventory.session.view')): ?>
                            <a href="inventory-session?id=<?php echo $session['id']; ?>" class="flex-1 text-center bg-blue-600 hover:bg-blue-700 text-white py-2 px-4 rounded text-sm">
                                Voir détails
                            </a>
                        <?php endif; ?>
                        <?php if ($session['status'] === 'draft' && can('inventory.session.delete')): ?>
                            <form method="POST" class="flex-1" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer cette session ? Cette action est irréversible.');">
                                <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                <input type="hidden" name="action" value="delete_session">
                                <input type="hidden" name="session_id" value="<?php echo $session['id']; ?>">
                                <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white py-2 px-4 rounded text-sm">
                                    <i class="bi bi-trash"></i> Supprimer
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (count($sessions) === 0): ?>
            <div class="bg-gray-100 rounded-lg p-8 text-center">
                <p class="text-gray-600">Aucune session d'inventaire créée</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function toggleCreateForm() {
            const container = document.getElementById('createFormContainer');
            if (container.classList.contains('hidden')) {
                container.classList.remove('hidden');
                window.scrollTo({
                    top: container.offsetTop - 20,
                    behavior: 'smooth'
                });
            } else {
                container.classList.add('hidden');
            }
        }
    </script>
</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = 'Sessions d\'inventaire - ' . APP_NAME;
include 'views/layout.php';
?>