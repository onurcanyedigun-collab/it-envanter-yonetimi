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
        $columns[] = $row["Field"];
    }

    return $columns;
}

function find_column($columns, $names)
{
    foreach ($names as $name) {
        if (in_array($name, $columns)) {
            return $name;
        }
    }

    return null;
}

function add_column_if_missing($pdo, $table, $column, $definition)
{
    $columns = get_columns($pdo, $table);

    if (!in_array($column, $columns)) {
        $pdo->exec("ALTER TABLE `$table` ADD `$column` $definition");
    }
}

function get_lookup_items($pdo, $tableNames, $idNames, $nameNames)
{
    foreach ($tableNames as $table) {
        if (!table_exists($pdo, $table)) {
            continue;
        }

        $columns = get_columns($pdo, $table);

        $idColumn = find_column($columns, $idNames);
        $nameColumn = find_column($columns, $nameNames);

        if ($idColumn && $nameColumn) {
            $stmt = $pdo->query("SELECT `$idColumn` AS id, `$nameColumn` AS name FROM `$table` ORDER BY `$nameColumn` ASC");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }

    return [];
}

if (!table_exists($pdo, "devices")) {
    $pdo->exec("
        CREATE TABLE devices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            firma_no VARCHAR(100) NULL,
            hostname VARCHAR(255) NULL,
            device_type VARCHAR(100) NULL,
            brand_id INT NULL,
            model_id INT NULL,
            serial_no VARCHAR(255) NULL,
            ip_address VARCHAR(100) NULL,
            mac_address VARCHAR(100) NULL,
            location_id INT NULL,
            status VARCHAR(100) DEFAULT 'Boşta',
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

add_column_if_missing($pdo, "devices", "device_type", "VARCHAR(100) NULL");
add_column_if_missing($pdo, "devices", "brand_id", "INT NULL");
add_column_if_missing($pdo, "devices", "model_id", "INT NULL");
add_column_if_missing($pdo, "devices", "location_id", "INT NULL");

function ensure_lookup_table_add($pdo, $table)
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS `$table` (
        `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(255) NOT NULL UNIQUE,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $cols = get_columns($pdo, $table);
    if (array_key_exists("name", $cols)) {
        $idx = $pdo->query("SHOW INDEX FROM `$table` WHERE Column_name = 'name' AND Non_unique = 0");
        if (!$idx->fetch()) {
            $pdo->exec("ALTER TABLE `$table` ADD UNIQUE INDEX `uq_{$table}_name` (`name`)");
        }
    }
}

ensure_lookup_table_add($pdo, "brands");
ensure_lookup_table_add($pdo, "models");
ensure_lookup_table_add($pdo, "locations");

if (table_exists($pdo, "models")) {
    $modelCols = get_columns($pdo, "models");
    $brandSrcCol = find_column($modelCols, ["brand_name", "marka", "brand", "marka_adi"]);
    if ($brandSrcCol) {
        $pdo->exec("INSERT IGNORE INTO `brands` (`name`) SELECT DISTINCT `$brandSrcCol` FROM `models` WHERE `$brandSrcCol` IS NOT NULL AND `$brandSrcCol` != ''");
    }
}

$columns = get_columns($pdo, "devices");

$firmaColumn = find_column($columns, ["firma_no", "firma", "firma_number"]);
$hostnameColumn = find_column($columns, ["hostname", "host_name", "cihaz_adi"]);
$deviceTypeColumn = find_column($columns, ["device_type", "cihaz_tipi", "type", "tip"]);
$brandColumn = find_column($columns, ["brand_id", "marka_id"]);
$modelColumn = find_column($columns, ["model_id"]);
$serialColumn = find_column($columns, ["serial_no", "seri_no", "serial_number"]);
$ipColumn = find_column($columns, ["ip_address", "ip", "ip_adresi"]);
$macColumn = find_column($columns, ["mac_address", "mac", "mac_adresi"]);
$locationColumn = find_column($columns, ["location_id", "lokasyon_id"]);
$statusColumn = find_column($columns, ["status", "durum"]);
$notesColumn = find_column($columns, ["notes", "notlar", "note", "aciklama"]);

$brands = get_lookup_items(
    $pdo,
    ["brands", "brand", "markalar", "marka"],
    ["id", "brand_id", "marka_id"],
    ["name", "brand_name", "marka_adi", "marka"]
);

$models = get_lookup_items(
    $pdo,
    ["models", "model", "modeller"],
    ["id", "model_id"],
    ["name", "model_name", "model_adi", "model"]
);

$locations = get_lookup_items(
    $pdo,
    ["locations", "location", "lokasyonlar", "lokasyon"],
    ["id", "location_id", "lokasyon_id"],
    ["name", "location_name", "lokasyon_adi", "lokasyon"]
);

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        $firma_no   = trim($_POST["firma_no"] ?? "");
        $hostname    = trim($_POST["hostname"] ?? "");
        $device_type = trim($_POST["device_type"] ?? "");
        $brand_id    = !empty($_POST["brand_id"]) ? (int)$_POST["brand_id"] : null;
        $model_id    = !empty($_POST["model_id"]) ? (int)$_POST["model_id"] : null;
        $serial_no   = trim($_POST["serial_no"] ?? "");
        $ip_address  = trim($_POST["ip_address"] ?? "");
        $mac_address = trim($_POST["mac_address"] ?? "");
        $location_id = !empty($_POST["location_id"]) ? (int)$_POST["location_id"] : null;
        $status      = trim($_POST["status"] ?? "Boşta");
        $notes       = trim($_POST["notes"] ?? "");

        $sql = "
            INSERT INTO devices (
                firma_no, hostname, device_type, brand_id, model_id, 
                serial_no, ip_address, mac_address, location_id, status, notes, created_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()
            )
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $firma_no,
            $hostname,
            $device_type,
            $brand_id,
            $model_id,
            $serial_no,
            $ip_address,
            $mac_address,
            $location_id,
            $status,
            $notes
        ]);

        $newId = (int)$pdo->lastInsertId();
        $label = ($firma_no ?: $hostname ?: "#$newId");
        
        if (function_exists('logActivity')) {
            logActivity($pdo, "EKLE", "Cihaz eklendi: $label", $newId);
        }

        header("Location: devices.php?added=success");
        exit;
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$deviceTypes = [
    "PC",
    "Laptop",
    "Tablet",
    "Telefon",
    "TV",
    "Yazıcı",
    "Kamera",
    "Switch",
	"Kiosk-PC",
    "Network",
	"El Terminali",
    "AP",
    "Sunucu",
    "Backbone",
    "Santral",
    "Storage",

    "Diğer"
];
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Yeni Cihaz Ekle</title>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">Yeni Cihaz Ekle</h1>

        <?php if ($error !== ""): ?>
            <div class="alert-error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <form method="post" action="add_device.php">

                <label>firma No</label>
                <input type="text" name="firma_no">

                <label>Hostname / Cihaz Adı</label>
                <input type="text" name="hostname">

                <label>Cihaz Tipi</label>
                <select name="device_type">
                    <option value="">Seçiniz</option>
                    <?php foreach ($deviceTypes as $type): ?>
                        <option value="<?= htmlspecialchars($type) ?>">
                            <?= htmlspecialchars($type) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Marka</label>
                <select name="brand_id">
                    <option value="">Seçiniz</option>
                    <?php foreach ($brands as $brand): ?>
                        <option value="<?= htmlspecialchars($brand["id"]) ?>">
                            <?= htmlspecialchars($brand["name"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Model</label>
                <select name="model_id">
                    <option value="">Seçiniz</option>
                    <?php foreach ($models as $model): ?>
                        <option value="<?= htmlspecialchars($model["id"]) ?>">
                            <?= htmlspecialchars($model["name"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Seri No</label>
                <input type="text" name="serial_no">

                <label>IP Adresi</label>
                <input type="text" name="ip_address">

                <label>MAC Adresi</label>
                <input type="text" name="mac_address">

                <label>Lokasyon</label>
                <select name="location_id">
                    <option value="">Seçiniz</option>
                    <?php foreach ($locations as $location): ?>
                        <option value="<?= htmlspecialchars($location["id"]) ?>">
                            <?= htmlspecialchars($location["name"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Durum</label>
                <select name="status">
                    <option value="Boşta">Boşta</option>
                    <option value="Aktif">Aktif</option>
                    <option value="Bakımda">Bakımda</option>
                    <option value="Arızalı">Arızalı</option>
                    <option value="Hurda">Hurda</option>
                </select>

                <label>Notlar</label>
                <textarea name="notes" rows="4"></textarea>

                <br><br>

                <button type="submit" class="btn btn-success">Kaydet</button>
                <a href="devices.php" class="btn btn-secondary">Geri Dön</a>

            </form>
        </div>
    </div>
</div>

</body>
</html>