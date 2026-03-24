<?php
// Classe pour gérer les produits

class Product
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Obtenir tous les produits
     */
    public function getAll($active = true, $limit = null, $offset = 0)
    {
        $query = "SELECT 
            p.id,
            p.sku,
            p.name,
            p.barcode,
            p.quantity_stock,
            p.minimum_stock,
            p.purchase_price,
            p.selling_price,
            pf.name AS family_name,
            pf.id AS family_id,
            c.name AS category_name,
            c.id AS category_id,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            s.name AS supplier_name,
            (p.quantity_stock * p.purchase_price) AS stock_value,
            (p.quantity_stock * p.selling_price) AS stock_selling_value,
            p.active,
            p.description,
            p.image
        FROM products p
        LEFT JOIN product_families pf ON p.family_id = pf.id
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN units u ON p.unit_id = u.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id";

        if ($active) {
            $query .= " WHERE p.active = TRUE";
        }
        $query .= " ORDER BY p.name";

        if ($limit) {
            $query .= " LIMIT ? OFFSET ?";
            $stmt = $this->pdo->prepare($query);
            $stmt->execute([$limit, $offset]);
        } else {
            $stmt = $this->pdo->prepare($query);
            $stmt->execute();
        }

        return $stmt->fetchAll();
    }

    /**
     * Compter les produits
     */
    public function count($active = true, $search = null, $familyName = null, $categoryName = null, $filterStock = null)
    {
        $query = "SELECT COUNT(*) as count FROM products p
                 LEFT JOIN product_families pf ON p.family_id = pf.id
                 LEFT JOIN categories c ON p.category_id = c.id
                 WHERE 1=1";
        $params = [];

        if ($active) {
            $query .= " AND p.active = TRUE";
        }

        if ($search) {
            $query .= " AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ? )";
            $term = "%{$search}%";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        if (!empty($familyName)) {
            $query .= " AND pf.name = ?";
            $params[] = $familyName;
        }

        if (!empty($categoryName)) {
            $query .= " AND c.name = ?";
            $params[] = $categoryName;
        }
        if (!empty($filterStock)) {
            if ($filterStock === 'low_stock') {
                $query .= " AND p.quantity_stock < p.minimum_stock";
            } elseif ($filterStock === 'out_of_stock') {
                $query .= " AND p.quantity_stock = 0";
            }
        }


        $stmt = $this->pdo->prepare($query);
        $stmt->execute($params);
        $res = $stmt->fetch();
        return $res ? $res['count'] : 0;
    }

    /**
     * Obtenir tous les produits avec filtres optionnels
     */
    public function getFiltered($active = true, $limit = null, $offset = 0, $search = null, $familyName = null, $categoryName = null, $filterStock = null)
    {
        $query = "SELECT 
            p.id,
            p.sku,
            p.name,
            p.barcode,
            p.quantity_stock,
            p.minimum_stock,
            p.purchase_price,
            p.selling_price,
            pf.name AS family_name,
            pf.id AS family_id,
            c.name AS category_name,
            c.id AS category_id,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            s.name AS supplier_name,
            (p.quantity_stock * p.purchase_price) AS stock_value,
            (p.quantity_stock * p.selling_price) AS stock_selling_value,
            p.active,
            p.description,
            p.image
        FROM products p
        LEFT JOIN product_families pf ON p.family_id = pf.id
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN units u ON p.unit_id = u.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id
        WHERE 1=1";
        $params = [];

        if ($active) {
            $query .= " AND p.active = TRUE";
        }

        if ($search) {
            $query .= " AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ? )";
            $term = "%{$search}%";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        if (!empty($familyName)) {
            $query .= " AND pf.name = ?";
            $params[] = $familyName;
        }

        if (!empty($categoryName)) {
            $query .= " AND c.name = ?";
            $params[] = $categoryName;
        }
        if (!empty($categoryName)) {
            $query .= " AND c.name = ?";
            $params[] = $categoryName;
        }
        if (!empty($filterStock)) {
            if ($filterStock === 'low_stock') {
                $query .= " AND p.quantity_stock < p.minimum_stock";
            } elseif ($filterStock === 'out_of_stock') {
                $query .= " AND p.quantity_stock = 0";
            }
        }

        $query .= " ORDER BY p.name";

        if ($limit) {
            $query .= " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            $stmt = $this->pdo->prepare($query);
            $stmt->execute($params);
        } else {
            $stmt = $this->pdo->prepare($query);
            $stmt->execute($params);
        }

        return $stmt->fetchAll();
    }

    /**
     * Obtenir un produit par ID
     */
    public function getById($id)
    {
        $stmt = $this->pdo->prepare("SELECT 
            p.id,
            p.sku,
            p.name,
            p.barcode,
            p.quantity_stock,
            p.minimum_stock,
            p.purchase_price,
            p.selling_price,
            p.created_at,
            pf.name AS family_name,
            pf.id AS family_id,
            c.name AS category_name,
            c.id AS category_id,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            s.name AS supplier_name,
            (p.quantity_stock * p.purchase_price) AS stock_value,
            (p.quantity_stock * p.selling_price) AS stock_selling_value,
            p.active,
            p.description,
            p.image
        FROM products p
        LEFT JOIN product_families pf ON p.family_id = pf.id
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN units u ON p.unit_id = u.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id
        WHERE p.id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    /**
     * Obtenir un produit par code-barres
     */
    public function getByBarcode($barcode)
    {
        $stmt = $this->pdo->prepare("SELECT 
            p.id,
            p.sku,
            p.name,
            p.barcode,
            p.quantity_stock,
            p.minimum_stock,
            p.purchase_price,
            p.selling_price,
            pf.name AS family_name,
            pf.id AS family_id,
            c.name AS category_name,
            c.id AS category_id,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            s.name AS supplier_name,
            (p.quantity_stock * p.purchase_price) AS stock_value,
            (p.quantity_stock * p.selling_price) AS stock_selling_value,
            p.active,
            p.description,
            p.image
        FROM products p
        LEFT JOIN product_families pf ON p.family_id = pf.id
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN units u ON p.unit_id = u.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id
        WHERE p.barcode = ?");
        $stmt->execute([$barcode]);
        return $stmt->fetch();
    }

    /**
     * Créer un produit
     */
    public function create($data)
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO products (sku, name, description, family_id, category_id, supplier_id, 
                                 unit_id, purchase_price, selling_price, quantity_stock, 
                                 minimum_stock, barcode, image, active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $result = $stmt->execute([
            $data['sku'],
            $data['name'],
            $data['description'] ?? '',
            $data['family_id'],
            $data['category_id'],
            ($data['supplier_id'] && !empty($data['supplier_id'])) ? $data['supplier_id'] : null,
            $data['unit_id'],
            $data['purchase_price'] ?? 0,
            $data['selling_price'] ?? 0,
            $data['quantity_stock'] ?? 0,
            $data['minimum_stock'] ?? 0,
            ($data['barcode'] && !empty($data['barcode'])) ? $data['barcode'] : null,
            $data['image'] ?? null,
            $data['active'] ?? true
        ]);
        return $result ? $this->pdo->lastInsertId() : false;
    }

    /**
     * Mettre à jour un produit
     */
    public function update($id, $data)
    {
        $fields = [];
        $values = [];

        foreach ($data as $key => $value) {
            $fields[] = "$key = ?";
            $values[] = $value;
        }

        $values[] = $id;

        $stmt = $this->pdo->prepare("UPDATE products SET " . implode(", ", $fields) . " WHERE id = ?");
        return $stmt->execute($values);
    }

    /**
     * Rechercher les produits
     */
    public function search($query, $limit = 20)
    {
        $searchTerm = "%{$query}%";
        $stmt = $this->pdo->prepare("
            SELECT 
                p.id,
                p.sku,
                p.name,
                p.barcode,
                p.quantity_stock,
                p.minimum_stock,
                p.purchase_price,
                p.selling_price,
                pf.name AS family_name,
                pf.id AS family_id,
                c.name AS category_name,
                c.id AS category_id,
                u.name AS unit_name,
                u.symbol AS unit_symbol,
                s.name AS supplier_name,
                (p.quantity_stock * p.purchase_price) AS stock_value,
                (p.quantity_stock * p.selling_price) AS stock_selling_value,
                p.active,
                p.description,
                p.image
            FROM products p
            LEFT JOIN product_families pf ON p.family_id = pf.id
            LEFT JOIN categories c ON p.category_id = c.id
            LEFT JOIN units u ON p.unit_id = u.id
            LEFT JOIN suppliers s ON p.supplier_id = s.id
            WHERE (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)
            AND p.active = TRUE
            LIMIT ?
        ");
        $stmt->execute([$searchTerm, $searchTerm, $searchTerm, $limit]);
        return $stmt->fetchAll();
    }

    /**
     * Lister par catégorie
     */
    public function getByCategory($categoryId)
    {
        $stmt = $this->pdo->prepare("SELECT 
            p.id,
            p.sku,
            p.name,
            p.barcode,
            p.quantity_stock,
            p.minimum_stock,
            p.purchase_price,
            p.selling_price,
            pf.name AS family_name,
            pf.id AS family_id,
            c.name AS category_name,
            c.id AS category_id,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            s.name AS supplier_name,
            (p.quantity_stock * p.purchase_price) AS stock_value,
            (p.quantity_stock * p.selling_price) AS stock_selling_value,
            p.active,
            p.description,
            p.image
        FROM products p
        LEFT JOIN product_families pf ON p.family_id = pf.id
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN units u ON p.unit_id = u.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id
        WHERE p.category_id = ? AND p.active = TRUE
        ORDER BY p.name");
        $stmt->execute([$categoryId]);
        return $stmt->fetchAll();
    }

    /**
     * Lister par fournisseur
     */
    public function getBySupplier($supplierId)
    {
        $stmt = $this->pdo->prepare("SELECT 
            p.id,
            p.sku,
            p.name,
            p.barcode,
            p.quantity_stock,
            p.minimum_stock,
            p.purchase_price,
            p.selling_price,
            pf.name AS family_name,
            pf.id AS family_id,
            c.name AS category_name,
            c.id AS category_id,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            s.name AS supplier_name,
            (p.quantity_stock * p.purchase_price) AS stock_value,
            (p.quantity_stock * p.selling_price) AS stock_selling_value,
            p.active,
            p.description,
            p.image
        FROM products p
        LEFT JOIN product_families pf ON p.family_id = pf.id
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN units u ON p.unit_id = u.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id
        WHERE p.supplier_id = ? AND p.active = TRUE
        ORDER BY p.name");
        $stmt->execute([$supplierId]);
        return $stmt->fetchAll();
    }

    /**
     * Obtenir les produits en stock faible
     */
    public function getLowStock()
    {
        $stmt = $this->pdo->prepare("SELECT 
            p.id,
            p.sku,
            p.name,
            p.barcode,
            p.quantity_stock,
            p.minimum_stock,
            p.purchase_price,
            p.selling_price,
            pf.name AS family_name,
            pf.id AS family_id,
            c.name AS category_name,
            c.id AS category_id,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            s.name AS supplier_name,
            (p.quantity_stock * p.purchase_price) AS stock_value,
            (p.quantity_stock * p.selling_price) AS stock_selling_value,
            p.active,
            p.description,
            p.image
        FROM products p
        LEFT JOIN product_families pf ON p.family_id = pf.id
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN units u ON p.unit_id = u.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id
        WHERE p.quantity_stock < p.minimum_stock AND p.active = TRUE
        ORDER BY p.name");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Obtenir les produits en rupture de stock
     */
    public function getOutOfStock()
    {
        $stmt = $this->pdo->prepare("SELECT 
            p.id,
            p.sku,
            p.name,
            p.barcode,
            p.quantity_stock,
            p.minimum_stock,
            p.purchase_price,
            p.selling_price,
            pf.name AS family_name,
            pf.id AS family_id,
            c.name AS category_name,
            c.id AS category_id,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            s.name AS supplier_name,
            (p.quantity_stock * p.purchase_price) AS stock_value,
            (p.quantity_stock * p.selling_price) AS stock_selling_value,
            p.active,
            p.description,
            p.image
        FROM products p
        LEFT JOIN product_families pf ON p.family_id = pf.id
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN units u ON p.unit_id = u.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id
        WHERE p.quantity_stock = 0 AND p.active = TRUE
        ORDER BY p.name");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Supprimer un produit
     */
    public function delete($id)
    {
        $stmt = $this->pdo->prepare("UPDATE products SET active = FALSE WHERE id = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Générer un SKU unique
     */
    public function generateUniqueSku()
    {
        // Format: PRD-YYYYMMDD-XXXXX (5 chiffres aléatoires)
        $date = date('Ymd');
        $maxAttempts = 100;

        for ($i = 0; $i < $maxAttempts; $i++) {
            $random = str_pad(mt_rand(0, 99999), 5, '0', STR_PAD_LEFT);
            $sku = "PRD-" . $date . "-" . $random;

            // Vérifier l'unicité
            if (!$this->skuExists($sku)) {
                return $sku;
            }
        }

        // Fallback: timestamp + random
        return "PRD-" . time() . "-" . rand(1000, 9999);
    }

    /**
     * Générer un code-barres unique (EAN-13 format)
     */
    public function generateUniqueBarcode()
    {
        // Générer un EAN-13 simplifié (12 chiffres + checksum)
        $maxAttempts = 100;

        for ($i = 0; $i < $maxAttempts; $i++) {
            // Générer 12 chiffres aléatoires
            $code = '';
            for ($j = 0; $j < 12; $j++) {
                $code .= mt_rand(0, 9);
            }

            // Calculer le checksum (EAN-13)
            $checksum = $this->calculateEan13Checksum($code);
            $barcode = $code . $checksum;

            // Vérifier l'unicité
            if (!$this->barcodeExists($barcode)) {
                return $barcode;
            }
        }

        // Fallback
        return 'EAN-' . time() . '-' . rand(10000, 99999);
    }

    /**
     * Calculer le checksum EAN-13
     */
    private function calculateEan13Checksum($code)
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $digit = (int)$code[$i];
            $sum += $digit * (($i % 2 == 0) ? 1 : 3);
        }
        $checksum = (10 - ($sum % 10)) % 10;
        return $checksum;
    }

    /**
     * Vérifier si un SKU existe
     */
    public function skuExists($sku)
    {
        $stmt = $this->pdo->prepare("SELECT id FROM products WHERE sku = ?");
        $stmt->execute([$sku]);
        return $stmt->fetch() !== false;
    }

    /**
     * Vérifier si un code-barres existe
     */
    public function barcodeExists($barcode)
    {
        $stmt = $this->pdo->prepare("SELECT id FROM products WHERE barcode = ?");
        $stmt->execute([$barcode]);
        return $stmt->fetch() !== false;
    }
}
