<?php

function ensure_activity_logs_table($pdo)
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS activity_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            action_type VARCHAR(50) NOT NULL,
            device_id INT NULL,
            description TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function logActivity($pdo, $action_type, $description, $device_id = null)
{
    ensure_activity_logs_table($pdo);

    $user_id = null;
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (isset($_SESSION['user_id'])) {
        $user_id = $_SESSION['user_id'];
    }

    $stmt = $pdo->prepare("
        INSERT INTO activity_logs (user_id, action_type, device_id, description, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    $stmt->execute([$user_id, $action_type, $device_id, $description]);
}

function get_device_label($pdo, $device_id)
{
    $cols = $pdo->query("SHOW COLUMNS FROM devices")->fetchAll(PDO::FETCH_COLUMN);
    $firma = in_array("firma_no", $cols) ? "firma_no" : (in_array("firma", $cols) ? "firma" : null);
    $hostname = in_array("hostname", $cols) ? "hostname" : (in_array("host_name", $cols) ? "host_name" : null);

    $selects = [];
    if ($firma) $selects[] = "`$firma`";
    if ($hostname) $selects[] = "`$hostname`";
    if (empty($selects)) return "#$device_id";

    $sql = "SELECT " . implode(", ", $selects) . " FROM devices WHERE id = ? LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$device_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return "#$device_id";

    $parts = array_filter($row);
    return implode(" - ", $parts) ?: "#$device_id";
}
