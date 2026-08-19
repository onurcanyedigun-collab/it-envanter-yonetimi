<?php

function status_table_exists($pdo, $table)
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

function status_get_columns($pdo, $table)
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
    $columns = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $columns[] = $row["Field"];
    }

    return $columns;
}

function status_find_column($columns, $names)
{
    foreach ($names as $name) {
        if (in_array($name, $columns)) {
            return $name;
        }
    }

    return null;
}

function update_device_status($pdo, $deviceId, $newStatus)
{
    if (!$deviceId) {
        return false;
    }

    if (!status_table_exists($pdo, "devices")) {
        return false;
    }

    $deviceColumns = status_get_columns($pdo, "devices");

    $deviceIdColumn = status_find_column($deviceColumns, [
        "id",
        "device_id",
        "cihaz_id"
    ]);

    $statusColumn = status_find_column($deviceColumns, [
        "status",
        "durum"
    ]);

    if (!$deviceIdColumn || !$statusColumn) {
        return false;
    }

    $stmt = $pdo->prepare("UPDATE `devices` SET `$statusColumn` = ? WHERE `$deviceIdColumn` = ?");
    $stmt->execute([$newStatus, $deviceId]);

    return true;
}

function update_device_status_from_maintenance($pdo, $maintenanceId, $newStatus)
{
    if (!$maintenanceId) {
        return false;
    }

    $possibleTables = [
        "maintenance",
        "maintenances",
        "device_maintenance",
        "bakim",
        "bakimlar"
    ];

    $maintenanceTable = null;

    foreach ($possibleTables as $table) {
        if (status_table_exists($pdo, $table)) {
            $maintenanceTable = $table;
            break;
        }
    }

    if (!$maintenanceTable) {
        return false;
    }

    $columns = status_get_columns($pdo, $maintenanceTable);

    $maintenanceIdColumn = status_find_column($columns, [
        "id",
        "maintenance_id",
        "bakim_id"
    ]);

    $deviceIdColumn = status_find_column($columns, [
        "device_id",
        "cihaz_id"
    ]);

    if (!$maintenanceIdColumn || !$deviceIdColumn) {
        return false;
    }

    $stmt = $pdo->prepare("SELECT `$deviceIdColumn` FROM `$maintenanceTable` WHERE `$maintenanceIdColumn` = ? LIMIT 1");
    $stmt->execute([$maintenanceId]);

    $deviceId = $stmt->fetchColumn();

    if (!$deviceId) {
        return false;
    }

    return update_device_status($pdo, $deviceId, $newStatus);
}