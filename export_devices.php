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

        "created_at" => "Eklenme Tarihi",
        "updated_at" => "Güncelleme Tarihi"
    ];

    return $labels[$column] ?? ucwords(str_replace("_", " ", $column));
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

if (!table_exists($pdo, "devices")) {
    die("devices tablosu bulunamadı.");
}

$columns = get_columns($pdo, "devices");

$statusColumn = find_column($columns, ["status", "durum"]);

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
    ["status", "durum"],
    ["notes", "notlar"],
    ["created_at"],
    ["updated_at"]
] as $possibleColumns) {
    $found = find_column($columns, $possibleColumns);

    if ($found && !in_array($found, $displayColumns)) {
        $displayColumns[] = $found;
    }
}

if (empty($displayColumns)) {
    $displayColumns = array_keys($columns);
}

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

$filename = "cihaz_raporu_" . date("Y-m-d_H-i-s") . ".csv";

header("Content-Type: text/csv; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

$output = fopen("php://output", "w");

fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

$headers = [];

foreach ($displayColumns as $column) {
    $headers[] = column_label($column);
}

fputcsv($output, $headers, ";");

foreach ($devices as $device) {
    $row = [];

    foreach ($displayColumns as $column) {
        $value = $device[$column] ?? "";
        $value = show_value($column, $value, $brandMap, $modelMap, $locationMap);
        $row[] = $value;
    }

    fputcsv($output, $row, ";");
}

fclose($output);
exit;