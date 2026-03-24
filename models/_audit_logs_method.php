<?php
// class AuditLog
// {
//     private $pdo;

//     public function __construct($pdo)
//     {
//         $this->pdo = $pdo;
//     }
//     public function log($userId, $action, $tableName = null, $recordId = null, $oldValues = null, $newValues = null)
//     {
//         try {
//             $stmt = $this->pdo->prepare("INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address) VALUES (:user_id, :action, :table_name, :record_id, :old_values, :new_values, :ip_address)");
//             $result = $stmt->execute([
//                 ':user_id' => $userId,
//                 ':action' => $action,
//                 ':table_name' => $tableName,
//                 ':record_id' => $recordId,
//                 ':old_values' => json_encode($oldValues),
//                 ':new_values' => json_encode($newValues),
//                 ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
//             ]);
//             if (!$result) {
//                 throw new Exception("Erreur lors de l'insertion dans les logs d'audit");
//             }
//         } catch (Exception $e) {
//             // Log the error to a file or monitoring system
//             error_log("AuditLog Error: " . $e->getMessage());
//             // Optionally, you could also log the failed audit attempt to a separate table for later review
//         }
//     }
//     public function logFailed($userId = null, $action, $tableName = null, $recordId = null, $errorCode = null, $message = null, $requestPayload = null)
//     {
//         try {
//             $stmt = $this->pdo->prepare("INSERT INTO audit_logs (user_id, action, table_name, record_id, error_code, message, request_method, request_uri, request_payload, user_agent, ip_address) VALUES (:user_id, :action, :table_name, :record_id, :error_code, :message, :request_method, :request_uri, :request_payload, :user_agent, :ip_address)");
//             $stmt->execute([
//                 ':user_id' => $userId,
//                 ':action' => $action,
//                 ':table_name' => $tableName,
//                 ':record_id' => $recordId,
//                 ':error_code' => $errorCode,
//                 ':message' => $message,
//                 ':request_method' => $_SERVER['REQUEST_METHOD'] ?? null,
//                 ':request_uri' => $_SERVER['REQUEST_URI'] ?? null,
//                 ':request_payload' => json_encode($requestPayload),
//                 ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
//                 ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
//             ]);
//         } catch (Exception $e) {
//             error_log("AuditLog Error: " . $e->getMessage());
//         }
//     }
// }
