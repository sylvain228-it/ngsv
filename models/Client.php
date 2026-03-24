<?php
// Classe pour gérer les clients

class Client
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Obtenir tous les clients
     */
    public function getAll($limit = null, $offset = 0)
    {
        $query = "SELECT * FROM clients WHERE active = TRUE ORDER BY name";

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
     * Obtenir un client par ID
     */
    public function getById($id)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM clients WHERE id = ? AND active = TRUE");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
    public function checkUniqueData($colonne, $value, $id = 0)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM clients WHERE $colonne = ? AND id != ? AND active = TRUE");
        $stmt->execute([$value, $id]);
        return $stmt->fetch();
    }

    /**
     * Compter les clients
     */
    public function count()
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) as count FROM clients WHERE active = TRUE");
        $stmt->execute();
        return $stmt->fetch()['count'];
    }

    /**
     * Créer un client
     */
    public function create($data)
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO clients 
            (name, contact_person, email, phone, address, city, postal_code, tax_id, notes, active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        return $stmt->execute([
            $data['name'],
            $data['contact_person'] ?? null,
            empty($data['email']) ? null : $data['email'],
            empty($data['phone']) ? null : $data['phone'],
            $data['address'] ?? null,
            $data['city'] ?? null,
            $data['postal_code'] ?? null,
            empty($data['tax_id']) ? null : $data['tax_id'],
            $data['notes'] ?? null,
            $data['active'] ?? 1
        ]);
    }

    /**
     * Mettre à jour un client
     */
    public function update($id, $data)
    {
        $stmt = $this->pdo->prepare("
            UPDATE clients 
            SET name = ?, contact_person = ?, email = ?, phone = ?, 
                address = ?, city = ?, postal_code = ?, tax_id = ?, notes = ?, active = ?
            WHERE id = ?
        ");

        return $stmt->execute([
            $data['name'],
            $data['contact_person'] ?? null,
            $data['email'] ?? null,
            $data['phone'] ?? null,
            $data['address'] ?? null,
            $data['city'] ?? null,
            $data['postal_code'] ?? null,
            $data['tax_id'] ?? null,
            $data['notes'] ?? null,
            $data['active'] ?? 1,
            $id
        ]);
    }

    /**
     * Supprimer un client (soft delete)
     */
    public function delete($id)
    {
        $stmt = $this->pdo->prepare("UPDATE clients SET active = FALSE WHERE id = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Rechercher des clients
     */
    public function search($keyword)
    {
        $keyword = '%' . $keyword . '%';
        $stmt = $this->pdo->prepare("
            SELECT * FROM clients 
            WHERE active = TRUE AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)
            ORDER BY name
        ");
        $stmt->execute([$keyword, $keyword, $keyword]);
        return $stmt->fetchAll();
    }

    /**
     * Rechercher des clients avec pagination
     */
    public function searchPaginated($keyword, $limit = null, $offset = 0)
    {
        $keyword = '%' . $keyword . '%';
        $query = "
            SELECT * FROM clients 
            WHERE active = TRUE AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)
            ORDER BY name
        ";

        if ($limit) {
            $query .= " LIMIT ? OFFSET ?";
            $stmt = $this->pdo->prepare($query);
            $stmt->execute([$keyword, $keyword, $keyword, $limit, $offset]);
        } else {
            $stmt = $this->pdo->prepare($query);
            $stmt->execute([$keyword, $keyword, $keyword]);
        }

        return $stmt->fetchAll();
    }

    /**
     * Compter les résultats de recherche
     */
    public function countSearch($keyword)
    {
        $keyword = '%' . $keyword . '%';
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as count FROM clients 
            WHERE active = TRUE AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)
        ");
        $stmt->execute([$keyword, $keyword, $keyword]);
        return $stmt->fetch()['count'];
    }
}
