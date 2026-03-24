<?php
// Classe pour gérer les catégories

class Category
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Obtenir toutes les catégories
     */
    public function getAll($active = true)
    {
        $query = "SELECT c.*, pf.name as family_name FROM categories c LEFT JOIN product_families pf ON c.family_id = pf.id";
        if ($active) {
            $query .= " WHERE c.active = TRUE";
        }
        $query .= " ORDER BY pf.name, c.name";

        $stmt = $this->pdo->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Obtenir les catégories par famille
     */
    public function getByFamily($familyId)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM categories WHERE family_id = ? AND active = TRUE ORDER BY name");
        $stmt->execute([$familyId]);
        return $stmt->fetchAll();
    }

    /**
     * Créer une catégorie
     */
    public function create($data)
    {
        $stmt = $this->pdo->prepare("INSERT INTO categories (family_id, name, description, active) VALUES (?, ?, ?, ?)");
        return $stmt->execute([
            $data['family_id'],
            $data['name'],
            empty($data['description']) ? null : $data['description'],
            $data['active'] ?? true
        ]);
    }

    /**
     * Obtenir une catégorie par ID
     */
    public function getById($id)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM categories WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    /**
     * Mettre à jour une catégorie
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

        $stmt = $this->pdo->prepare("UPDATE categories SET " . implode(", ", $fields) . " WHERE id = ?");
        return $stmt->execute($values);
    }

    /**
     * Supprimer une catégorie
     */
    public function delete($id)
    {
        $stmt = $this->pdo->prepare("UPDATE categories SET active = FALSE WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
