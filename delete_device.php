<?php
require_once "auth.php";
require_once "config.php";
require_once "activity_log.php";

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = new PDO(
        "mysql:host=localhost;port=3306;dbname=it_envanter;charset=utf8mb4",
        "root",
        ""
    );
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function table_exists($pdo, $table)
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM information_schema.TABLES 
        WHERE TABLE_SCHEMA = DATABASE() 
        AND TABLE_NAME = ?
    ");
    $stmt->execute([$table]);
    return $stmt->fetchColumn() > 0;
}

function get_columns($pdo, $table)
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
    $columns = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $columns[$row["Field"]] = $row["Type"];
    }

    return $columns;
}

function find_column($columns, $names)
{
    foreach ($names as $name) {
        if (array_key_exists($name, $columns)) {
            return $name;
        }
    }

    return null;
}

if (!table_exists($pdo, "devices")) {
    header("Location: devices.php?error=devices_table_not_found");
    exit;
}

$columns = get_columns($pdo, "devices");
$idColumn = find_column($columns, ["id", "device_id", "cihaz_id"]);

if (!$idColumn) {
    header("Location: devices.php?error=id_column_not_found");
    exit;
}

$id = $_GET["id"] ?? "";

if ($id === "" || !is_numeric($id)) {
    header("Location: devices.php?error=invalid_id");
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `devices` WHERE `$idColumn` = ?");
    $stmt->execute([$id]);

    if ((int)$stmt->fetchColumn() === 0) {
        header("Location: devices.php?error=device_not_found");
        exit;
    }

    $label = get_device_label($pdo, $id);

    $stmt = $pdo->prepare("DELETE FROM `devices` WHERE `$idColumn` = ?");
    $stmt->execute([$id]);

    logActivity($pdo, "SİL", "Cihaz silindi: $label", (int)$id);

    header("Location: devices.php?deleted=success");
    exit;
} catch (Exception $e) {
    header("Location: devices.php?error=delete_failed");
    exit;
}