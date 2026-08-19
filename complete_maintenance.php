<?php
require_once "auth.php";
require_once "config.php";
require_once "status_helper.php";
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

function find_table($pdo, $tables)
{
    foreach ($tables as $table) {
        if (table_exists($pdo, $table)) {
            return $table;
        }
    }

    return null;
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

$maintenanceTable = find_table($pdo, [
    "maintenance",
    "maintenances",
    "device_maintenance",
    "bakim",
    "bakimlar"
]);

if (!$maintenanceTable) {
    die("Bakım tablosu bulunamadı.");
}

$columns = get_columns($pdo, $maintenanceTable);

$idColumn = find_column($columns, ["id", "maintenance_id", "bakim_id"]);
$statusColumn = find_column($columns, ["status", "durum"]);
$completedDateColumn = find_column($columns, ["completed_date", "complete_date", "return_date", "tamamlanma_tarihi"]);
$notesColumn = find_column($columns, ["notes", "notlar"]);

if (!$idColumn) {
    die("Bakım tablosunda ID kolonu bulunamadı.");
}

$id = $_GET["id"] ?? $_POST["id"] ?? "";

if ($id === "" || !is_numeric($id)) {
    header("Location: maintenance.php?error=invalid_id");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM `$maintenanceTable` WHERE `$idColumn` = ? LIMIT 1");
$stmt->execute([$id]);
$maintenance = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$maintenance) {
    header("Location: maintenance.php?error=maintenance_not_found");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        $completed_date = $_POST["completed_date"] ?? date("Y-m-d");
        $notes = trim($_POST["notes"] ?? "");

        $updateData = [];

        if ($statusColumn) {
            $updateData[$statusColumn] = "Tamamlandı";
        }

        if ($completedDateColumn) {
            $updateData[$completedDateColumn] = $completed_date;
        }

        if ($notesColumn) {
            $oldNotes = $maintenance[$notesColumn] ?? "";
            $newNotes = $oldNotes;

            if ($notes !== "") {
                $newNotes = trim($oldNotes . "\nTamamlama notu: " . $notes);
            }

            $updateData[$notesColumn] = $newNotes;
        }

        $updatedAtColumn = find_column($columns, ["updated_at", "updated_date"]);
        if ($updatedAtColumn) {
            $updateData[$updatedAtColumn] = date("Y-m-d H:i:s");
        }

        if (empty($updateData)) {
            throw new Exception("Güncellenecek bakım alanı bulunamadı.");
        }

        $setParts = [];
        $params = [];

        foreach ($updateData as $column => $value) {
            $setParts[] = "`$column` = ?";
            $params[] = $value;
        }

        $params[] = $id;

        $sql = "UPDATE `$maintenanceTable` SET " . implode(", ", $setParts) . " WHERE `$idColumn` = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $deviceColInMaintenance = find_column($columns, ["device_id", "cihaz_id"]);
        $deviceIdForLog = ($deviceColInMaintenance && isset($maintenance[$deviceColInMaintenance])) ? (int)$maintenance[$deviceColInMaintenance] : null;
        if ($deviceIdForLog) {
            $label = get_device_label($pdo, $deviceIdForLog);
            logActivity($pdo, "BAKIM_TAMAMLA", "Bakım tamamlandı: $label", $deviceIdForLog);
        }

        // Cihazı eski durumuna döndür
        $previousStatus = $maintenance["previous_device_status"] ?? "Aktif";
        if ($previousStatus === "" || $previousStatus === null || $previousStatus === "Bakımda") {
            $previousStatus = "Aktif";
        }

        if ($deviceColInMaintenance && isset($maintenance[$deviceColInMaintenance])) {
            update_device_status($pdo, $maintenance[$deviceColInMaintenance], $previousStatus);
        }

        header("Location: maintenance.php?tab=gecmis");
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$today = date("Y-m-d");
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Bakımı Tamamla</title>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">Bakımı Tamamla</h1>

        <?php if ($error !== ""): ?>
            <div class="alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="card">
            <form method="post" action="complete_maintenance.php">
                <input type="hidden" name="id" value="<?= htmlspecialchars($id) ?>">

                <label>Tamamlanma Tarihi</label>
                <input type="date" name="completed_date" value="<?= htmlspecialchars($today) ?>">

                <label>Tamamlama Notu</label>
                <textarea name="notes" rows="4" placeholder="Örn: Bakım tamamlandı, cihaz teslim alındı..."></textarea>

                <button type="submit" class="btn btn-success">Bakımı Tamamla</button>
                <a href="maintenance.php?tab=gecmis" class="btn btn-secondary">Geçmiş Bakımlara Dön</a>
            </form>
        </div>
    </div>
</div>

</body>
</html>