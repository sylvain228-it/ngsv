<?php
ob_start();
require_once 'config/config.php';
require_once 'helpers/functions.php';

requireLogin();

require_once 'helpers/page_access_middleware.php';
enforce_permission('product.view');

// Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    header("Location: " . BASE_URL . "/login.php");
    exit;
}

// AJAX endpoint for generating codes
if (isset($_GET['action']) && $_GET['action'] === 'generate_codes') {
    require_once 'models/Product.php';
    $productModel = new Product($pdo);

    $response = [
        'sku' => $productModel->generateUniqueSku(),
        'barcode' => $productModel->generateUniqueBarcode()
    ];

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

require_once 'models/Product.php';
require_once 'models/ProductFamily.php';
require_once 'models/Category.php';
require_once 'models/Supplier.php';
require_once 'models/Unit.php';
require_once 'models/StockMouvment.php';

$productModel = new Product($pdo);
$familyModel = new ProductFamily($pdo);
$categoryModel = new Category($pdo);
$supplierModel = new Supplier($pdo);
$unitModel = new Unit($pdo);

// Audit service for traceability (optional columns handled by service)
require_once 'services/AuditLogService.php';
$__auditService = new AuditLogService($pdo);

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

$message = '';
$messageType = 'info';

// Filters and search (from GET)
$search = isset($_GET['q']) ? sanitize($_GET['q']) : null;
$filterFamily = isset($_GET['family']) && $_GET['family'] !== '' ? $_GET['family'] : null;
$filterCategory = isset($_GET['category']) && $_GET['category'] !== '' ? $_GET['category'] : null;
$filterStock = isset($_GET['stock']) && $_GET['stock'] !== '' ? $_GET['stock'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Create / update
    if (isset($_POST['action']) && $_POST['action'] === 'save_product') {
        $productIdCheck = intval($_POST['product_id'] ?? 0);
        if ($productIdCheck > 0) {
            enforce_permission('product.update');
        } else {
            enforce_permission('product.create');
        }
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            $message = "Erreur de sécurité";
            $messageType = 'error';
        } else {
            // validate required fields
            if (empty($_POST['sku']) || empty($_POST['name']) || empty($_POST['family_id']) || empty($_POST['category_id']) || empty($_POST['unit_id'])) {
                $message = 'Veuillez remplir tous les champs requis';
                $messageType = 'error';
                // skip DB operation
                exit;
            }
            $data = [
                'sku' => sanitize($_POST['sku'] ?? ''),
                'name' => sanitize($_POST['name'] ?? ''),
                'description' => sanitize($_POST['description'] ?? ''),
                'family_id' => intval($_POST['family_id'] ?? 0),
                'category_id' => intval($_POST['category_id'] ?? 0),
                'supplier_id' => intval($_POST['supplier_id'] ?? 0) ?: null,
                'unit_id' => intval($_POST['unit_id'] ?? 0),
                'purchase_price' => floatval($_POST['purchase_price'] ?? 0),
                'selling_price' => floatval($_POST['selling_price'] ?? 0),
                'quantity_stock' => intval($_POST['quantity_stock'] ?? 0),
                'minimum_stock' => intval($_POST['minimum_stock'] ?? 0),
                'barcode' => sanitize($_POST['barcode'] ?? ''),
                'active' => isset($_POST['active']) ? 1 : 0
            ];
            // if empty required fields, set error
            if (empty($data['name']) || empty($data['family_id']) || empty($data['category_id']) || empty($data['unit_id'])) {
                $message = "Veuillez remplir tous les champs requis";
                $messageType = 'error';
            } else {

                $productId = intval($_POST['product_id'] ?? 0);

                if ($productId > 0) {
                    // capture old values for audit
                    $productBefore = $productModel->getById($productId);
                    if ($productModel->update($productId, $data)) {
                        // capture new values
                        $productAfter = $productModel->getById($productId);
                        // compute changed fields only
                        $old_values = [];
                        $new_values = [];
                        foreach ($data as $k => $v) {
                            if (isset($productBefore[$k]) && $productBefore[$k] != $v) {
                                $old_values[$k] = $productBefore[$k];
                                $new_values[$k] = $v;
                            }
                        }
                        // log audit (service will ignore missing columns)
                        try {
                            $__auditService->logAction(getCurrentUser(), 'update', 'products', 'Modification du produit', 'products', $productId, $old_values ?: null, $new_values ?: null);
                        } catch (Exception $e) {
                            error_log('Audit logging failed: ' . $e->getMessage());
                        }

                        $message = "Produit mis à jour avec succès";
                        $messageType = 'success';
                    } else {
                        $message = "Erreur lors de la mise à jour";
                        $messageType = 'error';
                    }
                } else {
                    // Auto-generate SKU if empty
                    if (empty($data['sku'])) {
                        $data['sku'] = $productModel->generateUniqueSku();
                    }

                    // Auto-generate barcode if empty (for creation only)
                    if (empty($data['barcode'])) {
                        $data['barcode'] = $productModel->generateUniqueBarcode();
                    }

                    // If an initial quantity was provided, insert product with 0 stock then create INITIAL mouvment
                    $initialQty = intval($_POST['quantity_stock'] ?? 0);
                    $data['quantity_stock'] = 0;

                    $newProductId = $productModel->create($data);
                    if ($newProductId) {
                        // Log creation: old_values = NULL, new_values = created record
                        try {
                            $productCreated = $productModel->getById($newProductId);
                            $__auditService->logAction(getCurrentUser(), 'create', 'products', 'Création du produit', 'products', $newProductId, null, $productCreated ?? $data);
                        } catch (Exception $e) {
                            error_log('Audit logging failed: ' . $e->getMessage());
                        }
                        // create INITIAL mouvment if needed

                        $mouvmentModel = new StockMouvment($pdo);
                        $mouvmentModel->create([
                            'product_id' => $newProductId,
                            'type' => 'initial',
                            'quantity' => $initialQty,
                            'reference' => 'INIT-PROD-' . $newProductId,
                            'reason' => 'Stock initial à la création',
                            'user_id' => getCurrentUser(),
                            'supplier_id' => null,
                            'notes' => null
                        ]);


                        $message = "Produit créé avec succès";
                        $messageType = 'success';
                    } else {
                        $message = "Erreur lors de la création";
                        $messageType = 'error';
                    }
                }
            }
        }
    }

    // Soft delete
    if (isset($_POST['action']) && $_POST['action'] === 'delete_product') {
        enforce_permission('product.delete');
        $productId = intval($_POST['product_id'] ?? 0);
        // capture old values for audit
        $productBeforeDelete = $productModel->getById($productId);
        if ($productModel->delete($productId)) {
            try {
                $__auditService->logAction(getCurrentUser(), 'delete', 'products', 'Suppression du produit', 'products', $productId, $productBeforeDelete ?: null, null);
            } catch (Exception $e) {
                error_log('Audit logging failed: ' . $e->getMessage());
            }
            $message = "Produit supprimé avec succès";
            $messageType = 'success';
        } else {
            $message = "Erreur lors de la suppression";
            $messageType = 'error';
        }
    }
}

// Data for display
$products = $productModel->getFiltered(true, $limit, $offset, $search, $filterFamily, $filterCategory, $filterStock);
$totalProducts = $productModel->count(true, $search, $filterFamily, $filterCategory, $filterStock);
$totalPages = ceil($totalProducts / $limit);
$lowStockProducts = $productModel->getLowStock();
$families = $familyModel->getAll();
$categories = $categoryModel->getAll();
$suppliers = $supplierModel->getAll();
$units = $unitModel->getAll();

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Produits - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="src/output.css">
</head>

<body class="bg-gray-50">

    <div class="container mx-auto px-4 py-8">
        <?php if ($message): ?>
            <?php displayMsg($message, $messageType); ?>
        <?php endif; ?>

        <div class="flex flex-col sm:flex-row gap-2 justify-between items-center mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">Gestion des produits</h1>
                <p class="text-gray-600"><?php echo $totalProducts; ?> produits au total</p>
            </div>
            <div class="flex flex-wrap justify-center md:justify-end items-center gap-3">
                <?php if (can('product.create')): ?>
                    <button onclick="showProductFormForCreate()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded">
                        <i class="bi bi-plus-lg"></i> Ajouter un produit
                    </button>
                <?php endif; ?>
                <?php if (can('product.export')): ?>
                    <button type="button" id="exportProductsBtn" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded ml-2">
                        <i class="bi bi-file-earmark-spreadsheet-fill"></i> Exporter (XLSX)
                    </button>
                <?php endif; ?>
                <!-- Import moved to dedicated page: product_import.php -->
                <?php if (can('product.import')): ?>
                    <a href="product_import" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded ml-2">Importer (XLSX)</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Search & Filters -->
        <form method="GET" class="mb-6 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4  gap-3 items-center">
            <div class="md:col-span-2">
                <input type="text" name="q" placeholder="Rechercher produit, référence, code-barres..." value="<?php echo escape($search ?? ''); ?>" class="form-input">
            </div>

            <div>
                <select name="family" class="form-input">
                    <option value="">Toutes familles</option>
                    <?php foreach ($families as $f): ?>
                        <option value="<?php echo $f['name']; ?>" <?php if ($filterFamily && $filterFamily == $f['name']) echo 'selected'; ?>><?php echo escape($f['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <select name="category" class="form-input">
                    <option value="">Toutes catégories</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?php echo $c['name']; ?>" <?php if ($filterCategory && $filterCategory == $c['name']) echo 'selected'; ?>><?php echo escape($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <select name="stock" class="form-input">
                    <option value="">Par stock</option>
                    <option value="low_stock">Stock faible</option>
                    <option value="out_of_stock">Rupture de stock</option>
                </select>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Filtrer</button>
                <a href="produits" class="px-4 py-2 border rounded bg-white">Effacer</a>
            </div>
        </form>

        <?php if (count($lowStockProducts) > 0): ?>
            <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4 mb-6">
                <div class="flex">
                    <div class="shrink-0"><i class="bi bi-exclamation-triangle-fill text-yellow-600"></i></div>
                    <div class="ml-3">
                        <p class="text-sm text-yellow-800">
                            <strong><?php echo count($lowStockProducts); ?> produit(s)</strong> sont en dessous du stock minimum
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Inline product form -->
        <?php if (can('product.create')): ?>
            <div id="productFormContainer" class="bg-white rounded-lg shadow p-4 mb-6 hidden">
                <form method="POST" id="productFormInline">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="save_product">
                    <input type="hidden" name="product_id" id="product_id" value="0">

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Référence (SKU) *</label>
                            <div class="flex gap-2 mt-1">
                                <input name="sku" id="sku" class="flex-1 block w-full border rounded px-2 py-2" required>
                                <button type="button" onclick="generateProductCodes()" class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-2 rounded text-sm font-medium" title="Générer un SKU unique">
                                    <i class="bi bi-arrow-repeat"></i> Générer
                                </button>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Nom *</label>
                            <input name="name" id="name" class="mt-1 block w-full border rounded px-2 py-2" required>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Famille</label>
                            <select name="family_id" id="family_id" class="mt-1 block w-full border rounded px-2 py-2" required>
                                <option value="">-- Choisir --</option>
                                <?php foreach ($families as $f): ?>
                                    <option value="<?php echo $f['id']; ?>"><?php echo escape($f['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Catégorie</label>
                            <select name="category_id" id="category_id" class="mt-1 block w-full border rounded px-2 py-2" required>
                                <option value="">-- Choisir --</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?php echo $c['id']; ?>"><?php echo escape($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Fournisseur</label>
                            <select name="supplier_id" id="supplier_id" class="mt-1 block w-full border rounded px-2 py-2">
                                <option value="">-- Aucun --</option>
                                <?php foreach ($suppliers as $s): ?>
                                    <option value="<?php echo $s['id']; ?>"><?php echo escape($s['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Unité</label>
                            <select name="unit_id" id="unit_id" class="mt-1 block w-full border rounded px-2 py-2" required>
                                <option value="">-- Choisir --</option>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?php echo $u['id']; ?>"><?php echo escape($u['name']); ?> (<?php echo escape($u['symbol']); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Prix d'achat</label>
                            <input type="number" step="0.01" name="purchase_price" id="purchase_price" class="mt-1 block w-full border rounded px-2 py-2">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Prix de vente</label>
                            <input type="number" step="0.01" name="selling_price" id="selling_price" class="mt-1 block w-full border rounded px-2 py-2">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Quantité en stock</label>
                            <input type="number" name="quantity_stock" id="quantity_stock" class="mt-1 block w-full border rounded px-2 py-2" value="0">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Stock minimum</label>
                            <input type="number" name="minimum_stock" id="minimum_stock" class="mt-1 block w-full border rounded px-2 py-2" value="0">
                        </div>

                        <div class="col-span-2">
                            <label class="block text-sm font-medium text-gray-700">Code-barres</label>
                            <div class="flex gap-2 mt-1">
                                <input name="barcode" id="barcode" class="flex-1 block w-full border rounded px-2 py-2" placeholder="Automatique ou manuel">
                                <button type="button" onclick="generateProductCodes()" class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-2 rounded text-sm font-medium" title="Générer un code-barres unique">
                                    <i class="bi bi-arrow-repeat"></i> Générer
                                </button>
                            </div>
                            <small class="text-gray-500 mt-1 block">Laisser vide pour auto-générer, ou saisir un code (ex: fabricant)</small>
                        </div>

                        <div class="col-span-2">
                            <label class="block text-sm font-medium text-gray-700">Description</label>
                            <textarea name="description" id="description" class="mt-1 block w-full border rounded px-2 py-2"></textarea>
                        </div>

                        <div class="col-span-2 flex items-center gap-4">
                            <label class="inline-flex items-center">
                                <input type="checkbox" name="active" id="active" checked>
                                <span class="ml-2">Actif</span>
                            </label>
                            <div class="ml-auto">
                                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded">Enregistrer</button>
                                <button type="button" onclick="hideProductForm()" class="ml-2 px-4 py-2 border rounded">Annuler</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="bg-white rounded-lg shadow overflow-x-auto">
            <table class="table text-sm">
                <thead class="bg-gray-50 border-b">
                    <tr>
                        <th>Produit</th>
                        <th>Référence</th>
                        <th>Catégorie</th>
                        <th>Quantité</th>
                        <?php if (can('product.view_purchase_price')): ?>
                            <th class="px-6 py-3 text-right">Prix d'achat</th>
                        <?php endif; ?>
                        <th>Prix de vente</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <?php foreach ($products as $product): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4">
                                <div>
                                    <strong><?php echo escape($product['name']); ?></strong>
                                    <?php if ($product['quantity_stock'] <= $product['minimum_stock']): ?>
                                        <span class="inline-block ml-2 bg-red-100 text-red-700 px-2 py-1 rounded text-xs">Stock faible</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td><?php echo escape($product['sku']); ?></td>
                            <td class="px-6 py-4 text-gray-600"><?php echo escape($product['category_name']); ?></td>
                            <td class="px-6 py-4 text-center font-semibold"><?php echo $product['quantity_stock']; ?></td>
                            <?php if (can('product.view_purchase_price')): ?>
                                <td class="px-6 py-4 text-right"><?php echo formatPrice($product['purchase_price']); ?></td>
                            <?php endif; ?>
                            <td class="px-6 py-4 text-right"><?php echo formatPrice($product['selling_price']); ?></td>
                            <td class="px-6 py-4 text-center flex gap-2 justify-center items-center">
                                <?php if (can('product.update')): ?>
                                    <button onclick='editProduct(<?php echo json_encode($product); ?>)' class="text-blue-600 hover:underline"><i class="bi bi-pencil text-xl"></i></button>
                                <?php endif; ?>
                                <?php if (can('product.view_details')): ?>
                                    <a href="product_detail?id=<?php echo $product['id']; ?>" class="text-gray-600 hover:underline ml-2"><i class="bi bi-eye text-xl"></i></a>
                                <?php endif; ?>
                                <?php if (can('product.delete')): ?>
                                    <button onclick="deleteProduct(<?php echo $product['id']; ?>, 'product')" class="text-red-600 hover:underline ml-2"><i class="bi bi-trash text-xl"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="flex justify-center gap-2 mt-6 flex-wrap">
                <?php if ($page > 1): ?>
                    <a href="?page=1" class="px-4 py-2 border rounded hover:bg-gray-100"><i class="bi bi-arrow-left-circle-fill mr-1"></i>Première</a>
                    <a href="?page=<?php echo $page - 1; ?>" class="px-4 py-2 border rounded hover:bg-gray-100">Précédente</a>
                <?php endif; ?>

                <span class="px-4 py-2">Page <?php echo $page; ?> sur <?php echo $totalPages; ?></span>

                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?php echo $page + 1; ?>" class="px-4 py-2 border rounded hover:bg-gray-100">Suivante</a>
                    <a href="?page=<?php echo $totalPages; ?>" class="px-4 py-2 border rounded hover:bg-gray-100">Dernière <i class="bi bi-arrow-right-circle-fill ml-1"></i></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script src="public/js/main.js"></script>
    <!-- Import modal -->
    <div id="importModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
        <div class="bg-white rounded-lg w-11/12 md:w-3/4 max-h-[80vh] overflow-y-auto p-4">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-bold">Aperçu import</h3>
                <button onclick="closeImportModal()" class="text-gray-600">Fermer</button>
            </div>
            <div id="importSummary" class="mb-4"></div>
            <div id="importPreviewArea" class="mb-4"></div>
            <div id="importErrorsArea" class="mb-4"></div>
            <div class="flex gap-2 justify-end">
                <a id="downloadErrorsLink" class="hidden px-4 py-2 border rounded bg-white text-sm" href="#">Télécharger erreurs</a>
                <button id="confirmImportBtn" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded">Confirmer l\'import</button>
            </div>
        </div>
    </div>
    <script>
        function showProductFormForCreate() {
            const c = document.getElementById('productFormContainer');
            document.getElementById('product_id').value = 0;
            ['sku', 'name', 'description', 'barcode', 'purchase_price', 'selling_price', 'quantity_stock', 'minimum_stock'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
            if (document.getElementById('family_id')) document.getElementById('family_id').value = '1';
            if (document.getElementById('category_id')) document.getElementById('category_id').value = '1';
            if (document.getElementById('supplier_id')) document.getElementById('supplier_id').value = '1';
            if (document.getElementById('unit_id')) document.getElementById('unit_id').value = '1';
            if (document.getElementById('active')) document.getElementById('active').checked = true;
            c.classList.remove('hidden');
            window.scrollTo({
                top: c.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function hideProductForm() {
            const c = document.getElementById('productFormContainer');
            c.classList.add('hidden');
        }

        function editProduct(prod) {
            const c = document.getElementById('productFormContainer');
            document.getElementById('product_id').value = prod.id || 0;
            if (document.getElementById('sku')) document.getElementById('sku').value = prod.sku || '';
            if (document.getElementById('name')) document.getElementById('name').value = prod.name || '';
            if (document.getElementById('description')) document.getElementById('description').value = prod.description || '';
            if (document.getElementById('barcode')) document.getElementById('barcode').value = prod.barcode || '';
            if (document.getElementById('purchase_price')) document.getElementById('purchase_price').value = prod.purchase_price || '';
            if (document.getElementById('selling_price')) document.getElementById('selling_price').value = prod.selling_price || '';
            if (document.getElementById('quantity_stock')) document.getElementById('quantity_stock').value = prod.quantity_stock || 0;
            if (document.getElementById('minimum_stock')) document.getElementById('minimum_stock').value = prod.minimum_stock || 0;
            if (document.getElementById('family_id')) document.getElementById('family_id').value = prod.family_id || '';
            if (document.getElementById('category_id')) document.getElementById('category_id').value = prod.category_id || '';
            if (document.getElementById('supplier_id')) document.getElementById('supplier_id').value = prod.supplier_id || '';
            if (document.getElementById('unit_id')) document.getElementById('unit_id').value = prod.unit_id || '';
            if (document.getElementById('active')) document.getElementById('active').checked = prod.active ? true : false;
            c.classList.remove('hidden');
            window.scrollTo({
                top: c.offsetTop - 20,
                behavior: 'smooth'
            });
        }

        function generateProductCodes() {
            fetch('<?php echo BASE_URL; ?>/products.php?action=generate_codes')
                .then(response => response.json())
                .then(data => {
                    if (data.sku) document.getElementById('sku').value = data.sku;
                    if (data.barcode) document.getElementById('barcode').value = data.barcode;
                })
                .catch(error => console.error('Erreur:', error));
        }

        // Export products to Excel (uses current filters)
        document.getElementById('exportProductsBtn')?.addEventListener('click', function() {
            const q = document.querySelector('input[name="q"]')?.value || '';
            const family = document.querySelector('select[name="family"]')?.value || '';
            const category = document.querySelector('select[name="category"]')?.value || '';
            const stock = document.querySelector('select[name="stock"]')?.value || '';
            let url = '<?php echo BASE_URL; ?>/api/export_products.php';
            const params = new URLSearchParams();
            if (q) params.append('q', q);
            if (family) params.append('family', family);
            if (category) params.append('category', category);
            if (stock) params.append('stock', stock);
            const final = params.toString() ? url + '?' + params.toString() : url;
            window.open(final, '_blank');
        });
    </script>
    <script>
        // Import UI
        const importFileInput = document.getElementById('importFileInput');
        const importPreviewBtn = document.getElementById('importPreviewBtn');
        const importModal = document.getElementById('importModal');
        const importSummary = document.getElementById('importSummary');
        const importPreviewArea = document.getElementById('importPreviewArea');
        const importErrorsArea = document.getElementById('importErrorsArea');
        const confirmImportBtn = document.getElementById('confirmImportBtn');
        const downloadErrorsLink = document.getElementById('downloadErrorsLink');

        function closeImportModal() {
            importModal.classList.add('hidden');
            importSummary.innerHTML = '';
            importPreviewArea.innerHTML = '';
            importErrorsArea.innerHTML = '';
            downloadErrorsLink.classList.add('hidden');
        }

        importPreviewBtn?.addEventListener('click', function() {
            const file = importFileInput.files[0];
            if (!file) {
                alert('Choisissez un fichier XLSX à analyser');
                return;
            }

            const fd = new FormData();
            fd.append('file', file);

            importPreviewBtn.disabled = true;
            importPreviewBtn.textContent = 'Analyse en cours...';

            fetch('<?php echo BASE_URL; ?>/api/product_import_preview.php', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                })
                .then(r => r.json())
                .then(data => {
                    importPreviewBtn.disabled = false;
                    importPreviewBtn.textContent = 'Analyser';
                    if (data.error) {
                        alert(data.error);
                        return;
                    }

                    // show modal
                    importModal.classList.remove('hidden');

                    importSummary.innerHTML = `<p>Fichier: <strong>${data.filename || ''}</strong></p>` +
                        `<p>Total: ${data.summary.total}, Valides: ${data.summary.valid_count}, Erreurs: ${data.summary.error_count}</p>`;

                    // preview valid
                    let html = '';
                    if (data.preview.valid && data.preview.valid.length) {
                        html += '<h4 class="font-semibold mb-2">Aperçu lignes valides</h4>';
                        html += '<div class="overflow-x-auto"><table class="w-full text-sm border">';
                        html += '<thead class="bg-gray-50"><tr>' +
                            '<th class="p-2">Ligne</th><th class="p-2">SKU</th><th class="p-2">Nom</th><th class="p-2">Famille</th><th class="p-2">Catégorie</th><th class="p-2">Prix vente</th>' +
                            '</tr></thead><tbody>';
                        data.preview.valid.forEach(r => {
                            html += '<tr class="border-t"><td class="p-2">' + r.row + '</td>' +
                                '<td class="p-2">' + (r.sku || '') + '</td>' +
                                '<td class="p-2">' + (r.name || '') + '</td>' +
                                '<td class="p-2">' + (r.family_name || '') + '</td>' +
                                '<td class="p-2">' + (r.category_name || '') + '</td>' +
                                '<td class="p-2">' + (r.selling_price || '') + '</td></tr>';
                        });
                        html += '</tbody></table></div>';
                    } else {
                        html += '<p>Aucun aperçu disponible pour les lignes valides.</p>';
                    }
                    importPreviewArea.innerHTML = html;

                    // errors
                    let errHtml = '';
                    if (data.preview.errors && data.preview.errors.length) {
                        errHtml += '<h4 class="font-semibold mb-2 text-red-600">Erreurs (extrait)</h4><ul class="list-disc pl-6">';
                        data.preview.errors.forEach(e => {
                            errHtml += '<li class="mb-1">Ligne ' + e.row + ': ' + (e.errors ? e.errors.join(' | ') : '') + '</li>';
                        });
                        errHtml += '</ul>';
                    } else {
                        errHtml += '<p>Aucune erreur détectée.</p>';
                    }
                    importErrorsArea.innerHTML = errHtml;

                    // attach import id to confirm button
                    confirmImportBtn.dataset.importId = data.import_id;
                    downloadErrorsLink.href = '<?php echo BASE_URL; ?>/api/product_import_errors.php?import_id=' + encodeURIComponent(data.import_id);
                    if ((data.summary.error_count ?? 0) > 0) downloadErrorsLink.classList.remove('hidden');
                    else downloadErrorsLink.classList.add('hidden');

                })
                .catch(err => {
                    console.error(err);
                    alert('Erreur pendant l\'analyse');
                    importPreviewBtn.disabled = false;
                    importPreviewBtn.textContent = 'Analyser';
                });
        });

        confirmImportBtn?.addEventListener('click', function() {
            const token = this.dataset.importId;
            if (!token) return alert('Import_id introuvable');
            if (!confirm('Confirmer l\'import des produits validés ?')) return;

            this.disabled = true;
            this.textContent = 'Import en cours...';

            fetch('<?php echo BASE_URL; ?>/api/product_import_execute.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: 'import_id=' + encodeURIComponent(token),
                    credentials: 'same-origin'
                })
                .then(r => r.json())
                .then(res => {
                    this.disabled = false;
                    this.textContent = 'Confirmer l\'import';
                    if (res.error) return alert('Erreur: ' + res.error);
                    closeImportModal();
                    alert('Import terminé. Créés: ' + (res.created || 0) + ', Mis à jour: ' + (res.updated || 0) + ', Erreurs: ' + (res.errors || 0));
                    // reload to show new products
                    window.location.reload();
                })
                .catch(e => {
                    console.error(e);
                    alert('Erreur pendant l\'import');
                    this.disabled = false;
                    this.textContent = 'Confirmer l\'import';
                });
        });
    </script>
</body>

</html>

<?php
$pageContent = ob_get_clean();
$pageTitle = 'Produits - ' . APP_NAME;
include 'views/layout.php';
?>