<?php
require_once __DIR__ . '/../config/config.php';

class FailedAuditLogService
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    public function logError($user_id = null, $action = null, $module = null, $error_message = null)
    {
        // Attempt to insert into failed_audit_logs if present, else fallback to audit_logs compatibility
        $target = 'failed_audit_logs';
        try {
            $cols = [];
            try {
                $stmt = $this->pdo->query("DESCRIBE `" . $target . "`");
                $cols = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
            } catch (Exception $e) {
                // table may not exist, fallback
                $cols = [];
            }

            if (!empty($cols)) {
                $available = [];
                if (in_array('user_id', $cols)) $available['user_id'] = $user_id;
                if (in_array('action', $cols)) $available['action'] = $action;
                if (in_array('module', $cols)) $available['module'] = $module;
                if (in_array('error_message', $cols)) $available['error_message'] = $error_message;
                if (in_array('url', $cols)) $available['url'] = $_SERVER['REQUEST_URI'] ?? null;
                if (in_array('request_method', $cols)) $available['request_method'] = $_SERVER['REQUEST_METHOD'] ?? null;
                if (in_array('user_agent', $cols)) $available['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? null;
                if (in_array('ip_address', $cols)) $available['ip_address'] = $_SERVER['REMOTE_ADDR'] ?? null;

                $fields = array_keys($available);
                $placeholders = array_map(function ($f) { return ':' . $f; }, $fields);
                $sql = 'INSERT INTO `' . $target . '` (' . implode(', ', $fields) . ') VALUES (' . implode(', ', $placeholders) . ')';
                $stmt = $this->pdo->prepare($sql);
                $ok = $stmt->execute(array_combine($placeholders, array_values($available)));
                return $ok;
            }
        } catch (Exception $e) {
            error_log('FailedAuditLogService::primary insert error: ' . $e->getMessage());
        }

        // Fallback: try inserting into audit_logs with compatible fields
        try {
            $stmt = $this->pdo->query("DESCRIBE `audit_logs`");
            $auditCols = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'Field');
        } catch (Exception $e) {
            $auditCols = [];
        }
        if (empty($auditCols)) {
            error_log('FailedAuditLogService::no audit_logs table to fallback');
            return false;
        }
        $available = [];
        if (in_array('user_id', $auditCols)) $available['user_id'] = $user_id;
        if (in_array('action', $auditCols)) $available['action'] = $action;
        if (in_array('module', $auditCols)) $available['module'] = $module;
        if (in_array('message', $auditCols)) $available['message'] = $error_message;
        if (in_array('error_code', $auditCols)) $available['error_code'] = null;
        if (in_array('request_method', $auditCols)) $available['request_method'] = $_SERVER['REQUEST_METHOD'] ?? null;
        if (in_array('request_uri', $auditCols) || in_array('url', $auditCols)) {
            $k = in_array('request_uri', $auditCols) ? 'request_uri' : 'url';
            $available[$k] = $_SERVER['REQUEST_URI'] ?? null;
        }
        if (in_array('user_agent', $auditCols)) $available['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? null;
        if (in_array('ip_address', $auditCols)) $available['ip_address'] = $_SERVER['REMOTE_ADDR'] ?? null;

        $fields = array_keys($available);
        $placeholders = array_map(function ($f) { return ':' . $f; }, $fields);
        $sql = 'INSERT INTO `audit_logs` (' . implode(', ', $fields) . ') VALUES (' . implode(', ', $placeholders) . ')';
        try {
            $stmt = $this->pdo->prepare($sql);
            $ok = $stmt->execute(array_combine($placeholders, array_values($available)));
            return $ok;
        } catch (Exception $e) {
            error_log('FailedAuditLogService::fallback error: ' . $e->getMessage());
            return false;
        }
    }
}
