<?php
class AuditLogModel
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    public function list($limit = 200)
    {
        $stmt = $this->pdo->prepare("SELECT al.* , u.username as user_name FROM audit_logs al LEFT JOIN users u ON al.user_id = u.id ORDER BY al.created_at DESC LIMIT :lim");
        $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function get($id)
    {
        $stmt = $this->pdo->prepare("SELECT al.*, u.username as user_name FROM audit_logs al LEFT JOIN users u ON al.user_id = u.id WHERE al.id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function listFailed($limit = 200)
    {
        $stmt = $this->pdo->prepare("SELECT al.* , u.username as user_name FROM failed_audit_logs al LEFT JOIN users u ON al.user_id = u.id ORDER BY al.created_at DESC LIMIT :lim");
        $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getFailed($id)
    {
        $stmt = $this->pdo->prepare("SELECT al.*, u.username as user_name FROM failed_audit_logs al LEFT JOIN users u ON al.user_id = u.id WHERE al.id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
