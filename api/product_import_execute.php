<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../services/ProductImportService.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../services/AuditLogService.php';

$__auditService = new AuditLogService($pdo);

requireLogin();
require_once __DIR__ . '/../helpers/page_access_middleware.php';
enforce_permission('product.create');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Méthode non autorisée']);
    exit;
}

$importId = sanitize($_POST['import_id'] ?? '');
if (!$importId) {
    http_response_code(400);
    echo json_encode(['error' => 'import_id manquant']);
    exit;
}

$svc = new ProductImportService($pdo);
$data = $svc->loadTempData($importId);
if (!$data) {
    http_response_code(404);
    echo json_encode(['error' => 'Import non trouvé ou expiré']);
    exit;
}

$valid = $data['valid'] ?? [];
if (count($valid) === 0) {
    echo json_encode(['created' => 0, 'updated' => 0, 'errors' => 0]);
    exit;
}

$productModel = new Product($pdo);

$created = 0;
$updated = 0;
$errors = 0;

try {
    $pdo->beginTransaction();

    foreach ($valid as $row) {
        $sku = $row['sku'] ?? null;
        // Find existing by SKU if provided
        $existingId = null;
        if ($sku) {
            $s = $pdo->prepare('SELECT id FROM products WHERE sku = ? LIMIT 1');
            $s->execute([$sku]);
            $r = $s->fetch();
            if ($r) $existingId = $r['id'];
        }

        $dataToSave = [
            'sku' => $sku ?: null,
            'name' => $row['name'],
            'description' => $row['description'] ?? null,
            'family_id' => $row['family_id'],
            'category_id' => $row['category_id'],
            'supplier_id' => $row['supplier_id'] ?? null,
            'unit_id' => $row['unit_id'] ?? null,
            'purchase_price' => $row['purchase_price'] ?? 0,
            'selling_price' => $row['selling_price'] ?? 0,
            'quantity_stock' => $row['initial_stock'] ?? 0,
            'minimum_stock' => $row['minimum_stock'] ?? 0,
            'barcode' => $row['barcode'] ?? null,
            'active' => 1
        ];

        if ($existingId) {
            // update
            try {
                $oldProduct = $productModel->getById($existingId);
            } catch (Exception $e) {
                $oldProduct = null;
            }
            $ok = $productModel->update($existingId, $dataToSave);
            if ($ok) {
                try {
                    $newProduct = $productModel->getById($existingId);
                    $__auditService->logAction(getCurrentUser(), 'update', 'products', 'Import: mise à jour produit', 'products', $existingId, $oldProduct ?: null, $newProduct ?: null);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }
                $updated++;
                $m = $pdo->prepare('SELECT id, old_stock FROM stock_mouvments WHERE product_id = ? AND `type` = `initial` LIMIT 1');
                $m->execute([$existingId]);
                $r = $m->fetch();
                if ($r) {
                    $stmt = $pdo->prepare("UPDATE stock_mouvments SET quantity = ?, old_stock = ?, new_stock = ?  WHERE id = ?");
                    $stmt->execute([$row['initial_stock'] ?? 0, $r['quantity'], $row['initial_stock'], $r['id']]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO stock_mouvments (product_id, type, quantity, old_stock, new_stock, date, reference, reason, user_id, supplier_id, notes, created_at) VALUES (?, 'initial', ?, ?, ?, NOW(), ?, ?, ?, ?, ?, NOW())");
                    $oldStock = 0;
                    $newStock = $initialStock;
                    $supplierId = $row['supplier_id'] ?? 1; // default to 1 if not provided
                    $stmt->execute([
                        $newId,
                        $initialStock,
                        $oldStock,
                        $newStock,
                        $reference,
                        null,
                        $userId,
                        $supplierId,
                        $notes
                    ]);
                }
            } else $errors++;
        } else {
            $newId = $productModel->create($dataToSave);
            if ($newId) {
                $created++;
                try {
                    $newProduct = $productModel->getById($newId);
                    $__auditService->logAction(getCurrentUser(), 'create', 'products', 'Import: création produit', 'products', $newId, null, $newProduct ?: null);
                } catch (Exception $e) {
                    error_log('Audit logging failed: ' . $e->getMessage());
                }

                // create initial stock mouvment for newly created products (only when initial_stock > 0)
                $initialStock = isset($row['initial_stock']) ? (int)$row['initial_stock'] : 0;

                $userId = getCurrentUser();
                $reference = 'Import Excel';
                $notes = "Mouvement initial généré automatiquement lors de l'import";

                $stmt = $pdo->prepare("INSERT INTO stock_mouvments (product_id, type, quantity, old_stock, new_stock, date, reference, reason, user_id, supplier_id, notes, created_at) VALUES (?, 'initial', ?, ?, ?, NOW(), ?, ?, ?, ?, ?, NOW())");
                $oldStock = 0;
                $newStock = $initialStock;
                $supplierId = $row['supplier_id'] ?? 1; // default to 1 if not provided
                $stmt->execute([
                    $newId,
                    $initialStock,
                    $oldStock,
                    $newStock,
                    $reference,
                    null,
                    $userId,
                    $supplierId,
                    $notes
                ]);
            } else {
                $errors++;
            }
        }
    }

    if ($errors > 0) {
        $pdo->rollBack();
        echo json_encode(['error' => 'Des erreurs sont survenues, import annulé', 'created' => 0, 'updated' => 0, 'errors' => $errors]);
        exit;
    }

    $pdo->commit();

    // remove temp data
    $svc->removeTempData($importId);

    echo json_encode(['created' => $created, 'updated' => $updated, 'errors' => $errors]);
    exit;
} catch (Exception $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Exception: ' . $ex->getMessage()]);
    exit;
}
