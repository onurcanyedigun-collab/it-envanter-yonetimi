<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "config.php";

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = new PDO(
        "mysql:host=localhost;port=3306;dbname=it_envanter;charset=utf8mb4",
        "root",
        "root"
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

function column_label($column)
{
    $labels = [
        "id" => "ID",
        "device_id" => "Cihaz",
        "cihaz_id" => "Cihaz",
        "person_name" => "Zimmetlenen Kişi",
        "assigned_person" => "Zimmetlenen Kişi",
        "assigned_to" => "Zimmetlenen Kişi",
        "employee_name" => "Personel",
        "sorumlu_kisi" => "Sorumlu Kişi",
        "kisi" => "Kişi",
        "department" => "Departman",
        "birim" => "Birim",
        "assignment_date" => "Zimmet Tarihi",
        "assigned_date" => "Zimmet Tarihi",
        "zimmet_tarihi" => "Zimmet Tarihi",
        "return_date" => "İade Tarihi",
        "teslim_tarihi" => "İade Tarihi",
        "status" => "Durum",
        "durum" => "Durum",
        "notes" => "Notlar",
        "notlar" => "Notlar",
        "created_at" => "Oluşturma Tarihi",
        "updated_at" => "Güncelleme Tarihi",
        "firma_no" => "firma No",
        "hostname" => "Hostname",
        "serial_no" => "Seri No",
        "brand" => "Marka",
        "marka" => "Marka",
        "model" => "Model",
        "ip_address" => "IP",
        "mac_address" => "MAC"
    ];

    return $labels[$column] ?? ucwords(str_replace("_", " ", $column));
}

function sort_link($label, $column, $currentSort, $currentOrder, $search, $tab = "aktif")
{
    $nextOrder = "asc";
    $arrow = "";

    if ($currentSort === $column) {
        if ($currentOrder === "asc") {
            $nextOrder = "desc";
            $arrow = " ▲";
        } else {
            $nextOrder = "asc";
            $arrow = " ▼";
        }
    }

    $query = http_build_query([
        "search" => $search,
        "sort" => $column,
        "order" => $nextOrder,
        "tab" => $tab
    ]);

    return '<a href="assignments.php?' . htmlspecialchars($query) . '" style="color:#111827;text-decoration:none;">' .
        htmlspecialchars($label . $arrow) .
        '</a>';
}

$assignmentColumns = get_columns($pdo, "assignments");
$deviceColumns = get_columns($pdo, "devices");

$assignmentIdColumn = find_column($assignmentColumns, ["id", "assignment_id", "zimmet_id"]);
$assignmentDeviceColumn = find_column($assignmentColumns, ["device_id", "cihaz_id"]);
$assignmentStatusColumn = find_column($assignmentColumns, ["status", "durum"]);

$deviceIdColumn = find_column($deviceColumns, ["id", "device_id", "cihaz_id"]);
$firmaColumn = find_column($deviceColumns, ["firma_no", "firma", "firma_number"]);
$hostnameColumn = find_column($deviceColumns, ["hostname", "host_name", "cihaz_adi"]);
$serialColumn = find_column($deviceColumns, ["serial_no", "seri_no", "serial_number"]);

// Marka ve Model kolonları (İlişkisel tablolar veya düz metinler dahil her ihtimale karşı aranır)
$brandCol = find_column($deviceColumns, ["brand_id", "marka_id", "brand", "marka"]);
$modelCol = find_column($deviceColumns, ["model_id", "model", "model_name"]);

$ipColumn = find_column($deviceColumns, ["ip_address", "ip", "ip_adresi"]);
$macColumn = find_column($deviceColumns, ["mac_address", "mac", "mac_adresi"]);

$search = trim($_GET["search"] ?? "");
$sort = $_GET["sort"] ?? "";
$order = strtolower($_GET["order"] ?? "desc");
$tab = $_GET["tab"] ?? "aktif";

if (!in_array($order, ["asc", "desc"])) {
    $order = "desc";
}

$selectParts = ["a.*"];
$joins = [];

if ($assignmentDeviceColumn && $deviceIdColumn) {
    if ($firmaColumn) {
        $selectParts[] = "d.`$firmaColumn` AS firma_no";
    }

    if ($hostnameColumn) {
        $selectParts[] = "d.`$hostnameColumn` AS hostname";
    }

    if ($serialColumn) {
        $selectParts[] = "d.`$serialColumn` AS serial_no";
    }

    // Marka için LEFT JOIN veya direkt alan seçimi
    if ($brandCol) {
        if (strpos($brandCol, '_id') !== false && table_exists($pdo, "brands")) {
            $joins[] = "LEFT JOIN brands b_brand ON d.`$brandCol` = b_brand.`id`";
            $selectParts[] = "b_brand.`name` AS brand";
        } else {
            $selectParts[] = "d.`$brandCol` AS brand";
        }
    }

    // Model için LEFT JOIN veya direkt alan seçimi
    if ($modelCol) {
        if (strpos($modelCol, '_id') !== false && table_exists($pdo, "models")) {
            $joins[] = "LEFT JOIN models b_model ON d.`$modelCol` = b_model.`id`";
            $selectParts[] = "b_model.`name` AS model";
        } else {
            $selectParts[] = "d.`$modelCol` AS model";
        }
    }

    if ($ipColumn) {
        $selectParts[] = "d.`$ipColumn` AS ip_address";
    }

    if ($macColumn) {
        $selectParts[] = "d.`$macColumn` AS mac_address";
    }
}

// WHERE koşullarını oluştur
$whereClauses = [];
$whereParams = [];

// Sekmeye göre durum filtresi
if ($assignmentStatusColumn) {
    if ($tab === "gecmis") {
        $whereClauses[] = "a.`$assignmentStatusColumn` = 'İade Edildi'";
    } else {
        $whereClauses[] = "a.`$assignmentStatusColumn` = 'Zimmetli'";
    }
}

// Arama filtresi
$searchParts = [];

foreach ($assignmentColumns as $column => $type) {
    $typeLower = strtolower($type);

    if (
        strpos($typeLower, "char") !== false ||
        strpos($typeLower, "text") !== false ||
        strpos($typeLower, "varchar") !== false ||
        strpos($typeLower, "enum") !== false ||
        strpos($typeLower, "date") !== false
    ) {
        $searchParts[] = "a.`$column` LIKE ?";
        $whereParams[] = "%" . $search . "%";
    }
}

if ($assignmentDeviceColumn && $deviceIdColumn) {
    $searchableDeviceCols = array_filter([$firmaColumn, $hostnameColumn, $serialColumn, $ipColumn, $macColumn]);
    foreach ($searchableDeviceCols as $deviceCol) {
        if ($deviceCol) {
            $searchParts[] = "d.`$deviceCol` LIKE ?";
            $whereParams[] = "%" . $search . "%";
        }
    }
    // Marka ve model metin araması için
    if ($brandCol && strpos($brandCol, '_id') === false) {
        $searchParts[] = "d.`$brandCol` LIKE ?";
        $whereParams[] = "%" . $search . "%";
    }
    if ($modelCol && strpos($modelCol, '_id') === false) {
        $searchParts[] = "d.`$modelCol` LIKE ?";
        $whereParams[] = "%" . $search . "%";
    }
}

if ($search !== "" && !empty($searchParts)) {
    $whereClauses[] = "(" . implode(" OR ", $searchParts) . ")";
}

$whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";
$params = ($search !== "" && !empty($searchParts)) ? $whereParams : [];

$joinedColumns = array_merge(
    array_keys($assignmentColumns),
    ["firma_no", "hostname", "serial_no", "brand", "model", "ip_address", "mac_address"]
);

if ($sort === "" || !in_array($sort, $joinedColumns)) {
    $sort = find_column($assignmentColumns, ["assignment_date", "assigned_date", "zimmet_tarihi", "created_at", "id"]) ?? array_key_first($assignmentColumns);
}

if (array_key_exists($sort, $assignmentColumns)) {
    $orderSql = "a.`$sort` $order";
} else {
    $orderSql = "`$sort` $order";
}

$sql = "SELECT " . implode(", ", $selectParts) . " FROM assignments a ";

if ($assignmentDeviceColumn && $deviceIdColumn) {
    $sql .= "LEFT JOIN devices d ON a.`$assignmentDeviceColumn` = d.`$deviceIdColumn` ";
    if (!empty($joins)) {
        $sql .= implode(" ", $joins) . " ";
    }
}

$sql .= "$whereSql ORDER BY $orderSql";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$displayColumns = [];

foreach (["firma_no", "hostname", "serial_no", "brand", "model", "ip_address", "mac_address"] as $extraCol) {
    if (!empty($assignments) && array_key_exists($extraCol, $assignments[0])) {
        $displayColumns[] = $extraCol;
    }
}

foreach ($assignmentColumns as $column => $type) {
    if ($column === $assignmentIdColumn || $column === $assignmentDeviceColumn) {
        continue;
    }

    $displayColumns[] = $column;
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Zimmetler</title>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">Zimmetler</h1>

        <?php if (isset($_SESSION["success"])): ?>
            <div class="alert-success"><?= htmlspecialchars($_SESSION["success"]) ?></div>
            <?php unset($_SESSION["success"]); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION["error"])): ?>
            <div class="alert-error"><?= htmlspecialchars($_SESSION["error"]) ?></div>
            <?php unset($_SESSION["error"]); ?>
        <?php endif; ?>

        <div class="tab-nav" style="margin-bottom:15px; display:flex; gap:0; border-bottom:2px solid #ddd;">
            <a href="assignments.php?tab=aktif" class="tab-link" style="padding:10px 20px; text-decoration:none; color:#333; border-bottom:2px solid <?= $tab === 'aktif' ? '#4CAF50' : 'transparent' ?>; font-weight:<?= $tab === 'aktif' ? 'bold' : 'normal' ?>; margin-bottom:-2px;">
                Aktif Zimmetler
            </a>
            <a href="assignments.php?tab=gecmis" class="tab-link" style="padding:10px 20px; text-decoration:none; color:#333; border-bottom:2px solid <?= $tab === 'gecmis' ? '#4CAF50' : 'transparent' ?>; font-weight:<?= $tab === 'gecmis' ? 'bold' : 'normal' ?>; margin-bottom:-2px;">
                Geçmiş Zimmetler
            </a>
        </div>

        <div class="card">
            <form method="get" action="assignments.php" style="display:flex; gap:10px; align-items:end;">
                <div style="flex:1;">
                    <label>Arama</label>
                    <input 
                        type="text" 
                        name="search" 
                        placeholder="Cihaz, marka, model, seri no, kişi, tarih, durum ara..." 
                        value="<?= htmlspecialchars($search) ?>"
                    >
                </div>

                <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
                <input type="hidden" name="order" value="<?= htmlspecialchars($order) ?>">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">

                <button type="submit" class="btn btn-primary">Ara</button>
                <a href="assignments.php?tab=<?= htmlspecialchars($tab) ?>" class="btn btn-secondary">Temizle</a>
                <?php if ($tab !== "gecmis"): ?>
                    <a href="assign_device.php" class="btn btn-success">Yeni Zimmet</a>
                    <a href="assignment_prints.php" class="btn btn-primary">Tutanaklar</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="card">
            <p><strong>Toplam kayıt:</strong> <?= count($assignments) ?></p>

            <?php if (empty($assignments)): ?>
                <p>Zimmet kaydı bulunamadı.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <?php foreach ($displayColumns as $column): ?>
                                <th>
                                    <?= sort_link(column_label($column), $column, $sort, $order, $search, $tab) ?>
                                </th>
                            <?php endforeach; ?>

                            <th>İşlem</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($assignments as $assignment): ?>
                            <tr>
                                <?php foreach ($displayColumns as $column): ?>
                                    <td>
                                        <?php
                                        $val = $assignment[$column] ?? "";
                                        if ($val !== "" && in_array($column, ["created_at", "updated_at", "created_date", "updated_date"])) {
                                            $ts = strtotime($val);
                                            if ($ts) $val = date("d.m.Y H:i", $ts);
                                        }
                                        ?>
                                        <?= htmlspecialchars($val !== "" ? $val : "-") ?>
                                    </td>
                                <?php endforeach; ?>

                                <td>
                                    <?php if ($assignmentIdColumn && isset($assignment[$assignmentIdColumn])): ?>
                                        <?php $assignmentId = (int) ($assignment[$assignmentIdColumn] ?? 0); ?>
                                        <?php if ($assignmentId > 0): ?>
                                            <a class="btn btn-primary" href="create_assignment_print.php?id=<?= urlencode((string) $assignmentId) ?>" target="_blank" rel="noopener noreferrer">
                                                Tutanak
                                            </a>
                                            <?php if ($assignmentStatusColumn && isset($assignment[$assignmentStatusColumn]) && $assignment[$assignmentStatusColumn] === "Zimmetli"): ?>
                                                <a class="btn btn-danger" href="remove_assignment.php?id=<?= urlencode((string) $assignmentId) ?>" onclick="return confirm('Bu zimmet kaydını kaldırmak istediğinize emin misiniz?')">
                                                    Kaldır
                                                </a>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
</html>