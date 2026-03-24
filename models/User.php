<?php
// Classe pour gérer les utilisateurs

class User
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Authentifier un utilisateur
     */
    public function authenticate($username, $password)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE username = ? AND active = TRUE");
        $stmt->bindParam(1, $username);
        $stmt->execute();
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password'])) {
            return $user;
        }
        return false;
    }

    /**
     * Obtenir un utilisateur par ID
     */
    public function getById($id)
    {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    /**
     * Créer un utilisateur
     */
    public function create($data)
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO users (username, email, password, firstname, lastname, role, active)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        return $stmt->execute([
            $data['username'],
            $data['email'],
            password_hash($data['password'], PASSWORD_BCRYPT),
            $data['firstname'],
            $data['lastname'],
            $data['role'] ?? 'user',
            $data['active'] ?? true
        ]);
    }

    /**
     * Mettre à jour un utilisateur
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

        $stmt = $this->pdo->prepare("UPDATE users SET " . implode(", ", $fields) . " WHERE id = ?");
        return $stmt->execute($values);
    }

    /**
     * Lister tous les utilisateurs
     */
    public function getAll($active = true)
    {
        $query = "SELECT * FROM users";
        if ($active) {
            $query .= " WHERE active = TRUE";
        }
        $query .= " ORDER BY firstname, lastname";

        $stmt = $this->pdo->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Supprimer un utilisateur
     */
    public function delete($id)
    {
        $stmt = $this->pdo->prepare("UPDATE users SET active = FALSE WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
