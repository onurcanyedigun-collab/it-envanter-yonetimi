<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

function get_columns($pdo, $table)
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
    $columns = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $columns[] = $row["Field"];
    }

    return $columns;
}

function find_column($columns, $possibleNames)
{
    foreach ($possibleNames as $name) {
        if (in_array($name, $columns)) {
            return $name;
        }
    }

    return null;
}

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

function fetch_options($pdo, $possibleTables, $possibleIdColumns, $possibleNameColumns)
{
    foreach ($possibleTables as $table) {
        if (!table_exists($pdo, $table)) {
            continue;
        }

        $columns = get_columns($pdo, $table);
        $idColumn = find_column($columns, $possibleIdColumns);
        $nameColumn = find_column($columns, $possibleNameColumns);

        if (!$idColumn || !$nameColumn) {
            continue;
        }

        $stmt = $pdo->query("SELECT `$idColumn` AS id, `$nameColumn` AS name FROM `$table` ORDER BY `$nameColumn` ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    return [];
}

function generate_firma_no($pdo, $columns)
{
    $firmaColumn = find_column($columns, ["firma_no", "firma", "firma_number"]);

    if (!$firmaColumn) {
        return "";
    }

    $stmt = $pdo->query("SELECT `$firmaColumn` FROM `devices` WHERE `$firmaColumn` LIKE 'HKS%'");
    $maxNumber = 0;

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if (preg_match("/HKS(\d+)/", $row[$firmaColumn], $match)) {
            $number = (int) $match[1];
            if ($number > $maxNumber) {
                $maxNumber = $number;
            }
        }
    }

    return "HKS" . str_pad($maxNumber + 1, 4, "0", STR_PAD_LEFT);
}

function find_serial_from_raw($data)
{
    if (!is_array($data)) {
        return "";
    }

    foreach ($data as $key => $value) {
        $lowerKey = strtolower((string) $key);

        if (!is_array($value)) {
            if (
                strpos($lowerKey, "serial") !== false ||
                $lowerKey === "sn" ||
                strpos($lowerKey, "seri") !== false
            ) {
                return trim((string) $value);
            }
        }

        if (is_array($value)) {
            $result = find_serial_from_raw($value);
            if ($result !== "") {
                return $result;
            }
        }
    }

    return "";
}

function add_value(&$insertData, $columns, $possibleColumns, $value, $allowEmpty = false)
{
    $column = find_column($columns, $possibleColumns);

    if (!$column) {
        return;
    }

    if ($value === "" && !$allowEmpty) {
        return;
    }

    $insertData[$column] = $value;
}

$columns = get_columns($pdo, "devices");

$hostname = $_POST["hostname"] ?? $_GET["hostname"] ?? "";
$ip_address = $_POST["ip_address"] ?? $_GET["ip_address"] ?? "";
$mac_address = $_POST["mac_address"] ?? $_GET["mac_address"] ?? "";
$raw_data_encoded = $_POST["raw_data"] ?? $_GET["raw_data"] ?? "";

$raw_array = [];
if ($raw_data_encoded !== "") {
    $decoded = base64_decode($raw_data_encoded, true);
    if ($decoded !== false) {
        $raw_array = json_decode($decoded, true);
        if (!is_array($raw_array)) {
            $raw_array = [];
        }
    }
}

$serial_from_raw = find_serial_from_raw($raw_array);

$firma_no = $_POST["firma_no"] ?? generate_firma_no($pdo, $columns);
$serial_no = $_POST["serial_no"] ?? $serial_from_raw;
$status = $_POST["status"] ?? "Aktif";
$notes = $_POST["notes"] ?? "DHCP listesinden aktarıldı.";
$brand_id = $_POST["brand_id"] ?? "";
$model_id = $_POST["model_id"] ?? "";
$location_id = $_POST["location_id"] ?? "";

$brands = fetch_options(
    $pdo,
    ["brands", "brand", "markalar", "marka"],
    ["id", "brand_id", "marka_id"],
    ["name", "brand_name", "marka_adi", "marka"]
);

$models = fetch_options(
    $pdo,
    ["models", "model", "modeller"],
    ["id", "model_id"],
    ["name", "model_name", "model_adi", "model"]
);

$locations = fetch_options(
    $pdo,
    ["locations", "location", "lokasyonlar", "lokasyon"],
    ["id", "location_id", "lokasyon_id"],
    ["name", "location_name", "lokasyon_adi", "lokasyon"]
);

$error = "";
$success = "";

if (isset($_POST["save_device"])) {
    try {
        $macColumn = find_column($columns, ["mac_address", "mac", "mac_adresi"]);
        $ipColumn = find_column($columns, ["ip_address", "ip", "ip_adresi"]);

        $duplicateWhere = [];
        $duplicateParams = [];

        if ($macColumn && $mac_address !== "") {
            $duplicateWhere[] = "`$macColumn` = ?";
            $duplicateParams[] = $mac_address;
        }

        if ($ipColumn && $ip_address !== "") {
            $duplicateWhere[] = "`$ipColumn` = ?";
            $duplicateParams[] = $ip_address;
        }

        if (!empty($duplicateWhere)) {
            $sql = "SELECT * FROM `devices` WHERE " . implode(" OR ", $duplicateWhere) . " LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($duplicateParams);
            $existingDevice = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existingDevice) {
                throw new Exception("Bu cihaz zaten envanterde olabilir. Aynı IP veya MAC adresi bulundu.");
            }
        }

        $insertData = [];

        add_value($insertData, $columns, ["firma_no", "firma", "firma_number"], $firma_no);
        add_value($insertData, $columns, ["hostname", "host_name", "cihaz_adi"], $hostname, true);
        add_value($insertData, $columns, ["ip_address", "ip", "ip_adresi"], $ip_address, true);
        add_value($insertData, $columns, ["mac_address", "mac", "mac_adresi"], $mac_address, true);
        add_value($insertData, $columns, ["serial_no", "seri_no", "serial_number"], $serial_no, true);
        add_value($insertData, $columns, ["status", "durum"], $status);
        add_value($insertData, $columns, ["notes", "note", "notlar", "aciklama"], $notes, true);
        add_value($insertData, $columns, ["brand_id", "marka_id"], $brand_id);
        add_value($insertData, $columns, ["model_id"], $model_id);
        add_value($insertData, $columns, ["location_id", "lokasyon_id"], $location_id);

        $now = date("Y-m-d H:i:s");
        add_value($insertData, $columns, ["created_at", "created_date"], $now);
        add_value($insertData, $columns, ["updated_at", "updated_date"], $now);

        if (empty($insertData)) {
            throw new Exception("devices tablosuna eklenecek uygun kolon bulunamadı.");
        }

        $columnNames = array_keys($insertData);
        $placeholders = array_fill(0, count($columnNames), "?");

        $sql = "INSERT INTO `devices` (`" . implode("`, `", $columnNames) . "`) VALUES (" . implode(", ", $placeholders) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_values($insertData));

        $newId = (int)$pdo->lastInsertId();
        $label = $hostname ?: $ip_address ?: "#$newId";
        logActivity($pdo, "DHCP_AKTAR", "DHCP'den envantere aktarıldı: $label", $newId);

        header("Location: devices.php?dhcp_import=success");
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>DHCP Cihazını Envantere Aktar</title>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">DHCP Cihazını Envantere Aktar</h1>

        <?php if ($error !== ""): ?>
            <div class="alert-error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ""): ?>
            <div class="alert-success">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <form method="post" action="import_dhcp_single.php">
                <input type="hidden" name="raw_data" value="<?= htmlspecialchars($raw_data_encoded) ?>">

                <label>firma No</label>
                <input type="text" name="firma_no" value="<?= htmlspecialchars($firma_no) ?>" readonly>

                <label>Hostname</label>
                <input type="text" name="hostname" value="<?= htmlspecialchars($hostname) ?>">

                <label>IP Adresi</label>
                <input type="text" name="ip_address" value="<?= htmlspecialchars($ip_address) ?>">

                <label>MAC Adresi</label>
                <input type="text" name="mac_address" value="<?= htmlspecialchars($mac_address) ?>">

                <label>Seri No</label>
                <input type="text" name="serial_no" value="<?= htmlspecialchars($serial_no) ?>">

                <label>Durum</label>
                <select name="status">
                    <option value="Boşta" <?= $status == "Boşta" ? "selected" : "" ?>>Boşta</option>
                    <option value="Aktif" <?= $status == "Aktif" ? "selected" : "" ?>>Aktif</option>
                    <option value="Bakımda" <?= $status == "Bakımda" ? "selected" : "" ?>>Bakımda</option>
                    <option value="Arızalı" <?= $status == "Arızalı" ? "selected" : "" ?>>Arızalı</option>
                    <option value="Hurda" <?= $status == "Hurda" ? "selected" : "" ?>>Hurda</option>
                </select>

                <label>Marka</label>
                <select name="brand_id">
                    <option value="">Seçiniz</option>
                    <?php foreach ($brands as $brand): ?>
                        <option value="<?= htmlspecialchars($brand["id"]) ?>" <?= $brand_id == $brand["id"] ? "selected" : "" ?>>
                            <?= htmlspecialchars($brand["name"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Model</label>
                <select name="model_id">
                    <option value="">Seçiniz</option>
                    <?php foreach ($models as $model): ?>
                        <option value="<?= htmlspecialchars($model["id"]) ?>" <?= $model_id == $model["id"] ? "selected" : "" ?>>
                            <?= htmlspecialchars($model["name"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Lokasyon</label>
                <select name="location_id">
                    <option value="">Seçiniz</option>
                    <?php foreach ($locations as $location): ?>
                        <option value="<?= htmlspecialchars($location["id"]) ?>" <?= $location_id == $location["id"] ? "selected" : "" ?>>
                            <?= htmlspecialchars($location["name"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Notlar</label>
                <textarea name="notes" rows="4"><?= htmlspecialchars($notes) ?></textarea>

                <button type="submit" name="save_device" class="btn btn-success">Cihazı Envantere Kaydet</button>
                <a href="dhcp_devices.php" class="btn btn-secondary">DHCP Listesine Dön</a>
            </form>
        </div>
    </div>
</div>

</body>
</html>
