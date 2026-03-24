<?php
// Classe pour gérer les mouvements de stock


class StockMouvment
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Créer un mouvement de stock
     */
    public function create($data)
    {
        if (!is_numeric($data['product_id']) || $data['product_id'] <= 0) {
            throw new Exception("Le produit doit être valide");
        }
        try {
            require_once __DIR__ . '/Product.php';
            $productModel = new Product($this->pdo);
            $startedTransaction = false;
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $startedTransaction = true;
            }
            $product = $productModel->getById($data['product_id']);
            if (!$product) {
                throw new Exception("Le produit n'existe pas");
            }
            // Générer une référence unique si non fournie
            $reference = trim($data['reference'] ?? '');
            if ($reference === '') {
                $reference = $this->generateReference($data['type'] ?? 'in', $data['product_id'] ?? null);
                $data['reference'] = $reference;
            }

            // Ajouter le mouvement
            $stmt = $this->pdo->prepare("
                INSERT INTO stock_mouvments (product_id, type, quantity, unit_value, date, old_stock, new_stock, reference, reason, user_id, supplier_id, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $newStock = $data['type'] === 'out' ? $product['quantity_stock'] - $data['quantity'] : $product['quantity_stock'] + $data['quantity'];
            $data['old_stock'] = $product['quantity_stock'];
            $data['new_stock'] = $newStock;
            $unitValue = $data['type'] === 'out' ? $product['selling_price'] : $product['purchase_price'];
            $result = $stmt->execute([
                $data['product_id'],
                $data['type'],
                $data['quantity'],
                $unitValue,
                $data['date'] ?? date('Y-m-d'),
                $data['old_stock'] ?? 0,
                $data['new_stock'] ?? 0,
                $data['reference'] ?? null,
                $data['reason'] ?? null,
                $data['user_id'],
                $data['supplier_id'] ?? null,
                $data['notes'] ?? null
            ]);

            if (!$result) {
                throw new Exception("Erreur lors de l'insertion du mouvement");
            }

            // Mettre à jour la quantité en stock selon le type
            $type = strtolower($data['type']);
            if ($type === 'in' || $type === 'initial') {
                $stmt = $this->pdo->prepare("UPDATE products SET quantity_stock = quantity_stock + ? WHERE id = ?");
                $stmt->execute([$data['quantity'], $data['product_id']]);
            } elseif ($type === 'out') {
                $stmt = $this->pdo->prepare("UPDATE products SET quantity_stock = quantity_stock - ? WHERE id = ?");
                $stmt->execute([$data['quantity'], $data['product_id']]);
            } elseif ($type === 'adjustment') {
                // adjustment may be positive or negative
                $stmt = $this->pdo->prepare("UPDATE products SET quantity_stock = quantity_stock + ? WHERE id = ?");
                $stmt->execute([$data['quantity'], $data['product_id']]);
            } elseif ($type === 'inventory') {
                // inventory mouvments are markers/reference points — do not change product stock here
            } else {
                // fallback: treat as addition
                $stmt = $this->pdo->prepare("UPDATE products SET quantity_stock = quantity_stock + ? WHERE id = ?");
                $stmt->execute([$data['quantity'], $data['product_id']]);
            }

            if ($startedTransaction) {
                $this->pdo->commit();
            }
            return true;
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return false;
        }
    }
    // updateAllDates
    public function updateDate($mouvmentId, $newDate)
    {
        try {
            $stmt = $this->pdo->prepare("UPDATE stock_mouvments SET date = ? WHERE id = ?");
            return $stmt->execute([$newDate, $mouvmentId]);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Génère une référence unique pour un mouvement
     */
    public function generateReference($type = 'in', $productId = null)
    {
        $prefix = 'MOV';
        if (strtolower($type) === 'initial') {
            $prefix = 'INIT';
        }

        $date = date('Ymd');

        // Boucle jusqu'à trouver une reference non utilisée (faible risque de collision)
        do {
            try {
                $rand = strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
            } catch (Exception $e) {
                $rand = strtoupper(dechex(mt_rand(0, 0xffff)));
            }
            $ref = sprintf("%s-%s-%s", $prefix, $date, $rand);

            $stmt = $this->pdo->prepare("SELECT COUNT(*) as c FROM stock_mouvments WHERE reference = ?");
            $stmt->execute([$ref]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } while ($row && $row['c'] > 0);

        return $ref;
    }

    /**
     * Lister les mouvements
     */
    public function getAll($limit = null, $offset = 0)
    {
        $query = "
            SELECT sm.*, p.name as product_name, p.sku, u.firstname, u.lastname, s.name as supplier_name
            FROM stock_mouvments sm
            LEFT JOIN products p ON sm.product_id = p.id
            LEFT JOIN users u ON sm.user_id = u.id
            LEFT JOIN suppliers s ON sm.supplier_id = s.id
            ORDER BY sm.created_at DESC
        ";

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
     * Lister les mouvements d'un produit
     */
    public function getByProduct($productId, $limit = 50)
    {
        $stmt = $this->pdo->prepare("
            SELECT sm.*, u.firstname, u.lastname, s.name as supplier_name
            FROM stock_mouvments sm
            LEFT JOIN users u ON sm.user_id = u.id
            LEFT JOIN suppliers s ON sm.supplier_id = s.id
            WHERE sm.product_id = ?
            ORDER BY sm.created_at DESC
            LIMIT ?
        ");
        $stmt->execute([$productId, $limit]);
        return $stmt->fetchAll();
    }

    /**
     * Compter les mouvements
     */
    public function count()
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) as count FROM stock_mouvments");
        $stmt->execute();
        return $stmt->fetch()['count'];
    }

    /**
     * Lister les mouvements filtrés
     */
    public function getFiltered($filters = [], $limit = null, $offset = 0)
    {
        $query = "
            SELECT sm.*, p.name as product_name, p.sku, u.firstname, u.lastname, s.name as supplier_name
            FROM stock_mouvments sm
            LEFT JOIN products p ON sm.product_id = p.id
            LEFT JOIN users u ON sm.user_id = u.id
            LEFT JOIN suppliers s ON sm.supplier_id = s.id
            WHERE 1=1
        ";

        $params = [];

        // Filtre par nom de produit
        if (!empty($filters['search'])) {
            $query .= " AND (p.name LIKE ? OR p.sku LIKE ? OR sm.reference LIKE ?)";
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        // Filtre par produit
        if (!empty($filters['product_id'])) {
            $query .= " AND sm.product_id = ?";
            $params[] = $filters['product_id'];
        }

        // Filtre par type
        if (!empty($filters['type'])) {
            $query .= " AND sm.type = ?";
            $params[] = $filters['type'];
        }

        // Filtre par date depuis
        if (!empty($filters['date_from'])) {
            $query .= " AND DATE(sm.date) >= ?";
            $params[] = $filters['date_from'];
        }

        // Filtre par date jusqu'à
        if (!empty($filters['date_to'])) {
            $query .= " AND DATE(sm.date) <= ?";
            $params[] = $filters['date_to'];
        }

        $query .= " ORDER BY sm.date DESC";

        if ($limit) {
            $query .= " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }

        $stmt = $this->pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    public function getTotalStockValue($filters = [], $limit = null, $offset = 0)
    {
        $query = "
            SELECT sm.*, SUM(sm.quantity) as total_quantity, SUM(sm.unit_value*sm.quantity) as total_value, p.name as product_name, p.sku, u.firstname, u.lastname, s.name as supplier_name
            FROM stock_mouvments sm
            LEFT JOIN products p ON sm.product_id = p.id
            LEFT JOIN users u ON sm.user_id = u.id
            LEFT JOIN suppliers s ON sm.supplier_id = s.id
            WHERE 1=1
        ";

        $params = [];

        // Filtre par nom de produit
        if (!empty($filters['search'])) {
            $query .= " AND (p.name LIKE ? OR p.sku LIKE ? OR sm.reference LIKE ?)";
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        // Filtre par produit
        if (!empty($filters['product_id'])) {
            $query .= " AND sm.product_id = ?";
            $params[] = $filters['product_id'];
        }

        // Filtre par type
        if (!empty($filters['type']) && in_array($filters['type'], ["in", "out"])) {
            $query .= " AND sm.type = ?";
            $params[] = $filters['type'];
        } else {
            $query .= " AND (sm.type = ? OR sm.type = ?)";
            $params[] = 'in';
            $params[] = 'out';
        }

        // Filtre par date depuis
        if (!empty($filters['date_from'])) {
            $query .= " AND DATE(sm.date) >= ?";
            $params[] = $filters['date_from'];
        }

        // Filtre par date jusqu'à
        if (!empty($filters['date_to'])) {
            $query .= " AND DATE(sm.date) <= ?";
            $params[] = $filters['date_to'];
        }

        $query .= " ORDER BY sm.date DESC";

        if ($limit) {
            $query .= " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }

        $stmt = $this->pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetch();
    }

    /**
     * Compter les mouvements filtrés
     */
    public function countFiltered($filters = [])
    {
        $query = "SELECT COUNT(*) as count FROM stock_mouvments sm LEFT JOIN products p ON sm.product_id = p.id WHERE 1=1";
        $params = [];

        // Filtre par nom de produit
        if (!empty($filters['search'])) {
            $query .= " AND (p.name LIKE ? OR p.sku LIKE ?)";
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        // Filtre par produit
        if (!empty($filters['product_id'])) {
            $query .= " AND sm.product_id = ?";
            $params[] = $filters['product_id'];
        }

        // Filtre par type
        if (!empty($filters['type'])) {
            $query .= " AND sm.type = ?";
            $params[] = $filters['type'];
        }

        // Filtre par date depuis
        if (!empty($filters['date_from'])) {
            $query .= " AND DATE(sm.date) >= ?";
            $params[] = $filters['date_from'];
        }

        // Filtre par date jusqu'à
        if (!empty($filters['date_to'])) {
            $query .= " AND DATE(sm.date) <= ?";
            $params[] = $filters['date_to'];
        }

        $stmt = $this->pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetch()['count'];
    }

    /**
     * Retourne le dernier détail d'inventaire validé pour un produit (si existant)
     */
    public function getLastValidatedInventoryDetail($productId)
    {
        $stmt = $this->pdo->prepare(
            "SELECT i.id as session_id, i.end_date, d.actual_quantity
             FROM inventory_sessions i
             JOIN inventory_details d ON d.session_id = i.id
             WHERE d.product_id = ? AND i.status = 'validated'
             ORDER BY i.end_date DESC LIMIT 1"
        );
        $stmt->execute([$productId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Retourne le premier mouvement INITIAL (point de départ) pour un produit
     */
    public function getInitialmouvment($productId)
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM stock_mouvments WHERE product_id = ? AND LOWER(type) = 'initial' ORDER BY created_at ASC LIMIT 1"
        );
        $stmt->execute([$productId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Calculer le stock final en partant d'une référence (dernier inventaire validé ou mouvement INITIAL)
     */
    public function computeStock($productId)
    {
        $lastInv = $this->getLastValidatedInventoryDetail($productId);
        $baseQty = null;
        $baseDate = null;

        if ($lastInv) {
            $baseQty = (float)$lastInv['actual_quantity'];
            $baseDate = $lastInv['end_date'];
        } else {
            $initial = $this->getInitialmouvment($productId);
            if ($initial) {
                $baseQty = (float)$initial['quantity'];
                $baseDate = $initial['created_at'];
            }
        }

        $params = [$productId];
        $dateClause = '';
        if ($baseDate) {
            $dateClause = ' AND sm.created_at > ?';
            $params[] = $baseDate;
        }

        $sql = "SELECT 
                    COALESCE(SUM(CASE WHEN LOWER(sm.type) = 'in' OR LOWER(sm.type) = 'initial' THEN sm.quantity END),0) AS total_in,
                    COALESCE(SUM(CASE WHEN LOWER(sm.type) = 'out' THEN sm.quantity END),0) AS total_out,
                    COALESCE(SUM(CASE WHEN LOWER(sm.type) = 'adjustment' THEN sm.quantity END),0) AS total_adjust
                FROM stock_mouvments sm
                WHERE sm.product_id = ?" . $dateClause;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $tot = $stmt->fetch(PDO::FETCH_ASSOC);

        $totalIn = (float)($tot['total_in'] ?? 0);
        $totalOut = (float)($tot['total_out'] ?? 0);
        $totalAdjust = (float)($tot['total_adjust'] ?? 0);

        if ($baseQty !== null) {
            $final = $baseQty + $totalIn - $totalOut + $totalAdjust;
        } else {
            // Pas de référence: on somme tous les mouvements (initials included)
            $stmtAll = $this->pdo->prepare(
                "SELECT 
                    COALESCE(SUM(CASE WHEN LOWER(sm.type) = 'in' OR LOWER(sm.type) = 'initial' THEN sm.quantity END),0) AS total_in,
                    COALESCE(SUM(CASE WHEN LOWER(sm.type) = 'out' THEN sm.quantity END),0) AS total_out,
                    COALESCE(SUM(CASE WHEN LOWER(sm.type) = 'adjustment' THEN sm.quantity END),0) AS total_adjust
                FROM stock_mouvments sm
                WHERE sm.product_id = ?"
            );
            $stmtAll->execute([$productId]);
            $totAll = $stmtAll->fetch(PDO::FETCH_ASSOC);
            $final = (float)($totAll['total_in'] ?? 0) - (float)($totAll['total_out'] ?? 0) + (float)($totAll['total_adjust'] ?? 0);
            $baseQty = null;
        }

        return [
            'base_quantity' => $baseQty,
            'base_date' => $baseDate,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'total_adjust' => $totalAdjust,
            'final_stock' => $final
        ];
    }
}
