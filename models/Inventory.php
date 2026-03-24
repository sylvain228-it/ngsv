<?php
// Classe pour gérer les sessions d'inventaire

class Inventory
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Créer une session d'inventaire
     */
    public function createSession($data)
    {
        try {
            $startedTransaction = false;
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $startedTransaction = true;
            }

            // Créer la session avec le nom fourni
            $sessionNumber = $data['name'] ?? ('INV-' . date('Ymd-His'));

            $stmt = $this->pdo->prepare("
                INSERT INTO inventory_sessions (session_number, user_id, status, start_date, notes)
                VALUES (?, ?, ?, ?, ?)
            ");

            $result = $stmt->execute([
                $sessionNumber,
                $data['user_id'],
                'draft',
                $data['start_date'] ?? date('Y-m-d'),
                $data['notes'] ?? null
            ]);

            if (!$result) {
                if ($startedTransaction) {
                    $this->pdo->rollBack();
                }
                return false;
            }

            $sessionId = $this->pdo->lastInsertId();

            // Initialiser automatiquement avec tous les produits actifs
            $this->initializeSessionDetails($sessionId);

            if ($startedTransaction) {
                $this->pdo->commit();
            }

            return $sessionId;
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return false;
        }
    }

    /**
     * Initialiser les détails de session avec tous les produits actifs
     */
    public function initializeSessionDetails($sessionId)
    {
        // Récupérer tous les produits actifs avec leur stock théorique
        $stmt = $this->pdo->prepare("
            SELECT id, quantity_stock
            FROM products
            WHERE active = 1
            ORDER BY name
        ");
        $stmt->execute();
        $products = $stmt->fetchAll();

        // Insérer un détail pour chaque produit
        $stmtDetail = $this->pdo->prepare("
            INSERT INTO inventory_details (session_id, product_id, theoretical_quantity, actual_quantity, difference, state)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        foreach ($products as $product) {
            $theoretical = (int)$product['quantity_stock'];
            $stmtDetail->execute([
                $sessionId,
                $product['id'],
                $theoretical,
                0,
                0 - $theoretical,  // écart initial = 0 - théorique
                'inventory'
            ]);
        }
    }

    /**
     * Ajouter un détail d'inventaire
     */
    public function addDetail($sessionId, $productId, $theoreticalQty, $actualQty, $notes = null)
    {
        $difference = $actualQty - $theoreticalQty;

        $stmt = $this->pdo->prepare(
            ""
                . "INSERT INTO inventory_details (session_id, product_id, theoretical_quantity, actual_quantity, difference, notes) "
                . "VALUES (?, ?, ?, ?, ?, ?) "
                . "ON DUPLICATE KEY UPDATE actual_quantity = ?, difference = ?, notes = ?"
        );

        return $stmt->execute([
            $sessionId,
            $productId,
            $theoreticalQty,
            $actualQty,
            $difference,
            $notes,
            $actualQty,
            $difference,
            $notes
        ]);
    }

    /**
     * Obtenir un détail d'inventaire par ID
     */
    public function getDetail($detailId)
    {
        $stmt = $this->pdo->prepare("
            SELECT id.*, p.name, p.sku, u.symbol as unit_symbol, f.name as family_name
            FROM inventory_details id
            LEFT JOIN products p ON id.product_id = p.id
            LEFT JOIN units u ON p.unit_id = u.id
            LEFT JOIN product_families f ON p.family_id = f.id
            WHERE id.id = ?
        ");
        $stmt->execute([$detailId]);
        return $stmt->fetch();
    }

    /**
     * Enregistrer l'inventorisation d'un produit
     */
    public function recordProductInventory($detailId, $actualQty, $notes = null)
    {
        // Récupérer le détail
        $detail = $this->getDetail($detailId);
        if (!$detail) {
            return false;
        }

        $difference = $actualQty - $detail['theoretical_quantity'];

        $stmt = $this->pdo->prepare("
            UPDATE inventory_details
            SET actual_quantity = ?, difference = ?, notes = ?, state = 'inventoried'
            WHERE id = ?
        ");

        return $stmt->execute([$actualQty, $difference, $notes, $detailId]);
    }

    /**
     * Vérifier si tous les produits d'une session sont inventorieds
     */
    public function allProductsInventoried($sessionId)
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as total, 
                   SUM(CASE WHEN state = 'inventoried' THEN 1 ELSE 0 END) as inventoried
            FROM inventory_details
            WHERE session_id = ?
        ");
        $stmt->execute([$sessionId]);
        $result = $stmt->fetch();

        $total = (int)$result['total'];
        $inventoried = (int)($result['inventoried'] ?? 0);

        return $total > 0 && $total === $inventoried;
    }

    /**
     * Obtenir les statistiques d'une session
     */
    public function getSessionStats($sessionId)
    {
        $stmt = $this->pdo->prepare("
            SELECT 
                COUNT(*) as total_products,
                SUM(CASE WHEN state = 'inventoried' THEN 1 ELSE 0 END) as inventoried,
                SUM(CASE WHEN state = 'inventory' THEN 1 ELSE 0 END) as not_inventoried,
                SUM(CASE WHEN difference = 0 THEN 1 ELSE 0 END) as conformes,
                SUM(CASE WHEN difference != 0 THEN 1 ELSE 0 END) as with_discrepancies,
                SUM(ABS(difference)) as total_absolute_difference
            FROM inventory_details
            WHERE session_id = ?
        ");
        $stmt->execute([$sessionId]);
        return $stmt->fetch();
    }

    /**
     * Obtenir une session d'inventaire
     */
    public function getSession($id)
    {
        $stmt = $this->pdo->prepare("
            SELECT i.*, CONCAT(u.firstname, ' ', u.lastname) as user_name
            FROM inventory_sessions i
            LEFT JOIN users u ON i.user_id = u.id
            WHERE i.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    /**
     * Obtenir les détails d'une session
     */
    public function getSessionDetails($sessionId,  $offset = 0, $limit = null, $search = '', $typeFilter = 'all')
    {
        $query = "
            SELECT id.*, p.name, p.sku, u.symbol as unit_symbol
            FROM inventory_details id
            LEFT JOIN products p ON id.product_id = p.id
            LEFT JOIN units u ON p.unit_id = u.id
            WHERE id.session_id = ?
        ";
        $params = [$sessionId];

        if (!empty($search)) {
            $query .= " AND (p.name LIKE ? OR p.sku LIKE ?)";
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        if (!empty($typeFilter) && in_array($typeFilter, ['inventoried', 'not_inventoried', 'all'])) {
            if ($typeFilter === 'inventoried') {
                $query .= " AND id.state = 'inventoried'";
            } elseif ($typeFilter === 'not_inventoried') {
                $query .= " AND id.state = 'inventory'";
            }
        }

        $query .= " ORDER BY id.updated_at ASC";

        if ($limit) {
            $query .= " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }

        $stmt = $this->pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countWithFilter($sessionId, $search = null, $typeFilter = null)
    {
        $query = "
            SELECT COUNT(*) as total
            FROM inventory_details id
            LEFT JOIN products p ON id.product_id = p.id
            WHERE id.session_id = ?
        ";
        $params = [$sessionId];

        if ($search) {
            $query .= " AND (p.name LIKE ? OR p.sku LIKE ?)";
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        if ($typeFilter) {
            if ($typeFilter === 'inventoried') {
                $query .= " AND id.state = 'inventoried'";
            } elseif ($typeFilter === 'not_inventoried') {
                $query .= " AND id.state = 'inventory'";
            }
        }

        $stmt = $this->pdo->prepare($query);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Lister les sessions
     */
    public function getSessions($limit = null, $offset = 0)
    {
        $query = "
            SELECT i.*, CONCAT(u.firstname, ' ', u.lastname) as user_name
            FROM inventory_sessions i
            LEFT JOIN users u ON i.user_id = u.id
            ORDER BY i.created_at DESC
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
     * Valider une session d'inventaire (clôturer)
     */
    public function validateSession($sessionId, $finalNotes = null)
    {
        try {
            $startedTransaction = false;
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $startedTransaction = true;
            }

            // Vérifier que tous les produits sont inventorieds
            if (!$this->allProductsInventoried($sessionId)) {
                if ($startedTransaction) {
                    $this->pdo->rollBack();
                }
                return false;
            }

            // Récupérer les détails
            $details = $this->getSessionDetails($sessionId);

            // Charger le modèle de mouvements pour enregistrer les mouvements INVENTAIRE
            require_once __DIR__ . '/StockMouvment.php';
            $mouvmentModel = new StockMouvment($this->pdo);

            foreach ($details as $detail) {
                // Créer un mouvement de type 'inventory' (marqueur de référence)
                $mouvmentModel->create([
                    'product_id' => $detail['product_id'],
                    'type' => 'inventory',
                    'quantity' => $detail['actual_quantity'],
                    'reference' => 'INV-' . $sessionId,
                    'reason' => 'Inventaire validé',
                    'user_id' => $_SESSION['user_id'] ?? 0,
                    'supplier_id' => null,
                    'notes' => null
                ]);

                if ($detail['difference'] != 0) {
                    // Créer un mouvement d'ajustement
                    $mouvmentModel->create([
                        'product_id' => $detail['product_id'],
                        'type' => 'adjustment',
                        'quantity' => abs($detail['difference']),
                        'reference' => 'INV-' . $sessionId . '-ADJ',
                        'reason' => ($detail['notes'] ?? ' ') . 'Ajustement d\'inventaire',
                        'user_id' => $_SESSION['user_id'] ?? 0,
                        'supplier_id' => null,
                        'notes' => 'Théorique: ' . $detail['theoretical_quantity'] . ' | Réel: ' . $detail['actual_quantity']
                    ]);
                    // ajuster le stock du produit
                    $stmt = $this->pdo->prepare("UPDATE products SET quantity_stock = quantity_stock + ? WHERE id = ?");
                    $stmt->execute([$detail['difference'], $detail['product_id']]);
                }
            }

            // Mettre à jour le statut
            $stmt = $this->pdo->prepare("
                UPDATE inventory_sessions 
                SET status = 'validated', end_date = NOW(), final_notes = ?
                WHERE id = ?
            ");
            $stmt->execute([$finalNotes, $sessionId]);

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

    /**
     * Mettre à jour le statut d'une session
     */
    public function updateStatus($sessionId, $status)
    {
        $stmt = $this->pdo->prepare("UPDATE inventory_sessions SET status = ? WHERE id = ?");
        return $stmt->execute([$status, $sessionId]);
    }

    /**
     * Supprimer une session d'inventaire (seulement si brouillon)
     */
    public function deleteSession($sessionId)
    {
        // Vérifier que la session est en brouillon
        $stmt = $this->pdo->prepare("SELECT status FROM inventory_sessions WHERE id = ?");
        $stmt->execute([$sessionId]);
        $session = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$session || $session['status'] == 'validated' || $session['status'] == 'completed') {
            return false;
        }

        try {
            $this->pdo->beginTransaction();

            // Supprimer les détails d'inventaire
            $stmt = $this->pdo->prepare("DELETE FROM inventory_details WHERE session_id = ?");
            $stmt->execute([$sessionId]);

            // Supprimer la session
            $stmt = $this->pdo->prepare("DELETE FROM inventory_sessions WHERE id = ?");
            $result = $stmt->execute([$sessionId]);

            $this->pdo->commit();
            return $result;
        } catch (Exception $e) {
            $this->pdo->rollBack();
            return false;
        }
    }
}
