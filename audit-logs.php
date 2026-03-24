<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';
require_once 'models/AuditLogModel.php';

requireRole(ROLE_ADMIN);

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$start_date = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$end_date = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';
// $message = $_SESSION['message'] ?? null;
// $messageType = $_SESSION['message_type'] ?? 'info';
// Handle deletion of filtered results (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_filtered') {
    // CSRF
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        redirectWithMessage(BASE_URL . '/audit-logs', 'Jeton CSRF invalide.', 'error');
    }

    // Permission: require either explicit permission or admin role
    if (!can('logs.delete') && !hasRole(ROLE_ADMIN)) {
        redirectWithMessage(BASE_URL . '/audit-logs', 'Vous n\'êtes pas autorisé à supprimer des logs.', 'error');
    }

    // Use filters from POST when deleting (fallback to GET)
    $q = isset($_POST['q']) ? trim($_POST['q']) : $q;
    $start_date = isset($_POST['start_date']) ? trim($_POST['start_date']) : $start_date;
    $end_date = isset($_POST['end_date']) ? trim($_POST['end_date']) : $end_date;

    // Build delete WHERE and params (same logic as selection)
    $delWhere = [];
    $delParams = [];
    if ($q !== '') {
        $delWhere[] = "(
            COALESCE(u.username, '') LIKE :q1
            OR al.action LIKE :q2
            OR al.module LIKE :q3
            OR al.table_name LIKE :q4
            OR al.description LIKE :q5
            OR CAST(al.record_id AS CHAR) LIKE :q6
        )";
        $delParams['q1'] = '%' . $q . '%';
        $delParams['q2'] = '%' . $q . '%';
        $delParams['q3'] = '%' . $q . '%';
        $delParams['q4'] = '%' . $q . '%';
        $delParams['q5'] = '%' . $q . '%';
        $delParams['q6'] = '%' . $q . '%';
    }

    if ($start_date !== '' && $end_date !== '') {
        $delWhere[] = "(al.created_at BETWEEN :sd AND :ed)";
        $delParams['sd'] = $start_date . ' 00:00:00';
        $delParams['ed'] = $end_date . ' 23:59:59';
    } elseif ($start_date !== '') {
        $delWhere[] = "(al.created_at >= :sd)";
        $delParams['sd'] = $start_date . ' 00:00:00';
    } elseif ($end_date !== '') {
        $delWhere[] = "(al.created_at <= :ed)";
        $delParams['ed'] = $end_date . ' 23:59:59';
    }

    $delWhereSql = '';
    if (count($delWhere) > 0) $delWhereSql = 'WHERE ' . implode(' AND ', $delWhere);

    // Perform delete with JOIN to allow username-based filtering
    $deleteSql = "DELETE al FROM audit_logs al LEFT JOIN users u ON al.user_id = u.id $delWhereSql";
    $delStmt = $pdo->prepare($deleteSql);
    try {
        if (count($delParams) > 0) $delStmt->execute($delParams);
        else $delStmt->execute();
        $deleted = $delStmt->rowCount();
        redirectWithMessage(BASE_URL . '/audit-logs', "Suppression effectuée : $deleted logs supprimés.", 'success');
    } catch (Exception $e) {
        redirectWithMessage(BASE_URL . '/audit-logs', 'Erreur lors de la suppression des logs : ' . $e->getMessage(), 'error');
    }
}

// Build where clauses and params
$where = [];
$params = [];

if ($q !== '') {
    $where[] = "(
        COALESCE(u.username, '') LIKE :q1
        OR al.action LIKE :q2
        OR al.module LIKE :q3
        OR al.table_name LIKE :q4
        OR al.description LIKE :q5
        OR CAST(al.record_id AS CHAR) LIKE :q6
    )";
    $params['q1'] = '%' . $q . '%';
    $params['q2'] = '%' . $q . '%';
    $params['q3'] = '%' . $q . '%';
    $params['q4'] = '%' . $q . '%';
    $params['q5'] = '%' . $q . '%';
    $params['q6'] = '%' . $q . '%';
}

if ($start_date !== '' && $end_date !== '') {
    // ensure dates are valid
    $sd = $start_date;
    $ed = $end_date;
    $where[] = "(al.created_at BETWEEN :sd AND :ed)";
    $params['sd'] = $sd . ' 00:00:00';
    $params['ed'] = $ed . ' 23:59:59';
} elseif ($start_date !== '') {
    $where[] = "(al.created_at >= :sd)";
    $params['sd'] = $start_date . ' 00:00:00';
} elseif ($end_date !== '') {
    $where[] = "(al.created_at <= :ed)";
    $params['ed'] = $end_date . ' 23:59:59';
}

$whereSql = '';
if (count($where) > 0) $whereSql = 'WHERE ' . implode(' AND ', $where);

// total count
$countSql = "SELECT COUNT(*) FROM audit_logs al LEFT JOIN users u ON al.user_id = u.id $whereSql";
$countStmt = $pdo->prepare($countSql);
if (count($params) > 0) $countStmt->execute($params);
else $countStmt->execute();
$total = (int)$countStmt->fetchColumn();

// fetch page
$sql = "SELECT al.* , u.username as user_name FROM audit_logs al LEFT JOIN users u ON al.user_id = u.id $whereSql ORDER BY al.created_at DESC LIMIT " . (int)$limit . " OFFSET " . (int)$offset;
$stmt = $pdo->prepare($sql);
if (count($params) > 0) $stmt->execute($params);
else $stmt->execute();
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
$isFiltered = ($q !== '' || $start_date !== '' || $end_date !== '');
ob_start();
?>
<div class="mb-6">
    <h1 class="text-2xl font-bold">Journaux d'audit</h1>
    <p class="text-sm text-gray-600">Historique des actions importantes de l'application.</p>
</div>
<div class="bg-white p-4 rounded shadow">
    <?php if ($isFiltered && count($logs) > 0 && hasRole(ROLE_ADMIN)): ?>
        <form method="POST" class="mb-4" onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer tous les logs correspondant au filtre actuel ?\nCette action est irréversible.');">
            <input type="hidden" name="action" value="delete_filtered" />
            <input type="hidden" name="q" value="<?php echo htmlspecialchars($q); ?>" />
            <input type="hidden" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" />
            <input type="hidden" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" />
            <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>" />
            <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded hover:bg-red-700">Supprimer les résultats</button>
        </form>
    <?php endif; ?>
    <form method="GET" class="mb-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 lg:grid-cols-5 gap-2 items-center">
            <div class="md:col-span-2">
                <input type="text" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Recherche..." class="form-input" />
            </div>
            <input type="date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" class="form-input" />
            <input type="date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" class="form-input" />
            <button type="submit" class="btn-primary">Appliquer filtre</button>
            <?php if ($isFiltered): ?>
                <a href="<?php echo BASE_URL; ?>/audit-logs" class="px-4 py-2 border rounded bg-gray-100 hover:bg-gray-200">Réinitialiser</a>

            <?php endif; ?>
        </div>
    </form>

    <div class="overflow-x-auto p-0">
        <table class="table text-sm">
            <thead>
                <tr class="text-left border-b">
                    <th class="p-2">ID</th>
                    <th class="p-2">Utilisateur</th>
                    <th class="p-2">Module</th>
                    <th class="p-2">Action</th>
                    <th class="p-2">Description</th>
                    <th class="p-2">IP</th>
                    <th class="p-2">Date</th>
                    <th class="p-2">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $row): ?>
                    <tr class="border-b hover:bg-gray-50">
                        <td class="p-2"><?php echo htmlspecialchars($row['id']); ?></td>
                        <td class="p-2"><?php echo htmlspecialchars($row['user_name'] ?? ($row['user_id'] ?? '')); ?></td>
                        <td class="p-2"><?php echo htmlspecialchars($row['module'] ?? ''); ?></td>
                        <td class="p-2"><?php echo htmlspecialchars($row['action'] ?? ''); ?></td>
                        <td class="p-2"><?php echo substr(htmlspecialchars($row['description'] ?? ''), 0, 50); ?>...</td>
                        <td class="p-2"><?php echo htmlspecialchars($row['ip_address'] ?? ''); ?></td>
                        <td class="p-2"><?php echo htmlspecialchars($row['created_at'] ?? $row['date'] ?? ''); ?></td>
                        <td class="p-2"><a class="text-blue-600" href="<?php echo BASE_URL; ?>/audit-log?id=<?php echo urlencode($row['id']); ?>">Voir</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="mt-4 flex flex-wrap items-center justify-between">
        <div class="text-sm text-gray-600">Total: <?php echo $total; ?> résultats</div>
        <div class="flex gap-2 items-center">
            <?php $prev = max(1, $page - 1); ?>
            <?php $next = $page + 1; ?>
            <form method="GET" style="display:inline-block;">
                <input type="hidden" name="q" value="<?php echo htmlspecialchars($q); ?>" />
                <input type="hidden" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" />
                <input type="hidden" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" />
                <button type="submit" name="page" value="<?php echo $prev; ?>" class="px-3 py-1 border rounded <?php echo $page <= 1 ? 'opacity-50 cursor-not-allowed' : ''; ?>">Précédente</button>
            </form>
            <div class="px-3">Page <?php echo $page; ?></div>
            <form method="GET" style="display:inline-block;">
                <input type="hidden" name="q" value="<?php echo htmlspecialchars($q); ?>" />
                <input type="hidden" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" />
                <input type="hidden" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" />
                <button type="submit" name="page" value="<?php echo $next; ?>" class="px-3 py-1 border rounded <?php echo ($offset + count($logs) >= $total) ? 'opacity-50 cursor-not-allowed' : ''; ?>">Suivante</button>
            </form>
        </div>
    </div>
</div>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Journaux d\'audit - ' . APP_NAME;
include VIEWS_PATH . '/layout.php';
