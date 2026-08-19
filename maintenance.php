<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "config.php";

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

function column_label($column)
{
    $labels = [
        "id" => "ID",
        "maintenance_id" => "ID",
        "bakim_id" => "ID",

        "device_id" => "Cihaz",
        "cihaz_id" => "Cihaz",

        "firma_no" => "firma No",
        "hostname" => "Hostname",
        "serial_no" => "Seri No",
        "ip_address" => "IP",
        "mac_address" => "MAC",

        "sent_date" => "Gönderim Tarihi",
        "send_date" => "Gönderim Tarihi",
        "maintenance_date" => "Bakım Tarihi",
        "bakim_tarihi" => "Bakım Tarihi",

        "completed_date" => "Tamamlanma Tarihi",
        "complete_date" => "Tamamlanma Tarihi",
        "return_date" => "Dönüş Tarihi",

        "company" => "Firma",
        "firma" => "Firma",

        "problem" => "Problem",
        "fault" => "Arıza",
        "ariza" => "Arıza",

        "description" => "Açıklama",
        "aciklama" => "Açıklama",

        "status" => "Durum",
        "durum" => "Durum",

        "notes" => "Notlar",
        "notlar" => "Notlar",

        "created_at" => "Oluşturma Tarihi",
        "updated_at" => "Güncelleme Tarihi"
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

    return '<a href="maintenance.php?' . htmlspecialchars($query) . '" style="color:#111827;text-decoration:none;">' .
        htmlspecialchars($label . $arrow) .
        '</a>';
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
$deviceColumns = table_exists($pdo, "devices") ? get_columns($pdo, "devices") : [];

$maintenanceIdColumn = find_column($maintenanceColumns, ["id", "maintenance_id", "bakim_id"]);
$maintenanceDeviceColumn = find_column($maintenanceColumns, ["device_id", "cihaz_id"]);

$deviceIdColumn = find_column($deviceColumns, ["id", "device_id", "cihaz_id"]);
$firmaColumn = find_column($deviceColumns, ["firma_no", "firma", "firma_number"]);
$hostnameColumn = find_column($deviceColumns, ["hostname", "host_name", "cihaz_adi"]);
$serialColumn = find_column($deviceColumns, ["serial_no", "seri_no", "serial_number"]);
$ipColumn = find_column($deviceColumns, ["ip_address", "ip", "ip_adresi"]);
$macColumn = find_column($deviceColumns, ["mac_address", "mac", "mac_adresi"]);

$search = trim($_GET["search"] ?? "");
$sort = $_GET["sort"] ?? "";
$order = strtolower($_GET["order"] ?? "desc");
$tab = $_GET["tab"] ?? "aktif";

if (!in_array($order, ["asc", "desc"])) {
    $order = "desc";
}

$selectParts = ["m.*"];

if ($maintenanceDeviceColumn && $deviceIdColumn) {
    if ($firmaColumn) {
        $selectParts[] = "d.`$firmaColumn` AS firma_no";
    }

    if ($hostnameColumn) {
        $selectParts[] = "d.`$hostnameColumn` AS hostname";
    }

    if ($serialColumn) {
        $selectParts[] = "d.`$serialColumn` AS serial_no";
    }

    if ($ipColumn) {
        $selectParts[] = "d.`$ipColumn` AS ip_address";
    }

    if ($macColumn) {
        $selectParts[] = "d.`$macColumn` AS mac_address";
    }
}

// Bakım tablosundaki durum kolonunu bul
$maintenanceStatusColumn = find_column($maintenanceColumns, ["status", "durum"]);

// WHERE koşullarını oluştur
$whereClauses = [];
$whereParams = [];

// Sekmeye göre durum filtresi
if ($maintenanceStatusColumn) {
    if ($tab === "gecmis") {
        $whereClauses[] = "m.`$maintenanceStatusColumn` = 'Tamamlandı'";
    } else {
        $whereClauses[] = "m.`$maintenanceStatusColumn` = 'Gönderildi'";
    }
}

// Arama filtresi
$searchParts = [];

foreach ($maintenanceColumns as $column => $type) {
    $typeLower = strtolower($type);

    if (
        strpos($typeLower, "char") !== false ||
        strpos($typeLower, "text") !== false ||
        strpos($typeLower, "varchar") !== false ||
        strpos($typeLower, "enum") !== false ||
        strpos($typeLower, "date") !== false
    ) {
        $searchParts[] = "m.`$column` LIKE ?";
        $whereParams[] = "%" . $search . "%";
    }
}

if ($maintenanceDeviceColumn && $deviceIdColumn) {
    foreach ([$firmaColumn, $hostnameColumn, $serialColumn, $ipColumn, $macColumn] as $deviceCol) {
        if ($deviceCol) {
            $searchParts[] = "d.`$deviceCol` LIKE ?";
            $whereParams[] = "%" . $search . "%";
        }
    }
}

if ($search !== "" && !empty($searchParts)) {
    $whereClauses[] = "(" . implode(" OR ", $searchParts) . ")";
}

$whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";
$params = ($search !== "" && !empty($searchParts)) ? $whereParams : [];

$joinedColumns = array_merge(
    array_keys($maintenanceColumns),
    ["firma_no", "hostname", "serial_no", "ip_address", "mac_address"]
);

if ($sort === "" || !in_array($sort, $joinedColumns)) {
    $sort = find_column($maintenanceColumns, [
        "sent_date",
        "send_date",
        "maintenance_date",
        "bakim_tarihi",
        "created_at",
        "id"
    ]) ?? array_key_first($maintenanceColumns);
}

if (array_key_exists($sort, $maintenanceColumns)) {
    $orderSql = "m.`$sort` $order";
} else {
    $orderSql = "`$sort` $order";
}

$sql = "SELECT " . implode(", ", $selectParts) . " FROM `$maintenanceTable` m ";

if ($maintenanceDeviceColumn && $deviceIdColumn) {
    $sql .= "LEFT JOIN devices d ON m.`$maintenanceDeviceColumn` = d.`$deviceIdColumn` ";
}

$sql .= "$whereSql ORDER BY $orderSql";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$maintenanceRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$displayColumns = [];

foreach (["firma_no", "hostname", "serial_no", "ip_address", "mac_address"] as $extraCol) {
    if (!empty($maintenanceRows) && array_key_exists($extraCol, $maintenanceRows[0])) {
        $displayColumns[] = $extraCol;
    }
}

foreach ($maintenanceColumns as $column => $type) {
    if ($column === $maintenanceIdColumn || $column === $maintenanceDeviceColumn) {
        continue;
    }

    $displayColumns[] = $column;
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Bakım</title>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">Bakım</h1>

        <?php if (isset($_SESSION["success"])): ?>
            <div class="alert-success"><?= htmlspecialchars($_SESSION["success"]) ?></div>
            <?php unset($_SESSION["success"]); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION["error"])): ?>
            <div class="alert-error"><?= htmlspecialchars($_SESSION["error"]) ?></div>
            <?php unset($_SESSION["error"]); ?>
        <?php endif; ?>

        <div class="tab-nav" style="margin-bottom:15px; display:flex; gap:0; border-bottom:2px solid #ddd;">
            <a href="maintenance.php?tab=aktif" class="tab-link" style="padding:10px 20px; text-decoration:none; color:#333; border-bottom:2px solid <?= $tab === 'aktif' ? '#4CAF50' : 'transparent' ?>; font-weight:<?= $tab === 'aktif' ? 'bold' : 'normal' ?>; margin-bottom:-2px;">
                Aktif Bakımlar
            </a>
            <a href="maintenance.php?tab=gecmis" class="tab-link" style="padding:10px 20px; text-decoration:none; color:#333; border-bottom:2px solid <?= $tab === 'gecmis' ? '#4CAF50' : 'transparent' ?>; font-weight:<?= $tab === 'gecmis' ? 'bold' : 'normal' ?>; margin-bottom:-2px;">
                Geçmiş Bakımlar
            </a>
        </div>

        <div class="card">
            <form method="get" action="maintenance.php" style="display:flex; gap:10px; align-items:end;">
                <div style="flex:1;">
                    <label>Arama</label>
                    <input 
                        type="text" 
                        name="search" 
                        placeholder="Cihaz, firma, arıza, durum, IP, MAC ara..." 
                        value="<?= htmlspecialchars($search) ?>"
                    >
                </div>

                <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
                <input type="hidden" name="order" value="<?= htmlspecialchars($order) ?>">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">

                <button type="submit" class="btn btn-primary">Ara</button>
                <a href="maintenance.php?tab=<?= htmlspecialchars($tab) ?>" class="btn btn-secondary">Temizle</a>
                <?php if ($tab !== "gecmis"): ?>
                    <a href="send_maintenance.php" class="btn btn-success">Bakıma Gönder</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="card">
            <p><strong>Toplam kayıt:</strong> <?= count($maintenanceRows) ?></p>

            <?php if (empty($maintenanceRows)): ?>
                <p>Bakım kaydı bulunamadı.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <?php foreach ($displayColumns as $column): ?>
                                <th>
                                    <?= sort_link(column_label($column), $column, $sort, $order, $search, $tab) ?>
                                </th>
                            <?php endforeach; ?>

                            <?php if ($tab !== "gecmis"): ?>
                                <th>İşlem</th>
                            <?php endif; ?>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($maintenanceRows as $row): ?>
                            <tr>
                                <?php foreach ($displayColumns as $column): ?>
                                    <td>
                                        <?php
                                        $val = $row[$column] ?? "";
                                        if ($val !== "" && in_array($column, ["created_at", "updated_at", "created_date", "updated_date"])) {
                                            $ts = strtotime($val);
                                            if ($ts) $val = date("d.m.Y H:i", $ts);
                                        }
                                        ?>
                                        <?= htmlspecialchars($val !== "" ? $val : "-") ?>
                                    </td>
                                <?php endforeach; ?>

                                <?php if ($tab !== "gecmis"): ?>
                                    <td>
                                        <?php if ($maintenanceIdColumn && isset($row[$maintenanceIdColumn])): ?>
                                            <a class="btn btn-success" href="complete_maintenance.php?id=<?= urlencode($row[$maintenanceIdColumn]) ?>">
                                                Tamamla
                                            </a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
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