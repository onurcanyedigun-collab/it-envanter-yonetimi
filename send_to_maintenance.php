<?php
require_once "auth.php";
require_once "config.php";
require_once "status_helper.php";
require_once "activity_log.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: devices.php");
    exit;
}

$deviceId = intval($_POST["device_id"] ?? 0);
$maintenanceNotes = trim($_POST["notes"] ?? "");

if ($deviceId <= 0) {
    $_SESSION["error"] = "Geçersiz cihaz seçimi.";
    header("Location: devices.php");
    exit;
}

try {
    function stm_table_exists($pdo, $table)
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

    function stm_get_columns($pdo, $table)
    {
        $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
        $columns = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $columns[$row["Field"]] = $row["Type"];
        }
        return $columns;
    }

    function stm_find_column($columns, $names)
    {
        foreach ($names as $name) {
            if (array_key_exists($name, $columns)) {
                return $name;
            }
        }
        return null;
    }

    function stm_find_table($pdo, $tables)
    {
        foreach ($tables as $table) {
            if (stm_table_exists($pdo, $table)) {
                return $table;
            }
        }
        return null;
    }

    function stm_add_value(&$insertData, $columns, $possibleNames, $value)
    {
        $column = stm_find_column($columns, $possibleNames);
        if ($column) {
            $insertData[$column] = $value;
        }
    }

    // Cihaz var mı kontrol et
    $check = $pdo->prepare("SELECT id FROM devices WHERE id = ? LIMIT 1");
    $check->execute([$deviceId]);

    if (!$check->fetch()) {
        $_SESSION["error"] = "Cihaz bulunamadı.";
        header("Location: devices.php");
        exit;
    }

    // Cihazın bakım öncesi durumunu kaydet
    $previousDeviceStatus = "Aktif";
    $statusStmt = $pdo->prepare("SELECT status FROM devices WHERE id = ? LIMIT 1");
    $statusStmt->execute([$deviceId]);
    $currentStatus = $statusStmt->fetchColumn();
    if ($currentStatus !== false && $currentStatus !== null && $currentStatus !== "" && $currentStatus !== "Bakımda") {
        $previousDeviceStatus = $currentStatus;
    }

    // Bakım tablosuna kayıt ekle
    $maintenanceTable = stm_find_table($pdo, [
        "maintenance",
        "maintenances",
        "device_maintenance",
        "bakim",
        "bakimlar"
    ]);

    if ($maintenanceTable) {
        $maintenanceColumns = stm_get_columns($pdo, $maintenanceTable);

        // previous_device_status kolonu yoksa ekle
        if (!array_key_exists("previous_device_status", $maintenanceColumns)) {
            $pdo->exec("ALTER TABLE `$maintenanceTable` ADD COLUMN `previous_device_status` VARCHAR(50) DEFAULT NULL");
            $maintenanceColumns = stm_get_columns($pdo, $maintenanceTable);
        }

        $insertData = [];

        stm_add_value($insertData, $maintenanceColumns, ["device_id", "cihaz_id"], $deviceId);
        stm_add_value($insertData, $maintenanceColumns, ["sent_date", "send_date", "maintenance_date", "bakim_tarihi"], date("Y-m-d"));
        stm_add_value($insertData, $maintenanceColumns, ["status", "durum"], "Gönderildi");
        stm_add_value($insertData, $maintenanceColumns, ["previous_device_status"], $previousDeviceStatus);

        if ($maintenanceNotes !== "") {
            stm_add_value($insertData, $maintenanceColumns, ["notes", "notlar", "aciklama", "description"], $maintenanceNotes);
        }

        if (!empty($insertData)) {
            $columns = array_keys($insertData);
            $placeholders = array_fill(0, count($columns), "?");
            $sql = "INSERT INTO `$maintenanceTable` (`" . implode("`, `", $columns) . "`) VALUES (" . implode(", ", $placeholders) . ")";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_values($insertData));
        }
    }

    // Cihaz durumunu güncelle
    $stmt = $pdo->prepare("UPDATE devices SET status = 'Bakımda' WHERE id = ?");
    $stmt->execute([$deviceId]);

    $label = get_device_label($pdo, $deviceId);
    logActivity($pdo, "BAKIM", "Cihaz bakıma gönderildi: $label", $deviceId);

    $_SESSION["success"] = "Cihaz bakıma gönderildi.";

    header("Location: maintenance.php?device_id=" . $deviceId);
    exit;

} catch (PDOException $e) {
    $_SESSION["error"] = "Cihaz bakıma gönderilirken hata oluştu: " . $e->getMessage();
    header("Location: devices.php");
    exit;
}