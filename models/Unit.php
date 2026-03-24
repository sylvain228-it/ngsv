<?php
// Classe pour gérer les unités

class Unit
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Obtenir toutes les unités
     */
    public function getAll($active = true)
    {
        $query = "SELECT * FROM units";
        if ($active) {
            $query .= " WHERE active = TRUE";
        }
        $query .= " ORDER BY name";

        $stmt = $this->pdo->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Obtenir une unité par ID
     */
    public function getById($id)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM units WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }
}
