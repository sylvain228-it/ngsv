<?php
// class Database
// {
//     private $pdo;
//     private $audit;

//     public function __construct()
//     {
//         // $this->pdo = new PDO(...);
//         $this->audit = new AuditLog($this->pdo);
//     }

//     public function query($sql, $params = [])
//     {
//         $stmt = $this->pdo->prepare($sql);
//         $stmt->execute($params);

//         $this->detectAndLog($sql, $params);

//         return $stmt;
//     }

//     private function detectAndLog($sql, $params)
//     {
//         $sqlUpper = strtoupper(trim($sql));

//         if (str_starts_with($sqlUpper, 'INSERT')) {
//             $this->audit->log('INSERT', $this->extractTable($sql));
//         }

//         if (str_starts_with($sqlUpper, 'UPDATE')) {
//             $this->audit->log('UPDATE', $this->extractTable($sql));
//         }

//         if (str_starts_with($sqlUpper, 'DELETE')) {
//             $this->audit->log('DELETE', $this->extractTable($sql));
//         }
//     }

//     private function extractTable($sql)
//     {
//         preg_match('/(INTO|UPDATE|FROM)\s+([a-zA-Z0-9_]+)/i', $sql, $matches);
//         return $matches[2] ?? null;
//     }
// }
