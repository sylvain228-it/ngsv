<?php
// Simple test script to insert test audit and failed-audit entries.
// Usage (CLI): php tools/test_audit_run.php
// Or open in browser: http://localhost/gest_stocks/tools/test_audit_run.php

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../services/AuditLogService.php';
require_once __DIR__ . '/../services/FailedAuditLogService.php';

$audit = new AuditLogService($pdo);
$failed = new FailedAuditLogService($pdo);

// Use a test user id if not authenticated
$userId = $_SESSION['user_id'] ?? null;

echo "Inserting test audit log...\n";
// Try direct insert first to detect permission/schema issues
try {
	$pdo->prepare("INSERT INTO audit_logs (user_id, action, module, description, created_at) VALUES (:uid, :action, :module, :desc, NOW())")->execute([
		':uid' => $userId,
		':action' => 'direct_test_insert',
		':module' => 'tools/test',
		':desc' => 'Direct insert test'
	]);
	echo "Direct insert succeeded.\n";
} catch (PDOException $e) {
	echo "Direct insert failed: " . $e->getMessage() . "\n";
}

$ok = $audit->logAction($userId, 'test_insert', 'tools/test', 'Test audit log insertion from tools/test_audit_run.php');
echo "Audit service returned: " . ($ok ? 'true' : 'false') . "\n";
echo "Inserting test failed audit log...\n";
$ok2 = $failed->logError($userId, 'test_error', 'tools/test', 'Test failed audit insertion');
echo "FailedAudit service returned: " . ($ok2 ? 'true' : 'false') . "\n";

$c1 = $pdo->query("SELECT COUNT(*) AS c FROM audit_logs")->fetchColumn();
$c2 = $pdo->query("SELECT COUNT(*) AS c FROM failed_audit_logs")->fetchColumn();

echo "audit_logs count: $c1\n";
echo "failed_audit_logs count: $c2\n";

// Print last inserted rows
$lastAudit = $pdo->query("SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$lastFailed = $pdo->query("SELECT * FROM failed_audit_logs ORDER BY created_at DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);

echo "\nLast audit row:\n";
print_r($lastAudit);
echo "\nLast failed row:\n";
print_r($lastFailed);
