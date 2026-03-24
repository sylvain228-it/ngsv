<?php
// Classe pour gérer les fournisseurs

class Supplier
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Obtenir tous les fournisseurs
     */
    public function getAll($active = true)
    {
        $query = "SELECT * FROM suppliers";
        if ($active) {
            $query .= " WHERE active = TRUE";
        }
        $query .= " ORDER BY name";

        $stmt = $this->pdo->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Obtenir un fournisseur par ID
     */
    public function getById($id)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    /**
     * Créer un fournisseur
     */
    public function create($data)
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO suppliers (name, contact_person, address, city, postal_code, phone, email, website, notes, active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        return $stmt->execute([
            $data['name'],
            $data['contact_person'] ?? null,
            $data['address'] ?? null,
            $data['city'] ?? null,
            $data['postal_code'] ?? null,
            ($data['phone'] && !empty($data['phone'])) ? $data['phone'] : null,
            ($data['email'] && !empty($data['email'])) ? $data['email'] : null,
            $data['website'] ?? null,
            $data['notes'] ?? null,
            $data['active'] ?? true
        ]);
    }

    /**
     * Mettre à jour un fournisseur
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

        $stmt = $this->pdo->prepare("UPDATE suppliers SET " . implode(", ", $fields) . " WHERE id = ?");
        return $stmt->execute($values);
    }

    /**
     * Supprimer un fournisseur
     */
    public function delete($id)
    {
        $stmt = $this->pdo->prepare("UPDATE suppliers SET active = FALSE WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
