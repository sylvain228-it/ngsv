<?php
require_once __DIR__ . '/../config/config.php';

class AuditLogService
{
    private $pdo;

    private $columnsCache = [];

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    private function getTableColumns($table)
    {
        if (isset($this->columnsCache[$table])) return $this->columnsCache[$table];
        try {
            $stmt = $this->pdo->query("DESCRIBE `" . $table . "`");
            $cols = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
        } catch (Exception $e) {
            $cols = [];
        }
        $this->columnsCache[$table] = $cols;
        return $cols;
    }

    // Backwards-compatible signature: new optional params added at the end
    public function logAction($user_id, $action, $module, $description = null, $table_name = null, $record_id = null, $old_values = null, $new_values = null)
    {
        // Insert only into columns that exist to remain compatible with older schemas
        $table = 'audit_logs';
        $cols = $this->getTableColumns($table);
        if (empty($cols)) {
            error_log('AuditLogService::logAction no table ' . $table);
            return false;
        }

        $available = [];
        $available['user_id'] = $user_id;
        $available['action'] = $action;
        // older schema may have table_name instead of module
        if (in_array('module', $cols)) $available['module'] = $module;
        if (in_array('table_name', $cols)) $available['table_name'] = $table_name ?? $module;
        if (in_array('description', $cols)) $available['description'] = $description;
        if (in_array('url', $cols)) $available['url'] = $_SERVER['REQUEST_URI'] ?? null;
        if (in_array('request_method', $cols)) $available['request_method'] = $_SERVER['REQUEST_METHOD'] ?? null;
        if (in_array('user_agent', $cols)) $available['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? null;
        if (in_array('ip_address', $cols)) $available['ip_address'] = $_SERVER['REMOTE_ADDR'] ?? null;
        // support JSON fields for change tracking
        if (in_array('old_values', $cols)) $available['old_values'] = $old_values !== null ? json_encode($old_values) : null;
        if (in_array('new_values', $cols)) $available['new_values'] = $new_values !== null ? json_encode($new_values) : null;
        if (in_array('record_id', $cols)) $available['record_id'] = $record_id;

        $fields = array_keys($available);
        $placeholders = array_map(function ($f) {
            return ':' . $f;
        }, $fields);

        $sql = 'INSERT INTO `' . $table . '` (' . implode(', ', $fields) . ') VALUES (' . implode(', ', $placeholders) . ')';
        try {
            $stmt = $this->pdo->prepare($sql);
            $ok = $stmt->execute(array_combine($placeholders, array_values($available)));
            return $ok;
        } catch (Exception $e) {
            error_log('AuditLogService::logAction error: ' . $e->getMessage());
            return false;
        }
    }
}
