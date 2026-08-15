<?php
function audit_log(PDO $pdo, string $action, array $meta = []): void
{
    static $tableReady = false;

    try {
        if (!$tableReady) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS activity_logs (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NULL,
                    action_name VARCHAR(120) NOT NULL,
                    meta_json TEXT NULL,
                    ip_address VARCHAR(45) NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_activity_logs_user_id (user_id),
                    INDEX idx_activity_logs_action_name (action_name),
                    INDEX idx_activity_logs_created_at (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $tableReady = true;
        }

        $userId = null;
        if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user_id'])) {
            $userId = (int)$_SESSION['user_id'];
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $metaJson = !empty($meta) ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null;

        $stmt = $pdo->prepare("
            INSERT INTO activity_logs (user_id, action_name, meta_json, ip_address)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $action, $metaJson, $ip]);
    } catch (Throwable $e) {
        // Logging failures should never break user flows.
    }
}
