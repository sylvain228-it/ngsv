<?php
// Classe pour gérer les familles de produits

class ProductFamily
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Obtenir toutes les familles
     */
    public function getAll($active = true)
    {
        $query = "SELECT * FROM product_families";
        if ($active) {
            $query .= " WHERE active = TRUE";
        }
        $query .= " ORDER BY name";

        $stmt = $this->pdo->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Obtenir une famille par ID
     */
    public function getById($id)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM product_families WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    /**
     * Créer une famille
     */
    public function create($data)
    {
        $stmt = $this->pdo->prepare("INSERT INTO product_families (name, description, color, active) VALUES (?, ?, ?, ?)");
        return $stmt->execute([
            $data['name'],
            $data['description'] ?? null,
            $data['color'] ?? null,
            $data['active'] ?? true
        ]);
    }

    /**
     * Mettre à jour une famille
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

        $stmt = $this->pdo->prepare("UPDATE product_families SET " . implode(", ", $fields) . " WHERE id = ?");
        return $stmt->execute($values);
    }

    /**
     * Supprimer une famille
     */
    public function delete($id)
    {
        $stmt = $this->pdo->prepare("UPDATE product_families SET active = FALSE WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
