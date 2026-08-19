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

function get_distinct_values($pdo, $column)
{
    $stmt = $pdo->prepare("SELECT DISTINCT `$column` FROM `devices` WHERE `$column` IS NOT NULL AND `$column` != '' ORDER BY `$column` ASC");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function get_lookup_options($pdo, $possibleTables, $possibleIdColumns, $possibleNameColumns)
{
    foreach ($possibleTables as $table) {
        if (!table_exists($pdo, $table)) {
            continue;
        }

        $columns = get_columns($pdo, $table);

        $idColumn = find_column($columns, $possibleIdColumns);
        $nameColumn = find_column($columns, $possibleNameColumns);

        if ($idColumn && $nameColumn) {
            $stmt = $pdo->query("SELECT `$idColumn` AS id, `$nameColumn` AS name FROM `$table` ORDER BY `$nameColumn` ASC");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }

    return [];
}

function label_name($column)
{
    $labels = [
        "firma_no" => "firma No",
        "firma" => "firma No",
        "firma_number" => "firma No",

        "hostname" => "Hostname",
        "host_name" => "Hostname",
        "cihaz_adi" => "Cihaz Adı",

        "serial_no" => "Seri No",
        "seri_no" => "Seri No",
        "serial_number" => "Seri No",

        "ip_address" => "IP Adresi",
        "ip" => "IP Adresi",
        "ip_adresi" => "IP Adresi",

        "mac_address" => "MAC Adresi",
        "mac" => "MAC Adresi",
        "mac_adresi" => "MAC Adresi",

        "brand_id" => "Marka",
        "marka_id" => "Marka",
        "brand" => "Marka",
        "marka" => "Marka",

        "model_id" => "Model",
        "model" => "Model",
        "model_name" => "Model",

        "location_id" => "Lokasyon",
        "lokasyon_id" => "Lokasyon",
        "location" => "Lokasyon",
        "lokasyon" => "Lokasyon",

        "device_type" => "Cihaz Tipi",
        "cihaz_tipi" => "Cihaz Tipi",
        "type" => "Cihaz Tipi",
        "status" => "Durum",
        "durum" => "Durum",

        "notes" => "Notlar",
        "notlar" => "Notlar",
        "note" => "Notlar",
        "aciklama" => "Açıklama"
    ];

    return $labels[$column] ?? ucwords(str_replace("_", " ", $column));
}

if (!table_exists($pdo, "devices")) {
    die("devices tablosu bulunamadı.");
}

function ensure_lookup_table($pdo, $table)
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS `$table` (
        `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(255) NOT NULL UNIQUE,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Ensure UNIQUE constraint exists (table may have been created without it)
    $cols = get_columns($pdo, $table);
    if (array_key_exists("name", $cols)) {
        $idx = $pdo->query("SHOW INDEX FROM `$table` WHERE Column_name = 'name' AND Non_unique = 0");
        if (!$idx->fetch()) {
            $pdo->exec("ALTER TABLE `$table` ADD UNIQUE INDEX `uq_{$table}_name` (`name`)");
        }
    }
}

function add_fk_column_if_missing($pdo, $fkColumn)
{
    $cols = get_columns($pdo, "devices");
    if (!array_key_exists($fkColumn, $cols)) {
        $pdo->exec("ALTER TABLE `devices` ADD COLUMN `$fkColumn` INT NULL");
    }
}

function migrate_text_to_fk($pdo, $textColumn, $fkColumn, $lookupTable)
{
    $cols = get_columns($pdo, "devices");
    if (!array_key_exists($textColumn, $cols) || !array_key_exists($fkColumn, $cols)) {
        return;
    }
    $stmt = $pdo->prepare("SELECT DISTINCT `$textColumn` FROM `devices` WHERE `$textColumn` IS NOT NULL AND `$textColumn` != ''");
    $stmt->execute();
    $values = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($values as $value) {
        $ins = $pdo->prepare("INSERT IGNORE INTO `$lookupTable` (`name`) VALUES (?)");
        $ins->execute([$value]);
        $sel = $pdo->prepare("SELECT `id` FROM `$lookupTable` WHERE `name` = ?");
        $sel->execute([$value]);
        $lookupId = $sel->fetchColumn();
        if ($lookupId) {
            $upd = $pdo->prepare("UPDATE `devices` SET `$fkColumn` = ? WHERE `$textColumn` = ? AND (`$fkColumn` IS NULL OR `$fkColumn` = 0)");
            $upd->execute([$lookupId, $value]);
        }
    }
}

ensure_lookup_table($pdo, "brands");
ensure_lookup_table($pdo, "models");
ensure_lookup_table($pdo, "locations");

add_fk_column_if_missing($pdo, "brand_id");
add_fk_column_if_missing($pdo, "model_id");
add_fk_column_if_missing($pdo, "location_id");

$columns = get_columns($pdo, "devices");

migrate_text_to_fk($pdo, "brand", "brand_id", "brands");
migrate_text_to_fk($pdo, "marka", "brand_id", "brands");
migrate_text_to_fk($pdo, "model", "model_id", "models");
migrate_text_to_fk($pdo, "model_name", "model_id", "models");
migrate_text_to_fk($pdo, "location", "location_id", "locations");
migrate_text_to_fk($pdo, "lokasyon", "location_id", "locations");

// Sync brands from models table (add_model.php stores brand_name there)
if (table_exists($pdo, "models")) {
    $modelCols = get_columns($pdo, "models");
    $brandSrcCol = find_column($modelCols, ["brand_name", "marka", "brand", "marka_adi"]);
    if ($brandSrcCol) {
        $pdo->exec("INSERT IGNORE INTO `brands` (`name`) SELECT DISTINCT `$brandSrcCol` FROM `models` WHERE `$brandSrcCol` IS NOT NULL AND `$brandSrcCol` != ''");
    }
}

$idColumn = find_column($columns, ["id", "device_id", "cihaz_id"]);

if (!$idColumn) {
    die("devices tablosunda ID kolonu bulunamadı.");
}

$id = $_GET["id"] ?? $_POST["id"] ?? "";

if ($id === "" || !is_numeric($id)) {
    header("Location: devices.php?error=invalid_id");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM `devices` WHERE `$idColumn` = ? LIMIT 1");
$stmt->execute([$id]);
$device = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$device) {
    header("Location: devices.php?error=device_not_found");
    exit;
}

$brandColumn = find_column($columns, ["brand_id", "marka_id"]);
$modelColumn = find_column($columns, ["model_id"]);
$locationColumn = find_column($columns, ["location_id", "lokasyon_id"]);
$statusColumn = find_column($columns, ["status", "durum"]);
$deviceTypeColumn = find_column($columns, ["device_type", "cihaz_tipi", "type", "tip"]);

$brands = get_lookup_options(
    $pdo,
    ["brands", "brand", "markalar", "marka"],
    ["id", "brand_id", "marka_id"],
    ["name", "brand_name", "marka_adi", "marka"]
);

$models = get_lookup_options(
    $pdo,
    ["models", "model", "modeller"],
    ["id", "model_id"],
    ["name", "model_name", "model_adi", "model"]
);

$locations = get_lookup_options(
    $pdo,
    ["locations", "location", "lokasyonlar", "lokasyon"],
    ["id", "location_id", "lokasyon_id"],
    ["name", "location_name", "lokasyon_adi", "lokasyon"]
);



$error = "";

$editableColumns = [];

foreach ([
    ["firma_no", "firma", "firma_number"],
    ["hostname", "host_name", "cihaz_adi"],
    ["device_type", "cihaz_tipi", "type", "tip"],
    ["serial_no", "seri_no", "serial_number"],
    ["ip_address", "ip", "ip_adresi"],
    ["mac_address", "mac", "mac_adresi"],
    ["brand_id", "marka_id"],
    ["model_id"],
    ["location_id", "lokasyon_id"],
    ["status", "durum"],
    ["notes", "notlar", "note", "aciklama"]
] as $possibleColumns) {
    $found = find_column($columns, $possibleColumns);

    if ($found && !in_array($found, $editableColumns)) {
        $editableColumns[] = $found;
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        $updateData = [];

        $fkLookupTables = [
            $brandColumn => "brands",
            $modelColumn => "models",
            $locationColumn => "locations",
        ];

        foreach ($editableColumns as $column) {
            $newKey = $column . "_new";
            if (isset($_POST[$newKey]) && trim($_POST[$newKey]) !== "") {
                $newValue = trim($_POST[$newKey]);
                if (isset($fkLookupTables[$column])) {
                    $table = $fkLookupTables[$column];
                    $ins = $pdo->prepare("INSERT IGNORE INTO `$table` (`name`) VALUES (?)");
                    $ins->execute([$newValue]);
                    $sel = $pdo->prepare("SELECT `id` FROM `$table` WHERE `name` = ?");
                    $sel->execute([$newValue]);
                    $lookupId = $sel->fetchColumn();
                    $updateData[$column] = $lookupId ? (int)$lookupId : $newValue;
                } else {
                    $updateData[$column] = $newValue;
                }
            } elseif (isset($_POST[$column])) {
                $updateData[$column] = trim($_POST[$column]);
            }
        }

        $updatedAtColumn = find_column($columns, ["updated_at", "updated_date"]);
        if ($updatedAtColumn) {
            $updateData[$updatedAtColumn] = date("Y-m-d H:i:s");
        }

        if (empty($updateData)) {
            throw new Exception("Güncellenecek alan bulunamadı.");
        }

        $setParts = [];
        $params = [];

        foreach ($updateData as $column => $value) {
            $setParts[] = "`$column` = ?";
            $params[] = $value;
        }

        $params[] = $id;

        $sql = "UPDATE `devices` SET " . implode(", ", $setParts) . " WHERE `$idColumn` = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $label = get_device_label($pdo, $id);
        logActivity($pdo, "GÜNCELLE", "Cihaz güncellendi: $label", (int)$id);

        header("Location: devices.php?updated=success");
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

$statusOptions = ["Boşta", "Aktif", "Bakımda", "Arızalı", "Hurda"];
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Cihaz Düzenle</title>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">Cihaz Düzenle</h1>

        <?php if ($error !== ""): ?>
            <div class="alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="card">
            <form method="post" action="edit_device.php">
                <input type="hidden" name="id" value="<?= htmlspecialchars($id) ?>">

                <?php foreach ($editableColumns as $column): ?>
                    <?php if ($column === $brandColumn): ?>
                        <label><?= label_name($column) ?></label>
                        <select name="<?= htmlspecialchars($column) ?>" style="margin-bottom:4px">
                            <option value="">Seçiniz</option>
                            <?php foreach ($brands as $brand): ?>
                                <option value="<?= htmlspecialchars($brand["id"]) ?>" <?= (string)$device[$column] === (string)$brand["id"] ? "selected" : "" ?>>
                                    <?= htmlspecialchars($brand["name"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="<?= htmlspecialchars($column) ?>_new" placeholder="veya yeni marka ekleyin" style="font-size:0.85em;width:100%">

                    <?php elseif ($column === $modelColumn): ?>
                        <label><?= label_name($column) ?></label>
                        <select name="<?= htmlspecialchars($column) ?>" style="margin-bottom:4px">
                            <option value="">Seçiniz</option>
                            <?php foreach ($models as $model): ?>
                                <option value="<?= htmlspecialchars($model["id"]) ?>" <?= (string)$device[$column] === (string)$model["id"] ? "selected" : "" ?>>
                                    <?= htmlspecialchars($model["name"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="<?= htmlspecialchars($column) ?>_new" placeholder="veya yeni model ekleyin" style="font-size:0.85em;width:100%">

                    <?php elseif ($column === $locationColumn): ?>
                        <label><?= label_name($column) ?></label>
                        <select name="<?= htmlspecialchars($column) ?>" style="margin-bottom:4px">
                            <option value="">Seçiniz</option>
                            <?php foreach ($locations as $location): ?>
                                <option value="<?= htmlspecialchars($location["id"]) ?>" <?= (string)$device[$column] === (string)$location["id"] ? "selected" : "" ?>>
                                    <?= htmlspecialchars($location["name"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="<?= htmlspecialchars($column) ?>_new" placeholder="veya yeni lokasyon ekleyin" style="font-size:0.85em;width:100%">

                    <?php elseif ($column === $deviceTypeColumn): ?>
                        <label><?= label_name($column) ?></label>
                        <select name="<?= htmlspecialchars($column) ?>">
                            <option value="">Seçiniz</option>
                            <?php foreach ($deviceTypes as $type): ?>
                                <option value="<?= htmlspecialchars($type) ?>" <?= (string)$device[$column] === $type ? "selected" : "" ?>>
                                    <?= htmlspecialchars($type) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                    <?php elseif ($column === $statusColumn): ?>
                        <label><?= label_name($column) ?></label>
                        <select name="<?= htmlspecialchars($column) ?>">
                            <?php foreach ($statusOptions as $status): ?>
                                <option value="<?= htmlspecialchars($status) ?>" <?= (string)$device[$column] === $status ? "selected" : "" ?>>
                                    <?= htmlspecialchars($status) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                    <?php elseif (in_array($column, ["notes", "notlar", "note", "aciklama"])): ?>
                        <label><?= label_name($column) ?></label>
                        <textarea name="<?= htmlspecialchars($column) ?>" rows="4"><?= htmlspecialchars($device[$column] ?? "") ?></textarea>

                    <?php else: ?>
                        <label><?= label_name($column) ?></label>
                        <input type="text" name="<?= htmlspecialchars($column) ?>" value="<?= htmlspecialchars($device[$column] ?? "") ?>">
                    <?php endif; ?>
                <?php endforeach; ?>

                <button type="submit" class="btn btn-success">Güncelle</button>
                <a href="devices.php" class="btn btn-secondary">Cihaz Listesine Dön</a>
            </form>
        </div>
    </div>
</div>

</body>
</html>