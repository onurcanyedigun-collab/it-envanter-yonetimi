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
        "device_id" => "ID",

        "firma_no" => "firma No",
        "firma" => "firma No",
        "firma_number" => "firma No",

        "hostname" => "Hostname",
        "host_name" => "Hostname",
        "cihaz_adi" => "Cihaz Adı",

        "brand_id" => "Marka",
        "marka_id" => "Marka",

        "model_id" => "Model",

        "serial_no" => "Seri No",
        "seri_no" => "Seri No",
        "serial_number" => "Seri No",

        "ip_address" => "IP",
        "ip" => "IP",
        "ip_adresi" => "IP",

        "mac_address" => "MAC",
        "mac" => "MAC",
        "mac_adresi" => "MAC",

        "location_id" => "Lokasyon",
        "lokasyon_id" => "Lokasyon",

        "status" => "Durum",
        "durum" => "Durum",

        "notes" => "Notlar",
        "notlar" => "Notlar",
        "aciklama" => "Notlar",

        "created_at" => "Eklenme Tarihi",
        "updated_at" => "Güncelleme Tarihi"
    ];

    return $labels[$column] ?? ucwords(str_replace("_", " ", $column));
}

function sort_link($label, $column, $currentSort, $currentOrder, $search, $statusFilter)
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
        "status" => $statusFilter,
        "sort" => $column,
        "order" => $nextOrder
    ]);

    return '<a href="reports.php?' . htmlspecialchars($query) . '" style="color:#111827;text-decoration:none;">' .
        htmlspecialchars($label . $arrow) .
        '</a>';
}

function get_lookup_map($pdo, $possibleTables, $possibleIdColumns, $possibleNameColumns)
{
    foreach ($possibleTables as $table) {
        if (!table_exists($pdo, $table)) {
            continue;
        }

        $columns = get_columns($pdo, $table);

        $idColumn = find_column($columns, $possibleIdColumns);
        $nameColumn = find_column($columns, $possibleNameColumns);

        if ($idColumn && $nameColumn) {
            $stmt = $pdo->query("SELECT `$idColumn` AS id, `$nameColumn` AS name FROM `$table`");
            $map = [];

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $map[$row["id"]] = $row["name"];
            }

            return $map;
        }
    }

    return [];
}

function show_value($column, $value, $brandMap, $modelMap, $locationMap)
{
    if (($column === "brand_id" || $column === "marka_id") && isset($brandMap[$value])) {
        return $brandMap[$value];
    }

    if ($column === "model_id" && isset($modelMap[$value])) {
        return $modelMap[$value];
    }

    if (($column === "location_id" || $column === "lokasyon_id") && isset($locationMap[$value])) {
        return $locationMap[$value];
    }

    return $value;
}

function count_table($pdo, $table)
{
    if (!table_exists($pdo, $table)) {
        return 0;
    }

    return (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
}

if (!table_exists($pdo, "devices")) {
    die("devices tablosu bulunamadı.");
}

$columns = get_columns($pdo, "devices");

$idColumn = find_column($columns, ["id", "device_id", "cihaz_id"]);
$statusColumn = find_column($columns, ["status", "durum"]);

$brandMap = get_lookup_map(
    $pdo,
    ["brands", "brand", "markalar", "marka"],
    ["id", "brand_id", "marka_id"],
    ["name", "brand_name", "marka_adi", "marka"]
);

$modelMap = get_lookup_map(
    $pdo,
    ["models", "model", "modeller"],
    ["id", "model_id"],
    ["name", "model_name", "model_adi", "model"]
);

$locationMap = get_lookup_map(
    $pdo,
    ["locations", "location", "lokasyonlar", "lokasyon"],
    ["id", "location_id", "lokasyon_id"],
    ["name", "location_name", "lokasyon_adi", "lokasyon"]
);

$search = trim($_GET["search"] ?? "");
$statusFilter = trim($_GET["status"] ?? "");
$sort = $_GET["sort"] ?? "";
$order = strtolower($_GET["order"] ?? "asc");

if (!in_array($order, ["asc", "desc"])) {
    $order = "asc";
}

if ($sort === "" || !array_key_exists($sort, $columns)) {
    $sort = find_column($columns, ["firma_no", "firma", "hostname", "id"]) ?? array_key_first($columns);
}

$displayColumns = [];

foreach ([
    ["firma_no", "firma", "firma_number"],
    ["hostname", "host_name", "cihaz_adi"],
    ["brand_id", "marka_id"],
    ["model_id"],
    ["serial_no", "seri_no", "serial_number"],
    ["ip_address", "ip", "ip_adresi"],
    ["mac_address", "mac", "mac_adresi"],
    ["location_id", "lokasyon_id"],
    ["notes", "notlar", "aciklama"],
    ["status", "durum"]
] as $possibleColumns) {
    $found = find_column($columns, $possibleColumns);

    if ($found && !in_array($found, $displayColumns)) {
        $displayColumns[] = $found;
    }
}

if (empty($displayColumns)) {
    $displayColumns = array_slice(array_keys($columns), 0, 8);
}

$searchParts = [];
$params = [];

foreach ($columns as $column => $type) {
    $typeLower = strtolower($type);

    if (
        strpos($typeLower, "char") !== false ||
        strpos($typeLower, "text") !== false ||
        strpos($typeLower, "varchar") !== false ||
        strpos($typeLower, "enum") !== false
    ) {
        $searchParts[] = "`$column` LIKE ?";
        $params[] = "%" . $search . "%";
    }
}

$whereParts = [];

if ($search !== "" && !empty($searchParts)) {
    $whereParts[] = "(" . implode(" OR ", $searchParts) . ")";
} else {
    $params = [];
}

if ($statusColumn && $statusFilter !== "") {
    $whereParts[] = "`$statusColumn` = ?";
    $params[] = $statusFilter;
}

$whereSql = "";

if (!empty($whereParts)) {
    $whereSql = "WHERE " . implode(" AND ", $whereParts);
}

$sql = "SELECT * FROM `devices` $whereSql ORDER BY `$sort` $order";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalDevices = count_table($pdo, "devices");
$totalAssignments = count_table($pdo, "assignments");
$totalMaintenance = count_table($pdo, "maintenance");

$statusCounts = [
    "Boşta" => 0,
    "Aktif" => 0,
    "Bakımda" => 0,
    "Arızalı" => 0,
    "Hurda" => 0
];

if ($statusColumn) {
    $stmt = $pdo->query("SELECT `$statusColumn` AS status_name, COUNT(*) AS total FROM `devices` GROUP BY `$statusColumn`");

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $statusCounts[$row["status_name"]] = (int) $row["total"];
    }
}

$exportQuery = http_build_query([
    "search" => $search,
    "status" => $statusFilter,
    "sort" => $sort,
    "order" => $order
]);
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Raporlar</title>

    <style>
        .report-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .report-box {
            background: white;
            padding: 18px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .report-box h3 {
            margin: 0;
            color: #374151;
            font-size: 15px;
        }

        .report-box p {
            font-size: 28px;
            font-weight: bold;
            margin: 10px 0 0 0;
            color: #111827;
        }
    </style>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">Raporlar</h1>

        <div class="report-grid">
            <div class="report-box">
                <h3>Toplam Cihaz</h3>
                <p><?= $totalDevices ?></p>
            </div>

            <div class="report-box">
                <h3>Aktif</h3>
                <p><?= $statusCounts["Aktif"] ?? 0 ?></p>
            </div>

            <div class="report-box">
                <h3>Boşta</h3>
                <p><?= $statusCounts["Boşta"] ?? 0 ?></p>
            </div>

            <div class="report-box">
                <h3>Bakımda</h3>
                <p><?= $statusCounts["Bakımda"] ?? 0 ?></p>
            </div>

            <div class="report-box">
                <h3>Arızalı</h3>
                <p><?= $statusCounts["Arızalı"] ?? 0 ?></p>
            </div>

            <div class="report-box">
                <h3>Hurda</h3>
                <p><?= $statusCounts["Hurda"] ?? 0 ?></p>
            </div>

            <div class="report-box">
                <h3>Zimmet</h3>
                <p><?= $totalAssignments ?></p>
            </div>

            <div class="report-box">
                <h3>Bakım</h3>
                <p><?= $totalMaintenance ?></p>
            </div>
        </div>

        <div class="card">
            <form method="get" action="reports.php" style="display:flex; gap:10px; align-items:end;">
                <div style="flex:1;">
                    <label>Arama</label>
                    <input 
                        type="text" 
                        name="search" 
                        placeholder="firma No, hostname, seri no, IP, MAC ara..." 
                        value="<?= htmlspecialchars($search) ?>"
                    >
                </div>

                <div style="width:220px;">
                    <label>Durum</label>
                    <select name="status">
                        <option value="">Tümü</option>
                        <option value="Boşta" <?= $statusFilter == "Boşta" ? "selected" : "" ?>>Boşta</option>
                        <option value="Aktif" <?= $statusFilter == "Aktif" ? "selected" : "" ?>>Aktif</option>
                        <option value="Bakımda" <?= $statusFilter == "Bakımda" ? "selected" : "" ?>>Bakımda</option>
                        <option value="Arızalı" <?= $statusFilter == "Arızalı" ? "selected" : "" ?>>Arızalı</option>
                        <option value="Hurda" <?= $statusFilter == "Hurda" ? "selected" : "" ?>>Hurda</option>
                    </select>
                </div>

                <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
                <input type="hidden" name="order" value="<?= htmlspecialchars($order) ?>">

                <button type="submit" class="btn btn-primary">Ara</button>
                <a href="reports.php" class="btn btn-secondary">Temizle</a>
                <a href="export_devices.php?<?= htmlspecialchars($exportQuery) ?>" class="btn btn-success">Excel / CSV Aktar</a>
            </form>
        </div>

        <div class="card">
            <h2>Cihaz Raporu</h2>

            <p><strong>Listelenen kayıt:</strong> <?= count($devices) ?></p>

            <?php if (empty($devices)): ?>
                <p>Kayıt bulunamadı.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <?php foreach ($displayColumns as $column): ?>
                                <th>
                                    <?= sort_link(column_label($column), $column, $sort, $order, $search, $statusFilter) ?>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($devices as $device): ?>
                            <tr>
                                <?php foreach ($displayColumns as $column): ?>
                                    <?php
                                    $value = $device[$column] ?? "";
                                    $value = show_value($column, $value, $brandMap, $modelMap, $locationMap);
                                    ?>
                                    <td><?= htmlspecialchars($value !== "" ? $value : "-") ?></td>
                                <?php endforeach; ?>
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