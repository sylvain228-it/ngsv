<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();

require_once 'models/Product.php';
require_once 'helpers/page_access_middleware.php';
enforce_permission('product.view_details');

$productModel = new Product($pdo);

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$product = $id ? $productModel->getById($id) : null;

// Charger modèles supplémentaires
require_once 'models/Inventory.php';
require_once 'models/StockMouvment.php';

$inventoryModel = new Inventory($pdo);
$mouvmentModel = new StockMouvment($pdo);

// Calculs basés sur le dernier inventaire ou mouvement INITIAL via StockMouvment::computeStock()
$computed = null;
$initialStock = null;
$initialDate = null;
$totalIn = 0;
$totalOut = 0;
$totalAdjust = 0;
$finalStock = (float)($product['quantity_stock'] ?? 0);

if ($product) {
    $computed = $mouvmentModel->computeStock($product['id']);
    if ($computed) {
        $initialStock = isset($computed['base_quantity']) ? $computed['base_quantity'] : null;
        $initialDate = isset($computed['base_date']) ? $computed['base_date'] : null;
        $totalIn = (float)($computed['total_in'] ?? 0);
        $totalOut = (float)($computed['total_out'] ?? 0);
        $totalAdjust = (float)($computed['total_adjust'] ?? 0);
        $finalStock = (float)($computed['final_stock'] ?? $finalStock);
    }
}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Détails produit - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <?php if (!$product): ?>
            <div class="bg-red-100 text-red-700 p-4 rounded">Produit non trouvé.</div>
            <a href="products.php" class="inline-block mt-4 text-blue-600">Retour à la liste</a>
        <?php else: ?>
            <div class="bg-white rounded shadow p-6">
                <div class="flex flex-col lg:flex-row justify-between items-start gap-6">
                    <div class="flex-1">
                        <h1 class="text-2xl font-bold mb-1"><?php echo escape($product['name']); ?></h1>
                        <div class="text-sm text-gray-600">Référence: <?php echo escape($product['sku']); ?></div>
                        <div class="mt-2 text-sm text-gray-600">Catégorie: <?php echo escape($product['category_name'] ?? ''); ?> — Famille: <?php echo escape($product['family_name'] ?? ''); ?></div>
                        <p class="text-xs mt-1 text-gray-600 italic">Créé le: <?php echo formatDate($product['created_at']); ?></p>
                    </div>
                    <div class="flex items-center gap-3">
                        <a href="products.php" class="ml-2 px-3 py-2 border rounded">Retour</a>
                    </div>
                </div>

                <!-- KPI Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4 mt-6">
                    <div class="bg-gray-50 p-4 rounded shadow-sm flex items-center gap-4">
                        <div class="bg-green-100 text-green-700 p-3 rounded-lg">
                            <i class="bi bi-arrow-down-circle-fill text-2xl"></i>
                        </div>
                        <div>
                            <div class="text-sm text-gray-500">Total des entrées<?php if ($initialDate) echo ' depuis ' . date('d/m/Y', strtotime($initialDate)); ?></div>
                            <div class="text-2xl font-bold text-green-700"><?php echo number_format($totalIn, 0, ',', ' '); ?></div>
                        </div>
                    </div>

                    <div class="bg-gray-50 p-4 rounded shadow-sm flex items-center gap-4">
                        <div class="bg-red-100 text-red-700 p-3 rounded-lg">
                            <i class="bi bi-arrow-up-circle-fill text-2xl"></i>
                        </div>
                        <div>
                            <div class="text-sm text-gray-500">Total des sorties<?php if ($initialDate) echo ' depuis ' . date('d/m/Y', strtotime($initialDate)); ?></div>
                            <div class="text-2xl font-bold text-red-700"><?php echo number_format($totalOut, 0, ',', ' '); ?></div>
                        </div>
                    </div>

                    <div class="bg-gray-50 p-4 rounded shadow-sm flex items-center gap-4">
                        <div class="bg-blue-100 text-blue-700 p-3 rounded-lg">
                            <i class="bi bi-box-seam text-2xl"></i>
                        </div>
                        <div>
                            <div class="text-sm text-gray-500">Stock initial<?php if ($initialDate) echo ' (' . date('d/m/Y', strtotime($initialDate)) . ')'; ?></div>
                            <div class="text-2xl font-bold text-blue-700"><?php echo $initialStock !== null ? number_format($initialStock, 0, ',', ' ') : 'N/A'; ?></div>
                        </div>
                    </div>
                    <div class="bg-gray-50 p-4 rounded shadow-sm flex items-center gap-4">
                        <div class="bg-indigo-100 text-indigo-700 p-3 rounded-lg">
                            <i class="bi bi-clipboard-check text-2xl"></i>
                        </div>
                        <div>
                            <div class="text-sm text-gray-500">Stock final</div>
                            <div class="text-2xl font-bold text-indigo-700"><?php echo number_format($finalStock, 0, ',', ' '); ?></div>
                            <div class="text-xs text-gray-500">(Stock actuel: <?php echo number_format($product['quantity_stock'], 0, ',', ' '); ?>)</div>
                        </div>
                    </div>

                    <div class="bg-gray-50 p-4 rounded shadow-sm flex items-center gap-4">
                        <div class="bg-teal-100 text-teal-700 p-3 rounded-lg">
                            <i class="bi bi-arrow-repeat text-2xl"></i>
                        </div>
                        <div>
                            <div class="text-sm text-gray-500">Variation</div>
                            <?php
                            if ($initialStock !== null) {
                                $variation = $finalStock - $initialStock;
                                $isPositive = $variation > 0;
                                $isNegative = $variation < 0;
                                $varClass = $isPositive ? 'text-green-700' : ($isNegative ? 'text-red-700' : 'text-gray-700');
                                $sign = $isPositive ? '+' : '';
                            ?>
                                <div class="text-2xl font-bold <?php echo $varClass; ?>"><?php echo $sign . number_format($variation, 0, ',', ' '); ?></div>
                                <div class="text-xs text-gray-500"><?php echo $isPositive ? 'Augmentation' : ($isNegative ? 'Diminution' : 'Stable'); ?></div>
                            <?php } else { ?>
                                <div class="text-2xl font-bold text-gray-500">N/A</div>
                                <div class="text-xs text-gray-500">Pas de référence</div>
                            <?php } ?>
                        </div>
                    </div>
                </div>

                <!-- Details two-column -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
                    <div class="bg-white border rounded p-4">
                        <h3 class="font-semibold mb-2">Informations produit</h3>
                        <p class="text-sm text-gray-700"><strong>Quantité en stock:</strong> <?php echo intval($product['quantity_stock']); ?></p>
                        <p class="text-sm text-gray-700"><strong>Stock minimum:</strong> <?php echo intval($product['minimum_stock']); ?></p>
                        <p class="text-sm text-gray-700"><strong>Fournisseur:</strong> <?php echo escape($product['supplier_name'] ?? ''); ?></p>
                        <p class="text-sm text-gray-700"><strong>Unité:</strong> <?php echo escape($product['unit_name'] ?? '') . ' (' . escape($product['unit_symbol'] ?? '') . ')'; ?></p>
                    </div>
                    <div class="bg-white border rounded p-4">
                        <h3 class="font-semibold mb-2">Prix & Valeur</h3>
                        <p class="text-sm text-gray-700"><strong>Prix d'achat:</strong> <?php echo formatPrice($product['purchase_price']); ?></p>
                        <p class="text-sm text-gray-700"><strong>Prix de vente:</strong> <?php echo formatPrice($product['selling_price']); ?></p>
                        <p class="text-sm text-gray-700"><strong>Valeur stock:</strong> <?php echo formatPrice($product['stock_value'] ?? 0); ?></p>
                    </div>
                </div>

                <div class="mt-6">
                    <h3 class="font-semibold">Description</h3>
                    <div class="mt-2 text-gray-700"><?php echo nl2br(escape($product['description'] ?? '')); ?></div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>

</html>
<?php
$pageContent = ob_get_clean();
$pageTitle = 'Détails produit - ' . APP_NAME;
include 'views/layout.php';
?>