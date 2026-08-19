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

function add_insert_value(&$insertData, $columns, $possibleNames, $value, $allowEmpty = false)
{
    $column = find_column($columns, $possibleNames);

    if (!$column) {
        return null;
    }

    if ($value === "" && !$allowEmpty) {
        return $column;
    }

    $insertData[$column] = $value;
    return $column;
}

function get_device_options($pdo)
{
    if (!table_exists($pdo, "devices")) {
        return [];
    }

    $columns = get_columns($pdo, "devices");

    $idColumn = find_column($columns, ["id", "device_id", "cihaz_id"]);
    $firmaColumn = find_column($columns, ["firma_no", "firma", "firma_number"]);
    $hostnameColumn = find_column($columns, ["hostname", "host_name", "cihaz_adi"]);
    $serialColumn = find_column($columns, ["serial_no", "seri_no", "serial_number"]);
    $ipColumn = find_column($columns, ["ip_address", "ip", "ip_adresi"]);
    $macColumn = find_column($columns, ["mac_address", "mac", "mac_adresi"]);
    $statusColumn = find_column($columns, ["status", "durum"]);

    if (!$idColumn) {
        return [];
    }

    $stmt = $pdo->query("SELECT * FROM `devices` ORDER BY `$idColumn` DESC");
    $devices = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $parts = [];

        if ($firmaColumn && !empty($row[$firmaColumn])) {
            $parts[] = $row[$firmaColumn];
        }

        if ($hostnameColumn && !empty($row[$hostnameColumn])) {
            $parts[] = $row[$hostnameColumn];
        }

        if ($serialColumn && !empty($row[$serialColumn])) {
            $parts[] = "Seri: " . $row[$serialColumn];
        }

        if ($ipColumn && !empty($row[$ipColumn])) {
            $parts[] = "IP: " . $row[$ipColumn];
        }

        if ($macColumn && !empty($row[$macColumn])) {
            $parts[] = "MAC: " . $row[$macColumn];
        }

        if ($statusColumn && !empty($row[$statusColumn])) {
            $parts[] = "Durum: " . $row[$statusColumn];
        }

        $devices[] = [
            "id" => $row[$idColumn],
            "label" => !empty($parts) ? implode(" - ", $parts) : "Cihaz #" . $row[$idColumn]
        ];
    }

    return $devices;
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

$maintenanceColumns = get_columns($pdo, $maintenanceTable);
$devices = get_device_options($pdo);

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        $device_id = $_POST["device_id"] ?? "";
        $send_date = $_POST["send_date"] ?? date("Y-m-d");
        $company = trim($_POST["company"] ?? "");
        $problem = trim($_POST["problem"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $status = $_POST["status"] ?? "Gönderildi";
        $notes = trim($_POST["notes"] ?? "");

        if ($device_id === "") {
            throw new Exception("Lütfen cihaz seç.");
        }

        if ($problem === "") {
            throw new Exception("Lütfen arıza / problem bilgisini yaz.");
        }

        // Cihazın bakım öncesi durumunu kaydet
        $previousDeviceStatus = "Aktif";
        $statusStmt = $pdo->prepare("SELECT status FROM devices WHERE id = ? LIMIT 1");
        $statusStmt->execute([$device_id]);
        $currentStatus = $statusStmt->fetchColumn();
        if ($currentStatus !== false && $currentStatus !== null && $currentStatus !== "" && $currentStatus !== "Bakımda") {
            $previousDeviceStatus = $currentStatus;
        }

        // previous_device_status kolonu yoksa ekle
        $insColumns = get_columns($pdo, $maintenanceTable);
        if (!array_key_exists("previous_device_status", $insColumns)) {
            $pdo->exec("ALTER TABLE `$maintenanceTable` ADD COLUMN `previous_device_status` VARCHAR(50) DEFAULT NULL");
        }

        $insertData = [];

        add_insert_value($insertData, $maintenanceColumns, ["device_id", "cihaz_id"], $device_id);
        add_insert_value($insertData, $maintenanceColumns, ["sent_date", "send_date", "maintenance_date", "bakim_tarihi"], $send_date);
        add_insert_value($insertData, $maintenanceColumns, ["company", "firma"], $company, true);
        add_insert_value($insertData, $maintenanceColumns, ["problem", "fault", "ariza"], $problem);
        add_insert_value($insertData, $maintenanceColumns, ["description", "aciklama"], $description, true);
        add_insert_value($insertData, $maintenanceColumns, ["status", "durum"], $status);
        add_insert_value($insertData, $maintenanceColumns, ["previous_device_status"], $previousDeviceStatus, true);
        add_insert_value($insertData, $maintenanceColumns, ["notes", "notlar"], $notes, true);
        add_insert_value($insertData, $maintenanceColumns, ["created_at"], date("Y-m-d H:i:s"));
        add_insert_value($insertData, $maintenanceColumns, ["updated_at"], date("Y-m-d H:i:s"));

        if (empty($insertData)) {
            throw new Exception("Bakım kaydı için uygun kolon bulunamadı.");
        }

        $columns = array_keys($insertData);
        $placeholders = array_fill(0, count($columns), "?");

        $sql = "INSERT INTO `$maintenanceTable` (`" . implode("`, `", $columns) . "`) VALUES (" . implode(", ", $placeholders) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_values($insertData));

        update_device_status($pdo, $device_id, "Bakımda");

        $label = get_device_label($pdo, $device_id);
        logActivity($pdo, "BAKIM", "Cihaz bakıma gönderildi: $label", (int)$device_id);

        header("Location: maintenance.php?sent=success");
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
    <title>Bakıma Gönder</title>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">Bakıma Gönder</h1>

        <?php if ($error !== ""): ?>
            <div class="alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="card">
            <form method="post" action="send_maintenance.php">
                <label>Cihaz</label>
                <select name="device_id" required>
                    <option value="">Cihaz seçiniz</option>
                    <?php foreach ($devices as $device): ?>
                        <option value="<?= htmlspecialchars($device["id"]) ?>">
                            <?= htmlspecialchars($device["label"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Gönderim / Bakım Tarihi</label>
                <input type="date" name="send_date" value="<?= htmlspecialchars($today) ?>">

                <label>Firma</label>
                <input type="text" name="company" placeholder="Örn: Yetkili servis / teknik firma">

                <label>Arıza / Problem</label>
                <input type="text" name="problem" placeholder="Örn: Ekran kırık, açılmıyor, batarya sorunu..." required>

                <label>Açıklama</label>
                <textarea name="description" rows="4" placeholder="Bakım açıklaması yazabilirsin..."></textarea>

                <label>Durum</label>
                <select name="status">
                    <option value="Gönderildi" selected>Gönderildi</option>
                    <option value="Tamamlandı">Tamamlandı</option>
                </select>

                <label>Notlar</label>
                <textarea name="notes" rows="4" placeholder="Ek not yazabilirsin..."></textarea>

                <button type="submit" class="btn btn-success">Bakıma Gönder</button>
                <a href="maintenance.php" class="btn btn-secondary">Bakım Listesine Dön</a>
            </form>
        </div>
    </div>
</div>

</body>
</html>