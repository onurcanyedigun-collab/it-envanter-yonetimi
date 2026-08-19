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

$assignmentTable = "assignments";
$allowedAssignmentStatuses = ["Zimmetli", "İade Edildi"];

if (!table_exists($pdo, $assignmentTable)) {
    die("assignments tablosu bulunamadı.");
}

$assignmentColumns = get_columns($pdo, $assignmentTable);
$deviceColumns = get_columns($pdo, "devices");
$devices = get_device_options($pdo);

$brands = get_lookup_options($pdo, ["brands", "brand", "markalar", "marka"], ["id", "brand_id", "marka_id"], ["name", "brand_name", "marka_adi", "marka"]);
$models = get_lookup_options($pdo, ["models", "model", "modeller"], ["id", "model_id"], ["name", "model_name", "model_adi", "model"]);

// İstediğin gibi doğrudan locations tablosundan çekiyoruz
$locations = [];
if (table_exists($pdo, "locations")) {
    $stmtLoc = $pdo->query("SELECT `id`, `name`, `created_at` FROM `locations` WHERE 1 ORDER BY `name` ASC");
    $locations = $stmtLoc->fetchAll(PDO::FETCH_ASSOC);
}

$brandCol = find_column($deviceColumns, ["brand_id", "marka_id", "brand", "marka"]);
$modelCol = find_column($deviceColumns, ["model_id", "model"]);
$serialCol = find_column($deviceColumns, ["serial_no", "seri_no", "serial_number"]);

$error = "";

// Hangi cihazın seçili olduğunu belirle (GET veya POST'tan gelen)
$selectedDeviceId = $_GET["device_id"] ?? $_POST["device_id"] ?? null;
$selectedDeviceId = $selectedDeviceId ? intval($selectedDeviceId) : null;

// Seçili cihazın veritabanındaki güncel bilgilerini çek
$currentDevice = [];
if ($selectedDeviceId) {
    $stmtDev = $pdo->prepare("SELECT * FROM `devices` WHERE `id` = ? LIMIT 1");
    $stmtDev->execute([$selectedDeviceId]);
    $currentDevice = $stmtDev->fetch(PDO::FETCH_ASSOC) ?: [];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        $device_id = $_POST["device_id"] ?? "";
        $person_name = trim($_POST["person_name"] ?? "");
        $department = trim($_POST["department"] ?? "");
        $assignment_date = $_POST["assignment_date"] ?? date("Y-m-d");
        $return_date = empty($_POST["return_date"]) ? null : $_POST["return_date"];
        $status = trim($_POST["status"] ?? "");
        $notes = trim($_POST["notes"] ?? "");

        // Form üzerinden güncellenmek istenen marka, model, seri bilgileri
        $post_brand = $_POST["device_brand"] ?? "";
        $post_model = $_POST["device_model"] ?? "";
        $post_serial = trim($_POST["device_serial"] ?? "");

        if (!in_array($status, $allowedAssignmentStatuses, true)) {
            $status = "Zimmetli";
        }

        if ($device_id === "") {
            throw new Exception("Lütfen cihaz seçiniz.");
        }

        if ($person_name === "") {
            throw new Exception("Lütfen zimmetlenecek kişiyi yazınız.");
        }

        // Cihaz bilgilerinde değişiklik yapıldıysa devices tablosunu güncelle
        if ($device_id) {
            $devUpdates = [];
            $devParams = [];

            if ($brandCol) {
                $devUpdates[] = "`$brandCol` = ?";
                $devParams[] = $post_brand !== "" ? $post_brand : null;
            }
            if ($modelCol) {
                $devUpdates[] = "`$modelCol` = ?";
                $devParams[] = $post_model !== "" ? $post_model : null;
            }
            if ($serialCol) {
                $devUpdates[] = "`$serialCol` = ?";
                $devParams[] = $post_serial !== "" ? $post_serial : null;
            }

            if (!empty($devUpdates)) {
                $devParams[] = $device_id;
                $updSql = "UPDATE `devices` SET " . implode(", ", $devUpdates) . " WHERE `id` = ?";
                $pdo->prepare($updSql)->execute($devParams);
            }
        }

        // Zimmet kaydını ekle
        $insertData = [];
        add_insert_value($insertData, $assignmentColumns, ["device_id", "cihaz_id"], $device_id);
        add_insert_value($insertData, $assignmentColumns, ["person_name", "assigned_person", "assigned_to", "employee_name", "sorumlu_kisi", "kisi", "zimmetlenen"], $person_name);
        add_insert_value($insertData, $assignmentColumns, ["department", "birim"], $department, true);
        add_insert_value($insertData, $assignmentColumns, ["delivery_date", "assignment_date", "assigned_date", "zimmet_tarihi"], $assignment_date, true);
        add_insert_value($insertData, $assignmentColumns, ["return_date", "teslim_tarihi"], $return_date, true);
        add_insert_value($insertData, $assignmentColumns, ["status", "durum"], $status);
        add_insert_value($insertData, $assignmentColumns, ["notes", "notlar", "aciklama"], $notes, true);
        add_insert_value($insertData, $assignmentColumns, ["created_at"], date("Y-m-d H:i:s"));

        if (empty($insertData)) {
            throw new Exception("Zimmet kaydı için uygun kolon bulunamadı.");
        }

        $columns = array_keys($insertData);
        $placeholders = array_fill(0, count($columns), "?");

        $sql = "INSERT INTO `$assignmentTable` (`" . implode("`, `", $columns) . "`) VALUES (" . implode(", ", $placeholders) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_values($insertData));

        update_device_status($pdo, $device_id, "Aktif");

        $label = function_exists('get_device_label') ? get_device_label($pdo, $device_id) : "Cihaz #$device_id";
        logActivity($pdo, "ZİMMET", "Cihaz zimmetlendi: $label -> $person_name", (int)$device_id);

        header("Location: assignments.php?assigned=success");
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
    <title>Yeni Zimmet</title>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">Yeni Zimmet</h1>

        <?php if ($error !== ""): ?>
            <div class="alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="card">
            <!-- Cihaz seçildiğinde anında sayfayı güncelleyip verileri getirmesi için onchange eklendi -->
            <form method="get" action="assign_device.php" id="selectForm" style="margin-bottom: 15px;">
                <label>Cihaz Seçiniz</label>
                <select name="device_id" onchange="this.form.submit()" required style="width: 100%; padding: 8px;">
                    <option value="">Cihaz seçiniz</option>
                    <?php foreach ($devices as $device): ?>
                        <option value="<?= htmlspecialchars($device["id"]) ?>" <?= ($selectedDeviceId && $selectedDeviceId == $device["id"]) ? "selected" : "" ?>>
                            <?= htmlspecialchars($device["label"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <!-- Asıl Kayıt Formu -->
            <form method="post" action="assign_device.php">
                <input type="hidden" name="device_id" value="<?= htmlspecialchars($selectedDeviceId ?? "") ?>">

                <?php if ($selectedDeviceId): ?>
                    <div style="background: #f9fafb; padding: 15px; border: 1px solid #e5e7eb; border-radius: 6px; margin-bottom: 15px;">
                        <h3 style="margin-top: 0; font-size: 1rem; color: #374151;">Cihaz Bilgileri (Görüntüle / Düzenle)</h3>
                        
                        <label>Marka</label>
                        <select name="device_brand" style="margin-bottom: 10px; width: 100%; padding: 6px;">
                            <option value="">Seçiniz</option>
                            <?php foreach ($brands as $brand): ?>
                                <option value="<?= htmlspecialchars($brand["id"]) ?>" <?= (isset($currentDevice[$brandCol]) && (string)$currentDevice[$brandCol] === (string)$brand["id"]) ? "selected" : "" ?>>
                                    <?= htmlspecialchars($brand["name"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <label>Model</label>
                        <select name="device_model" style="margin-bottom: 10px; width: 100%; padding: 6px;">
                            <option value="">Seçiniz</option>
                            <?php foreach ($models as $model): ?>
                                <option value="<?= htmlspecialchars($model["id"]) ?>" <?= (isset($currentDevice[$modelCol]) && (string)$currentDevice[$modelCol] === (string)$model["id"]) ? "selected" : "" ?>>
                                    <?= htmlspecialchars($model["name"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <label>Seri Numarası</label>
                        <input type="text" name="device_serial" value="<?= htmlspecialchars($currentDevice[$serialCol] ?? "") ?>" placeholder="Seri No giriniz" style="width: 100%; padding: 6px; box-sizing: border-box;">
                    </div>
                <?php endif; ?>

                <label>Zimmetlenen Kişi</label>
                <input type="text" name="person_name" placeholder="Örn: Ahmet Yılmaz" required style="width: 100%; padding: 6px; box-sizing: border-box; margin-bottom: 10px;">

                <label>Departman / Lokasyon</label>
                <select name="department" style="width: 100%; padding: 6px; box-sizing: border-box; margin-bottom: 10px;">
                    <option value="">Lokasyon / Departman seçiniz</option>
                    <?php foreach ($locations as $loc): ?>
                        <option value="<?= htmlspecialchars($loc["name"]) ?>">
                            <?= htmlspecialchars($loc["name"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Zimmet Tarihi</label>
                <input type="date" name="assignment_date" value="<?= htmlspecialchars($today) ?>" style="width: 100%; padding: 6px; box-sizing: border-box; margin-bottom: 10px;">

                <label>İade Tarihi</label>
                <input type="date" name="return_date" style="width: 100%; padding: 6px; box-sizing: border-box; margin-bottom: 10px;">

                <label>Durum</label>
                <select name="status" style="width: 100%; padding: 6px; margin-bottom: 10px;">
                    <option value="Zimmetli" selected>Zimmetli</option>
                    <option value="İade Edildi">İade Edildi</option>
                </select>

                <label>Notlar</label>
                <textarea name="notes" rows="4" placeholder="Zimmet notu yazabilirsin..." style="width: 100%; padding: 6px; box-sizing: border-box; margin-bottom: 15px;"></textarea>

                <button type="submit" class="btn btn-success">Zimmet Oluştur</button>
                <a href="assignments.php" class="btn btn-secondary">Zimmet Listesine Dön</a>
            </form>
        </div>
    </div>
</div>

</body>
</html>