<?php
require_once "auth.php";
require_once "config.php";
require_once "status_helper.php";
require_once "activity_log.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$id = intval($_GET["id"] ?? 0);

if ($id <= 0) {
    $_SESSION["error"] = "Geçersiz zimmet ID.";
    header("Location: assignments.php");
    exit;
}

try {
    function ra_get_columns($pdo, $table)
    {
        $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
        $columns = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $columns[$row["Field"]] = $row["Type"];
        }
        return $columns;
    }

    function ra_find_column($columns, $names)
    {
        foreach ($names as $name) {
            if (array_key_exists($name, $columns)) {
                return $name;
            }
        }
        return null;
    }

    $assignmentColumns = ra_get_columns($pdo, "assignments");

    $idColumn = ra_find_column($assignmentColumns, ["id", "assignment_id", "zimmet_id"]);
    $deviceColumn = ra_find_column($assignmentColumns, ["device_id", "cihaz_id"]);
    $statusColumn = ra_find_column($assignmentColumns, ["status", "durum"]);
    $returnDateColumn = ra_find_column($assignmentColumns, ["return_date", "teslim_tarihi"]);

    if (!$idColumn) {
        throw new Exception("ID kolonu bulunamadı.");
    }

    // Zimmet kaydını bul
    $stmt = $pdo->prepare("SELECT * FROM assignments WHERE `$idColumn` = ? LIMIT 1");
    $stmt->execute([$id]);
    $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$assignment) {
        $_SESSION["error"] = "Zimmet kaydı bulunamadı.";
        header("Location: assignments.php");
        exit;
    }

    // Zimmet durumunu güncelle
    $updateData = [];

    if ($statusColumn) {
        $updateData[$statusColumn] = "İade Edildi";
    }

    if ($returnDateColumn) {
        $updateData[$returnDateColumn] = date("Y-m-d");
    }

    if (!empty($updateData)) {
        $setParts = [];
        $params = [];

        foreach ($updateData as $col => $val) {
            $setParts[] = "`$col` = ?";
            $params[] = $val;
        }

        $params[] = $id;

        $sql = "UPDATE assignments SET " . implode(", ", $setParts) . " WHERE `$idColumn` = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    }

    // Cihaz durumunu sıfırla
    if ($deviceColumn && isset($assignment[$deviceColumn])) {
        update_device_status($pdo, $assignment[$deviceColumn], "Boşta");
    }

    $deviceId = $assignment[$deviceColumn] ?? null;
    $label = $deviceId ? get_device_label($pdo, $deviceId) : "#$id";
    logActivity($pdo, "ZİMMET_KALDIR", "Zimmet kaldırıldı: $label", $deviceId ? (int)$deviceId : null);

    $_SESSION["success"] = "Zimmet başarıyla kaldırıldı.";
    header("Location: assignments.php");
    exit;

} catch (Exception $e) {
    $_SESSION["error"] = "Zimmet kaldırılırken hata oluştu: " . $e->getMessage();
    header("Location: assignments.php");
    exit;
}