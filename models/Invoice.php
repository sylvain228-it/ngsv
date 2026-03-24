<?php
// Classe pour gérer les factures

class Invoice
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Créer une facture
     */
    public function create($data)
    {
        try {
            $this->pdo->beginTransaction();

            // Auto-générer le numéro de facture si vide
            $invoiceNumber = $data['invoice_number'] ?? '';
            if (empty($invoiceNumber)) {
                $invoiceNumber = $this->generateUniqueInvoiceNumber();
            }

            $stmt = $this->pdo->prepare("
                INSERT INTO invoices (
                    invoice_number, `order`, user_id, client_id, type, paid_type, subtotal, total_amount, discount, other_fees, other_fees_description, paid, total_paid, balance, parent_invoice_number, parent_invoice_id, notes, status, 
                    invoice_date, due_date, paid_date, delivery_date, delivery_address, payment_mode, requirements
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $result = $stmt->execute([
                $invoiceNumber,
                $data['order'] ?? 1,
                $data['user_id'],
                ($data['client_id'] && !empty($data['client_id'])) ? $data['client_id'] : null,
                $data['type'] ?? 'direct_sale',
                $data['paid_type'] ?? 'credit',
                $data['subtotal'] ?? 0,
                $data['total_amount'] ?? 0,
                $data['discount'] ?? 0,
                $data['other_fees'] ?? 0,
                $data['other_fees_description'] ?? null,
                $data['paid'] ?? 0,
                $data['total_paid'] ?? 0,
                $data['balance'] ?? 0,
                $data['parent_invoice_number'] ?? null,
                $data['parent_invoice_id'] ?? null,
                $data['notes'] ?? null,
                $data['status'] ?? 'draft',
                $data['invoice_date'] ?? date('Y-m-d'),
                ($data['due_date'] && !empty($data['due_date'])) ? $data['due_date'] : null,
                ($data['paid_date'] && !empty($data['paid_date'])) ? $data['paid_date'] : null,
                $data['delivery_date'] ?? null,
                ($data['delivery_address'] && !empty($data['delivery_address'])) ? $data['delivery_address'] : null,
                $data['payment_mode'] ?? null,
                $data['requirements'] ?? null
            ]);

            if (!$result) {
                throw new Exception("Erreur lors de la création de la facture");
            }

            $invoiceId = $this->pdo->lastInsertId();
            $this->pdo->commit();

            return $invoiceId;
        } catch (Exception $e) {
            $this->pdo->rollBack();
            return false;
        }
    }

    /**
     * Ajouter une ligne à une facture (ou mettre à jour si produit existe déjà)
     */
    public function addOrUpdateItem($invoiceId, $productId, $quantity, $unitPrice, $discount = 0)
    {
        // Vérifier si le produit existe déjà dans cette facture
        $stmt = $this->pdo->prepare("
            SELECT id, quantity FROM invoice_items 
            WHERE invoice_id = ? AND product_id = ?
        ");
        $stmt->execute([$invoiceId, $productId]);
        $existingItem = $stmt->fetch();

        if ($existingItem) {
            // Produit existe: augmenter la quantité
            $newQuantity = $existingItem['quantity'] + $quantity;
            $newSubtotal = $newQuantity * $unitPrice;
            if ($discount > 0) {
                $newSubtotal -= $discount;
            }

            $stmt = $this->pdo->prepare("
                UPDATE invoice_items 
                SET quantity = ?, unit_price = ?, subtotal = ?, discount = ?
                WHERE id = ?
            ");
            $result = $stmt->execute([$newQuantity, $unitPrice, $newSubtotal, $discount, $existingItem['id']]);
        } else {
            // Produit n'existe pas: créer une nouvelle ligne
            $subtotal = $quantity * $unitPrice;
            if ($discount > 0) {
                $subtotal -= $discount;
            }
            $stmt = $this->pdo->prepare("
                INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_price, subtotal, discount)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $result = $stmt->execute([$invoiceId, $productId, $quantity, $unitPrice, $subtotal, $discount]);
        }

        if ($result) {
            // Mettre à jour le total
            $this->updateTotal($invoiceId);
        }

        return $result;
    }

    /**
     * Ajouter une ligne à une facture
     */
    public function addItem($invoiceId, $productId, $quantity, $unitPrice)
    {
        $subtotal = $quantity * $unitPrice;

        $stmt = $this->pdo->prepare("
            INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_price, subtotal)
            VALUES (?, ?, ?, ?, ?)
        ");

        $result = $stmt->execute([$invoiceId, $productId, $quantity, $unitPrice, $subtotal]);

        if ($result) {
            // Mettre à jour le total
            $this->updateTotal($invoiceId);
        }

        return $result;
    }

    /**
     * Mettre à jour le total d'une facture
     */
    public function updateTotal($invoiceId)
    {
        $invoice = $this->getById($invoiceId);
        if (!$invoice) {
            return false;
        }
        $stmt = $this->pdo->prepare("
            SELECT SUM(subtotal) as total FROM invoice_items WHERE invoice_id = ?
        ");
        $stmt->execute([$invoiceId]);
        $result = $stmt->fetch();
        $subtotal = $result['total'] ?? 0;

        $totalAmount = $subtotal;
        if ($invoice['discount'] > 0) {
            $totalAmount -= $invoice['discount'];
        }
        if ($invoice['other_fees'] > 0) {
            $totalAmount += $invoice['other_fees'];
        }

        $stmt = $this->pdo->prepare("UPDATE invoices SET subtotal = ?, total_amount = ? WHERE id = ?");
        return $stmt->execute([$subtotal, $totalAmount, $invoiceId]);

        // 
    }

    /**
     * Obtenir une facture par ID
     */
    public function getById($id)
    {
        $stmt = $this->pdo->prepare("
            SELECT i.*, 
                   CONCAT(u.firstname, ' ', u.lastname) as user_name,
                   c.name as client_name,
                   c.email as client_email,
                   c.phone as client_phone,
                   c.address as client_address,
                   c.city as client_city,
                   c.postal_code as client_postal_code,
                   c.tax_id as client_tax_id
            FROM invoices i
            LEFT JOIN users u ON i.user_id = u.id
            LEFT JOIN clients c ON i.client_id = c.id
            WHERE i.id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function getByParentInvoiceNumber($parentInvoiceNumber)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM invoices WHERE invoice_number = ? OR parent_invoice_number = ? AND status != 'draft' ORDER BY `order` DESC");
        $stmt->execute([$parentInvoiceNumber, $parentInvoiceNumber]);
        return $stmt->fetchAll();
    }

    /**
     * Obtenir les articles d'une facture
     */
    public function getItems($invoiceId)
    {
        $stmt = $this->pdo->prepare("
            SELECT ii.*, p.name, p.sku
            FROM invoice_items ii
            LEFT JOIN products p ON ii.product_id = p.id
            WHERE ii.invoice_id = ?
        ");
        $stmt->execute([$invoiceId]);
        return $stmt->fetchAll();
    }

    /**
     * Lister les factures
     */
    public function getAll($limit = null, $offset = 0)
    {
        $query = "
            SELECT i.*, 
                   CONCAT(u.firstname, ' ', u.lastname) as user_name,
                   c.name as client_name
            FROM invoices i
            LEFT JOIN users u ON i.user_id = u.id
            LEFT JOIN clients c ON i.client_id = c.id
            ORDER BY i.invoice_date DESC, i.id DESC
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
     * Générer un numéro de facture
     */
    public function generateInvoiceNumber()
    {
        $date = date('Ymd');
        $stmt = $this->pdo->prepare("SELECT COUNT(*) as count FROM invoices WHERE DATE(invoice_date) = CURDATE()");
        $stmt->execute();
        $count = ($stmt->fetch()['count'] + 1);
        return 'FAC-' . $date . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Générer un numéro de facture unique avec garantie
     */
    public function generateUniqueInvoiceNumber()
    {
        $maxAttempts = 100;

        for ($i = 0; $i < $maxAttempts; $i++) {
            $invoiceNumber = $this->generateInvoiceNumber();

            // Vérifier l'unicité
            if (!$this->invoiceNumberExists($invoiceNumber)) {
                return $invoiceNumber;
            }

            // Wait a bit to ensure different timestamp
            usleep(10000);
        }

        // Fallback: numéro fortement aléatoire
        return 'FAC-' . time() . '-' . rand(1000, 9999);
    }

    /**
     * Vérifier si un numéro de facture existe
     */
    public function invoiceNumberExists($invoiceNumber)
    {
        $stmt = $this->pdo->prepare("SELECT id FROM invoices WHERE invoice_number = ?");
        $stmt->execute([$invoiceNumber]);
        return $stmt->fetch() !== false;
    }

    /**
     * Compter les factures
     */
    public function count()
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) as count FROM invoices");
        $stmt->execute();
        return $stmt->fetch()['count'];
    }

    /**
     * Search and filter invoices
     * @param string $search Search term for invoice number or client
     * @param string $typeFilter Filter by invoice type (direct_sale, proforma, or empty for all)
     * @param int $limit Row limit
     * @param int $offset Row offset
     * @return array Array of invoices matching criteria
     */
    public function searchAndFilter($filters = [], $limit = null, $offset = 0)
    {
        $query = "
            SELECT i.*, 
                   CONCAT(u.firstname, ' ', u.lastname) as user_name,
                   c.name as client_name,
                   c.phone as client_phone
            FROM invoices i
            LEFT JOIN users u ON i.user_id = u.id
            LEFT JOIN clients c ON i.client_id = c.id
            WHERE 1=1
        ";

        $params = [];

        // Apply search filter
        if (!empty($filters['search'] ?? '')) {
            $query .= " AND (
                i.invoice_number LIKE ?
                OR i.parent_invoice_number LIKE ?
                OR c.name LIKE ?
                OR c.phone LIKE ?
            )";
            $searchTerm = '%' . $filters['search'] . '%';
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
        }

        // Apply type filter
        if (!empty($filters['type'] ?? '')) {
            $query .= " AND i.type = ?";
            $params[] = $filters['type'];
        }
        if (!empty($filters['client_id'] ?? '')) {
            $query .= " AND i.client_id = ?";
            $params[] = $filters['client_id'];
        }

        // Filtre par date depuis
        if (!empty($filters['date_from'])) {
            $query .= " AND DATE(i.invoice_date) >= ?";
            $params[] = $filters['date_from'];
        }

        // Filtre par date jusqu'à
        if (!empty($filters['date_to'])) {
            $query .= " AND DATE(i.invoice_date) <= ?";
            $params[] = $filters['date_to'];
        }

        $query .= " ORDER BY i.invoice_date DESC, i.id DESC";

        if ($limit) {
            $query .= " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
        }

        $stmt = $this->pdo->prepare($query);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Count invoices with filters
     * @param string $search Search term for invoice number or client
     * @param string $typeFilter Filter by invoice type (direct_sale, proforma, or empty for all)
     * @return int Count of matching invoices
     */
    public function countWithFilter($filters = [])
    {
        $query = "SELECT COUNT(*) as count FROM invoices i
                  LEFT JOIN clients c ON i.client_id = c.id
                  WHERE 1=1";

        $params = [];

        // Apply search filter
        if (!empty($filters['search'] ?? '')) {
            $query .= " AND (
                i.invoice_number LIKE ?
                OR c.name LIKE ?
                OR c.phone LIKE ?
            )";
            $searchTerm = '%' . $filters['search'] . '%';
            $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
        }

        // Apply type filter
        if (!empty($filters['type'] ?? '')) {
            $query .= " AND i.type = ?";
            $params[] = $filters['type'];
        }
        if (!empty($filters['client_id'] ?? '')) {
            $query .= " AND i.client_id = ?";
            $params[] = $filters['client_id'];
        }

        // Filtre par date depuis
        if (!empty($filters['date_from'])) {
            $query .= " AND DATE(i.invoice_date) >= ?";
            $params[] = $filters['date_from'];
        }

        // Filtre par date jusqu'à
        if (!empty($filters['date_to'])) {
            $query .= " AND DATE(i.invoice_date) <= ?";
            $params[] = $filters['date_to'];
        }

        $stmt = $this->pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetch()['count'];
    }

    /**
     * Mettre à jour une facture
     */
    public function update($id, $data)
    {
        $fields = [];
        $values = [];

        $allowedFields = ['client_id', 'discount', 'invoice_date', 'type', 'notes', 'other_fees', 'other_fees_description', 'status', 'due_date', 'delivery_date', 'delivery_address', 'payment_mode', 'requirements'];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $fields[] = "$field = ?";
                $values[] = $data[$field];
            }
        }

        if (empty($fields)) {
            return false;
        }

        $values[] = $id;
        $query = "UPDATE invoices SET " . implode(', ', $fields) . " WHERE id = ?";

        $stmt = $this->pdo->prepare($query);
        $result = $stmt->execute($values);
        if ($result) {
            // Mettre à jour le total
            $this->updateTotal($id);
        }
        return $result;
    }

    /**
     * Supprimer une ligne de facture
     */
    public function deleteItem($itemId)
    {
        $stmt = $this->pdo->prepare("
            SELECT ii.invoice_id FROM invoice_items ii WHERE ii.id = ?
        ");
        $stmt->execute([$itemId]);
        $item = $stmt->fetch();

        if (!$item) {
            return false;
        }

        $invoiceId = $item['invoice_id'];

        // Supprimer l'item
        $stmt = $this->pdo->prepare("DELETE FROM invoice_items WHERE id = ?");
        if ($stmt->execute([$itemId])) {
            // Mettre à jour le total
            $this->updateTotal($invoiceId);
            return true;
        }

        return false;
    }

    /**
     * Dupliquer une facture (crée une nouvelle facture avec les mêmes articles)
     * Primarily for proforma invoices
     */
    public function duplicate($invoiceId, $userId)
    {
        try {
            $original = $this->getById($invoiceId);
            if (!$original) {
                return false;
            }

            $this->pdo->beginTransaction();

            // Générer un nouveau numéro
            $newInvoiceNumber = $this->generateUniqueInvoiceNumber();

            // Créer la nouvelle facture avec les mêmes données
            $newInvoiceData = [
                'invoice_number' => $newInvoiceNumber,
                'user_id' => $userId,
                'client_id' => $original['client_id'],
                'type' => $original['type'],
                'total_amount' => 0, // Will be calculated when items are added
                'notes' => $original['notes'],
                'status' => 'draft',
                'invoice_date' => date('Y-m-d'),
                'due_date' => $original['due_date'],
                'delivery_date' => $original['delivery_date'],
                'delivery_address' => $original['delivery_address'],
                'payment_mode' => $original['payment_mode'],
                'requirements' => $original['requirements']
            ];

            $stmt = $this->pdo->prepare("
                INSERT INTO invoices (
                    invoice_number, user_id, client_id, type, total_amount, notes, status, 
                    invoice_date, due_date, delivery_date, delivery_address, payment_mode, requirements
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $result = $stmt->execute([
                $newInvoiceData['invoice_number'],
                $newInvoiceData['user_id'],
                $newInvoiceData['client_id'],
                $newInvoiceData['type'],
                $newInvoiceData['total_amount'],
                $newInvoiceData['notes'],
                $newInvoiceData['status'],
                $newInvoiceData['invoice_date'],
                $newInvoiceData['due_date'],
                $newInvoiceData['delivery_date'],
                $newInvoiceData['delivery_address'],
                $newInvoiceData['payment_mode'],
                $newInvoiceData['requirements']
            ]);

            if (!$result) {
                throw new Exception("Erreur lors de la création de la nouvelle facture");
            }

            $newInvoiceId = $this->pdo->lastInsertId();

            // Copier tous les articles
            $originalItems = $this->getItems($invoiceId);
            foreach ($originalItems as $item) {
                $this->addOrUpdateItem(
                    $newInvoiceId,
                    $item['product_id'],
                    $item['quantity'],
                    $item['unit_price']
                );
            }

            $this->pdo->commit();
            return $newInvoiceId;
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return false;
        }
    }

    /**
     * Dupliquer une facture avec possibilité de changer le client
     */
    public function duplicateWithClient($invoiceId, $userId, $newClientId = null)
    {
        try {
            $original = $this->getById($invoiceId);
            if (!$original) {
                return false;
            }

            $this->pdo->beginTransaction();

            // Générer un nouveau numéro
            $newInvoiceNumber = $this->generateUniqueInvoiceNumber();

            // Utiliser le client spécifié ou garder l'original
            $clientIdToUse = $newClientId !== null ? $newClientId : $original['client_id'];

            // Créer la nouvelle facture avec les mêmes données
            $newInvoiceData = [
                'invoice_number' => $newInvoiceNumber,
                'user_id' => $userId,
                'client_id' => $clientIdToUse,
                'type' => $original['type'],
                'total_amount' => 0, // Will be calculated when items are added
                'notes' => $original['notes'],
                'status' => 'draft',
                'invoice_date' => date('Y-m-d'),
                'due_date' => $original['due_date'],
                'delivery_date' => $original['delivery_date'],
                'delivery_address' => $original['delivery_address'],
                'payment_mode' => $original['payment_mode'],
                'requirements' => $original['requirements']
            ];

            $stmt = $this->pdo->prepare("
                INSERT INTO invoices (
                    invoice_number, user_id, client_id, type, total_amount, notes, status, 
                    invoice_date, due_date, delivery_date, delivery_address, payment_mode, requirements
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $result = $stmt->execute([
                $newInvoiceData['invoice_number'],
                $newInvoiceData['user_id'],
                $newInvoiceData['client_id'],
                $newInvoiceData['type'],
                $newInvoiceData['total_amount'],
                $newInvoiceData['notes'],
                $newInvoiceData['status'],
                $newInvoiceData['invoice_date'],
                $newInvoiceData['due_date'],
                $newInvoiceData['delivery_date'],
                $newInvoiceData['delivery_address'],
                $newInvoiceData['payment_mode'],
                $newInvoiceData['requirements']
            ]);

            if (!$result) {
                throw new Exception("Erreur lors de la création de la nouvelle facture");
            }

            $newInvoiceId = $this->pdo->lastInsertId();

            // Copier tous les articles
            $originalItems = $this->getItems($invoiceId);
            foreach ($originalItems as $item) {
                $this->addOrUpdateItem(
                    $newInvoiceId,
                    $item['product_id'],
                    $item['quantity'],
                    $item['unit_price']
                );
            }

            $this->pdo->commit();
            return $newInvoiceId;
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return false;
        }
    }

    /**
     * Supprimer une facture et tous ses éléments
     * Allowed only if status is 'draft'
     */
    public function delete($invoiceId)
    {
        try {
            $invoice = $this->getById($invoiceId);
            if (!$invoice) {
                return false;
            }

            $this->pdo->beginTransaction();

            // return stock mouvments if direct_sale
            if ($invoice['type'] === 'direct_sale') {
                require_once __DIR__ . '/StockMouvment.php';
                $mouvmentModel = new StockMouvment($this->pdo);

                $items = $this->getItems($invoiceId);

                foreach ($items as $item) {
                    // Créer un mouvement de retour pour chaque produit
                    $result = $mouvmentModel->create([
                        'product_id' => $item['product_id'],
                        'type' => 'in',
                        'quantity' => $item['quantity'],
                        'reference' => 'ANNULATION-FACTURE-' . $invoice['invoice_number'],
                        'reason' => 'Annulation facture ' . $invoice['invoice_number'],
                        'user_id' => $invoice['user_id'],
                        'supplier_id' => null,
                        'notes' => 'Retour stock suite à l\'annulation de la facture. Client: ' . ($invoice['client_name'] ?? 'N/A')
                    ]);

                    if (!$result) {
                        throw new Exception("Erreur lors de la création du mouvement de stock de retour");
                    }
                }
            }

            // Delete invoice items
            $stmt = $this->pdo->prepare("DELETE FROM invoice_items WHERE invoice_id = ?");
            $stmt->execute([$invoiceId]);

            // Delete invoice
            $stmt = $this->pdo->prepare("DELETE FROM invoices WHERE id = ?");
            if ($stmt->execute([$invoiceId])) {
                $this->pdo->commit();
                return true;
            } else {
                throw new Exception("Erreur lors de la suppression de la facture");
            }
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return false;
        }
    }

    /**
     * Valider une facture (créer les mouvements si direct_sale)
     */
    public function validateInvoice($invoiceId)
    {
        try {
            $invoice = $this->getById($invoiceId);
            if (!$invoice) {
                return false;
            }

            // Si c'est une proforma, pas d'impact sur le stock
            if ($invoice['type'] === 'proforma') {
                $stmt = $this->pdo->prepare("UPDATE invoices SET status = 'completed' WHERE id = ?");
                return $stmt->execute([$invoiceId]);
            }

            // Pour direct_sale: créer les mouvements de sortie
            $this->pdo->beginTransaction();

            require_once __DIR__ . '/StockMouvment.php';
            $mouvmentModel = new StockMouvment($this->pdo);

            $items = $this->getItems($invoiceId);

            foreach ($items as $item) {
                // Créer un mouvement de sortie pour chaque produit
                $result = $mouvmentModel->create([
                    'product_id' => $item['product_id'],
                    'type' => 'out',
                    'quantity' => $item['quantity'],
                    'reference' => 'FACTURE-' . $invoice['invoice_number'],
                    'reason' => 'Vente facture ' . $invoice['invoice_number'],
                    'user_id' => $invoice['user_id'],
                    'supplier_id' => null,
                    'notes' => 'Client: ' . ($invoice['client_name'] ?? 'N/A')
                ]);

                if (!$result) {
                    throw new Exception("Erreur lors de la création du mouvement de stock");
                }
            }

            // Mettre à jour le statut
            $status = $invoice['balance'] <= 0 ? 'completed' : 'pending';
            $stmt = $this->pdo->prepare("UPDATE invoices SET status = ? WHERE id = ?");
            if ($stmt->execute([$status, $invoiceId])) {
                $this->pdo->commit();
                return true;
            } else {
                throw new Exception("Erreur lors de la mise à jour du statut");
            }
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return false;
        }
    }
}
