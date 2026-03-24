<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';
require_once 'models/AuditLogModel.php';

requireRole(ROLE_ADMIN);

$id = intval($_GET['id'] ?? 0);
$model = new AuditLogModel($pdo);
$log = $model->getFailed($id);

$pageTitle = 'Failed Audit Log Detail - ' . APP_NAME;
ob_start();
?>
<div class="mb-6 flex items-center justify-between flex-wrap sm:flex-nowrap gap-2">
    <h1 class="text-2xl font-bold">Détail du failed log #<?php echo htmlspecialchars($id); ?></h1>
    <a href="<?php echo BASE_URL; ?>/failed-audit-logs" class="btn-primary !bg-secondary">Retour</a>
</div>

<?php if (!$log): ?>
    <div class="bg-white p-4 rounded shadow">Log introuvable.</div>
<?php else: ?>
    <div class="bg-white p-4 rounded shadow space-y-2">
        <div><strong>Utilisateur:</strong> <?php echo htmlspecialchars($log['user_name'] ?? $log['user_id']); ?></div>
        <div><strong>Module:</strong> <?php echo htmlspecialchars($log['module']); ?></div>
        <div><strong>Action:</strong> <?php echo htmlspecialchars($log['action']); ?></div>
        <div><strong>Message erreur:</strong> <?php echo nl2br(htmlspecialchars($log['error_message'] ?? $log['message'] ?? '')); ?></div>
        <div><strong>URL:</strong> <?php echo htmlspecialchars($log['url'] ?? ''); ?></div>
        <div><strong>Méthode:</strong> <?php echo htmlspecialchars($log['request_method'] ?? ''); ?></div>
        <div><strong>IP:</strong> <?php echo htmlspecialchars($log['ip_address'] ?? ''); ?></div>
        <div><strong>User Agent:</strong> <?php echo htmlspecialchars($log['user_agent'] ?? ''); ?></div>
        <div><strong>Date:</strong> <?php echo htmlspecialchars($log['created_at'] ?? ''); ?></div>
    </div>
<?php endif; ?>

<?php
$pageContent = ob_get_clean();
include VIEWS_PATH . '/layout.php';
