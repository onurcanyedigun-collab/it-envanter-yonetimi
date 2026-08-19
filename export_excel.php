<?php
require_once "auth.php";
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
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $stmt->execute([$table]);
    return $stmt->fetchColumn() > 0;
}

function get_columns_with_types($pdo, $table)
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
    $columns = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $columns[$row["Field"]] = $row["Type"];
    }
    return $columns;
}

function find_column($columns, $possibleNames)
{
    foreach ($possibleNames as $name) {
        if (array_key_exists($name, $columns)) {
            return $name;
        }
    }
    return null;
}

function get_lookup_map($pdo, $possibleTables, $possibleIdColumns, $possibleNameColumns)
{
    foreach ($possibleTables as $table) {
        if (!table_exists($pdo, $table)) {
            continue;
        }
        $columns = get_columns_with_types($pdo, $table);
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

if (!table_exists($pdo, "devices")) {
    die("devices tablosu bulunamadı.");
}

$columns = get_columns_with_types($pdo, "devices");

$displayColumns = [];
$seen = [];

foreach ([
    ["firma_no", "firma", "firma_number"],
    ["hostname", "host_name", "cihaz_adi"],
    ["brand_id", "marka_id", "brand_name", "marka"],
    ["model_id", "model_name", "model"],
    ["serial_no", "seri_no", "serial_number"],
    ["ip_address", "ip", "ip_adresi"],
    ["mac_address", "mac", "mac_adresi"],
    ["location_id", "lokasyon_id", "location_name", "lokasyon"],
    ["device_type", "cihaz_tipi", "type"],
    ["status", "durum"],
	["notes"]

] as $names) {
    foreach ($names as $name) {
        if (array_key_exists($name, $columns) && !in_array($name, $seen)) {
            $displayColumns[] = $name;
            $seen[] = $name;
            break;
        }
    }
}

$brandMap = get_lookup_map($pdo, ["brands", "brand", "markalar", "marka"], ["id", "brand_id", "marka_id"], ["name", "brand_name", "marka_adi", "marka"]);
$modelMap = get_lookup_map($pdo, ["models", "model", "modeller"], ["id", "model_id"], ["name", "model_name", "model_adi", "model"]);
$locationMap = get_lookup_map($pdo, ["locations", "location", "lokasyonlar", "lokasyon"], ["id", "location_id", "lokasyon_id"], ["name", "location_name", "lokasyon_adi", "lokasyon"]);

$stmt = $pdo->query("SELECT * FROM `devices` ORDER BY `id` ASC");
$devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

$labels = [
    "firma_no" => "firma No",
    "hostname" => "Hostname", 
    "brand_id" => "Marka", 
    "model_id" => "Model",
    "serial_no" => "Seri No",
    "ip_address" => "IP Adresi",
    "mac_address" => "MAC Adresi",
    "location_id" => "Lokasyon",
    "device_type" => "Cihaz Tipi", 
    "status" => "Durum",
	"notes" => "Notlar"

	
];

function show_value($column, $value, $brandMap, $modelMap, $locationMap)
{
    if (($column === "brand_id" || $column === "marka_id") && isset($brandMap[$value])) return $brandMap[$value];
    if ($column === "model_id" && isset($modelMap[$value])) return $modelMap[$value];
    if (($column === "location_id" || $column === "lokasyon_id") && isset($locationMap[$value])) return $locationMap[$value];
    return $value;
}

header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="cihaz_listesi.xls"');

echo "\xEF\xBB\xBF";
echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
echo '<head><meta charset="UTF-8"><!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Sayfa1</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]--></head>';
echo '<body>';
echo '<table border="1">';
echo '<thead><tr style="background-color:#f2f2f2;font-weight:bold;">';
foreach ($displayColumns as $column) {
    $label = $labels[$column] ?? ucwords(str_replace("_", " ", $column));
    echo '<th>' . htmlspecialchars($label) . '</th>';
}
echo '</tr></thead><tbody>';

foreach ($devices as $device) {
    echo '<tr>';
    foreach ($displayColumns as $column) {
        $value = $device[$column] ?? "";
        $value = show_value($column, $value, $brandMap, $modelMap, $locationMap);
        echo '<td>' . htmlspecialchars($value !== "" ? $value : "-") . '</td>';
    }
    echo '</tr>';
}

echo '</tbody></table>';
echo '</body></html>';
