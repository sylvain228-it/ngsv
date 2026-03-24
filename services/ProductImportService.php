<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

class ProductImportService
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    // Parse Excel file and return arrays: validRows and errors
    public function parseFile(string $filePath)
    {
        try {
            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($filePath);
            $sheet = $spreadsheet->getActiveSheet();
        } catch (\Throwable $e) {
            throw new \RuntimeException('Impossible de lire le fichier Excel: ' . $e->getMessage());
        }

        $highestRow = $sheet->getHighestRow();

        $results = [
            'total' => 0,
            'valid' => [],
            'errors' => []
        ];

        $seenSkus = [];

        // Prepare cached statements for mapping
        $stmtFamily = $this->pdo->prepare('SELECT id FROM product_families WHERE name = ? LIMIT 1');
        $stmtCategory = $this->pdo->prepare('SELECT id FROM categories WHERE name = ? LIMIT 1');
        $stmtSupplier = $this->pdo->prepare('SELECT id FROM suppliers WHERE name = ? LIMIT 1');
        $stmtUnit = $this->pdo->prepare('SELECT id FROM units WHERE name = ? OR symbol = ? LIMIT 1');
        $stmtSku = $this->pdo->prepare('SELECT id FROM products WHERE sku = ? LIMIT 1');

        for ($row = 2; $row <= $highestRow; $row++) {

            $sku = trim((string)$sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(1) . $row)->getValue());
            $name = trim((string)$sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(2) . $row)->getValue());
            $familyName = trim((string)$sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(3) . $row)->getValue());
            $categoryName = trim((string)$sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(4) . $row)->getValue());
            $supplierName = trim((string)$sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(5) . $row)->getValue());
            $purchasePrice = $sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(6) . $row)->getValue();
            $sellingPrice = $sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(7) . $row)->getValue();
            $initialStock = $sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(8) . $row)->getValue();
            $minimumStock = $sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(9) . $row)->getValue();
            $unitName = trim((string)$sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(10) . $row)->getValue());
            $barcode = trim((string)$sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(11) . $row)->getValue());

            // skip completely empty rows
            $allEmpty = ($sku === '' && $name === '' && $familyName === '' && $categoryName === '' && $supplierName === '' && $unitName === '' && $barcode === '' && ($purchasePrice === null || $purchasePrice === '') && ($sellingPrice === null || $sellingPrice === '') && ($initialStock === null || $initialStock === '') && ($minimumStock === null || $minimumStock === ''));
            if ($allEmpty) continue;

            $results['total']++;

            $rowData = [
                'row' => $row,
                'sku' => $sku,
                'name' => $name,
                'family_name' => $familyName,
                'category_name' => $categoryName,
                'supplier_name' => $supplierName,
                'purchase_price' => $purchasePrice,
                'selling_price' => $sellingPrice,
                'initial_stock' => $initialStock,
                'minimum_stock' => $minimumStock,
                'unit_name' => $unitName,
                'barcode' => $barcode,
            ];

            $errors = [];

            // Required fields
            if ($name === '') {
                $errors[] = 'Nom du produit manquant';
            }
            if ($familyName === '') {
                $errors[] = 'Famille manquante';
            }
            if ($sellingPrice === '' || !is_numeric($sellingPrice)) {
                $errors[] = 'Prix de vente invalide ou manquant';
            }

            // SKU uniqueness check (in-file)
            if ($sku !== '') {
                if (isset($seenSkus[$sku])) {
                    $errors[] = 'SKU dupliqué dans le fichier';
                } else {
                    $seenSkus[$sku] = true;
                    // check DB
                    $stmtSku->execute([$sku]);
                    $exists = $stmtSku->fetch();
                    if ($exists) {
                        $rowData['existing_product_id'] = $exists['id'];
                    }
                }
            }

            // Numeric checks
            if ($purchasePrice !== '' && !is_numeric($purchasePrice)) $errors[] = 'Prix d\'achat invalide';
            if ($initialStock !== '' && !is_numeric($initialStock)) $errors[] = 'Stock initial invalide';
            if ($minimumStock !== '' && !is_numeric($minimumStock)) $errors[] = 'Stock minimum invalide';

            // Map references
            // Family
            $familyId = null;
            if ($familyName !== '') {
                $stmtFamily->execute([$familyName]);
                $f = $stmtFamily->fetch();
                if ($f) $familyId = $f['id'];
                else $errors[] = 'Famille introuvable';
            }

            // Category
            $categoryId = null;
            if ($categoryName !== '') {
                $stmtCategory->execute([$categoryName]);
                $c = $stmtCategory->fetch();
                if ($c) $categoryId = $c['id'];
                else $errors[] = 'Catégorie introuvable';
            }

            // Supplier
            $supplierId = null;
            if ($supplierName !== '') {
                $stmtSupplier->execute([$supplierName]);
                $s = $stmtSupplier->fetch();
                if ($s) $supplierId = $s['id'];
                else $errors[] = 'Fournisseur introuvable';
            }

            // Unit
            $unitId = null;
            if ($unitName !== '') {
                $stmtUnit->execute([$unitName, $unitName]);
                $u = $stmtUnit->fetch();
                if ($u) $unitId = $u['id'];
                else $errors[] = 'Unité introuvable';
            }

            if (!empty($errors)) {
                $results['errors'][] = ['row' => $row, 'errors' => $errors, 'data' => $rowData];
            } else {
                $rowData['family_id'] = $familyId;
                $rowData['category_id'] = $categoryId;
                $rowData['supplier_id'] = $supplierId;
                $rowData['unit_id'] = $unitId;
                $rowData['purchase_price'] = $purchasePrice === '' ? 0 : floatval($purchasePrice);
                $rowData['selling_price'] = floatval($sellingPrice);
                $rowData['initial_stock'] = $initialStock === '' ? 0 : intval($initialStock);
                $rowData['minimum_stock'] = $minimumStock === '' ? 0 : intval($minimumStock);
                $results['valid'][] = $rowData;
            }
        }

        return $results;
    }

    // Save parsed data to temp JSON file and return token
    public function saveTempData(array $data)
    {
        $dir = __DIR__ . '/../uploads/imports';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $token = uniqid('imp_', true);
        $path = $dir . '/import_' . $token . '.json';
        file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE));
        return $token;
    }

    public function loadTempData(string $token)
    {
        $path = __DIR__ . '/../uploads/imports/import_' . $token . '.json';
        if (!file_exists($path)) return null;
        $json = file_get_contents($path);
        return json_decode($json, true);
    }

    public function removeTempData(string $token)
    {
        $path = __DIR__ . '/../uploads/imports/import_' . $token . '.json';
        if (file_exists($path)) @unlink($path);
    }
}
