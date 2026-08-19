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
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM information_schema.TABLES 
        WHERE TABLE_SCHEMA = DATABASE() 
        AND TABLE_NAME = ?
    ");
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

function add_display_column(&$displayColumns, $columns, $possibleNames)
{
    foreach ($possibleNames as $name) {
        if (array_key_exists($name, $columns) && !in_array($name, $displayColumns)) {
            $displayColumns[] = $name;
            return;
        }
    }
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
        "ip_address" => "IP Adresi",
        "ip" => "IP Adresi",
        "ip_adresi" => "IP Adresi",
        "mac_address" => "MAC Adresi",
        "mac" => "MAC Adresi",
        "mac_adresi" => "MAC Adresi",
        "location_id" => "Lokasyon",
        "lokasyon_id" => "Lokasyon",
        "device_type" => "Cihaz Tipi",
        "cihaz_tipi" => "Cihaz Tipi",
        "type" => "Cihaz Tipi",
        "status" => "Durum",
        "durum" => "Durum",
        "notes" => "Notlar",
        "notlar" => "Notlar",
        "note" => "Notlar",
        "aciklama" => "Açıklama",
        "created_at" => "Eklenme Tarihi",
        "updated_at" => "Son Güncelleme"
    ];

    return $labels[$column] ?? ucwords(str_replace("_", " ", $column));
}

function sort_link($label, $column, $currentSort, $currentOrder, $search)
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
        "order" => $nextOrder
    ]);

    return '<a href="devices.php?' . htmlspecialchars($query) . '" style="color: inherit; text-decoration: none;">' .
        htmlspecialchars($label . $arrow) .
        '</a>';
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

$columns = get_columns_with_types($pdo, "devices");

$idColumn = find_column($columns, ["id", "device_id", "cihaz_id"]);
$ipColumn = find_column($columns, ["ip_address", "ip", "ip_adresi"]);

$displayColumns = [];

add_display_column($displayColumns, $columns, ["firma_no", "firma", "firma_number"]);
add_display_column($displayColumns, $columns, ["hostname", "host_name", "cihaz_adi"]);
add_display_column($displayColumns, $columns, ["brand_id", "marka_id", "brand_name", "marka"]);
add_display_column($displayColumns, $columns, ["model_id", "model_name", "model"]);
add_display_column($displayColumns, $columns, ["serial_no", "seri_no", "serial_number"]);
add_display_column($displayColumns, $columns, ["ip_address", "ip", "ip_adresi"]);
add_display_column($displayColumns, $columns, ["mac_address", "mac", "mac_adresi"]);
add_display_column($displayColumns, $columns, ["location_id", "lokasyon_id", "location_name", "lokasyon"]);
add_display_column($displayColumns, $columns, ["device_type", "cihaz_tipi", "type"]);
add_display_column($displayColumns, $columns, ["status", "durum"]);
add_display_column($displayColumns, $columns, ["notes", "notlar", "note", "aciklama"]);
add_display_column($displayColumns, $columns, ["updated_at", "updated_date"]);

if (empty($displayColumns)) {
    $displayColumns = array_slice(array_keys($columns), 0, 8);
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

$search = trim($_GET["search"] ?? "");
$sort = $_GET["sort"] ?? "";
$order = strtolower($_GET["order"] ?? "asc");

if (!in_array($order, ["asc", "desc"])) {
    $order = "asc";
}

if ($sort === "" || !array_key_exists($sort, $columns)) {
    $sort = find_column($columns, ["firma_no", "firma", "hostname", "id"]) ?? array_key_first($columns);
}

$searchableColumns = [];

foreach ($columns as $column => $type) {
    $typeLower = strtolower($type);

    if (
        strpos($typeLower, "char") !== false ||
        strpos($typeLower, "text") !== false ||
        strpos($typeLower, "varchar") !== false ||
        strpos($typeLower, "enum") !== false
    ) {
        $searchableColumns[] = $column;
    }
}

$whereSql = "";
$params = [];

if ($search !== "" && !empty($searchableColumns)) {
    $whereParts = [];

    foreach ($searchableColumns as $column) {
        $whereParts[] = "`$column` LIKE ?";
        $params[] = "%" . $search . "%";
    }

    $whereSql = "WHERE " . implode(" OR ", $whereParts);
}

$sql = "SELECT devices.*, brands.name AS brand_name, models.name AS model_name, locations.name AS location_name 
        FROM `devices` 
        LEFT JOIN brands ON devices.brand_id = brands.id 
        LEFT JOIN models ON devices.model_id = models.id 
        LEFT JOIN locations ON devices.location_id = locations.id 
        $whereSql 
        ORDER BY `$sort` $order";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Cihaz Listesi</title>
    <style>
        #deviceTable th {
            min-width: 100px;
            vertical-align: top;
            padding: 12px 10px;
            background: #f8fafc;
            border-bottom: 2px solid #e5e7eb;
            text-align: left;
        }

        #deviceTable .column-filter {
            width: 100% !important;
            box-sizing: border-box;
            padding: 6px 8px;
            font-size: 12px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            background: #ffffff;
            outline: none;
            font-weight: normal;
        }

        #deviceTable .column-filter:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.1);
        }

        #columnMenuContent input[type="checkbox"] {
            width: auto !important;
            display: inline-block !important;
            margin-right: 6px;
        }
    </style>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">Cihaz Listesi</h1>

        <?php if (isset($_GET["added"]) && $_GET["added"] === "success"): ?>
            <div class="alert-success">Cihaz başarıyla eklendi.</div>
        <?php endif; ?>

        <?php if (isset($_GET["updated"]) && $_GET["updated"] === "success"): ?>
            <div class="alert-success">Cihaz başarıyla güncellendi.</div>
        <?php endif; ?>

        <?php if (isset($_GET["deleted"]) && $_GET["deleted"] === "success"): ?>
            <div class="alert-success">Cihaz başarıyla silindi.</div>
        <?php endif; ?>

        <?php if (isset($_GET["dhcp_import"]) && $_GET["dhcp_import"] === "success"): ?>
            <div class="alert-success">DHCP cihazı başarıyla envantere aktarıldı.</div>
        <?php endif; ?>

        <?php if (isset($_GET["error"])): ?>
            <div class="alert-error">
                İşlem sırasında hata oluştu: <?= htmlspecialchars($_GET["error"]) ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION["success"])): ?>
            <div class="alert-success"><?= htmlspecialchars($_SESSION["success"]) ?></div>
            <?php unset($_SESSION["success"]); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION["error"])): ?>
            <div class="alert-error"><?= htmlspecialchars($_SESSION["error"]) ?></div>
            <?php unset($_SESSION["error"]); ?>
        <?php endif; ?>

        <div class="card"   style="width:40%;" >
            <form method="get" action="devices.php" style="display:flex; gap:10px; align-items:end; flex-wrap:wrap;">
                <div style="flex:1; min-width:250px;">
                    <label>Arama</label>
                    <input 
                        type="text" 
                        name="search" 
                        placeholder="firma No, hostname, seri no, IP, MAC, durum ara..." 
                        value="<?= htmlspecialchars($search) ?>"
                    >
                </div>

                <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
                <input type="hidden" name="order" value="<?= htmlspecialchars($order) ?>">

                <button type="submit" class="btn btn-primary">Ara</button>
                <a href="devices.php" class="btn btn-secondary">Temizle</a>
                <a href="add_device.php" class="btn btn-success">Yeni Cihaz</a>
            </form>
        </div>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:15px;">
                <!-- BURASI GÜNCELLENDİ: Dinamik sayaç için id eklendi -->
                <p style="margin:0">
                    <strong>Toplam kayıt:</strong> <span id="totalRecordCount"><?= count($devices) ?></span>
                </p>
                
                <!-- SÜTUN GÖSTER / GİZLE MENÜSÜ -->
                <div class="column-toggle-dropdown" style="position:relative; display:inline-block;">
                    <button type="button" class="btn btn-secondary" onclick="toggleColumnMenu()">Sütunları Göster / Gizle ▼</button>
                    <div id="columnMenuContent" style="display:none; position:absolute; right:0; background:#fff; border:1px solid #ccc; padding:10px; border-radius:6px; box-shadow:0 4px 12px rgba(0,0,0,0.15); z-index:100; min-width:180px;">
                        <p style="margin:0 0 8px 0; font-size:12px; font-weight:bold; color:#555;">Gösterilecek Sütunlar:</p>
                        <?php foreach ($displayColumns as $index => $column): ?>
                            <label style="display:block; font-size:13px; margin-bottom:5px; cursor:pointer;">
                                <input type="checkbox" class="col-checkbox" data-col-index="<?= $index ?>" value="<?= $column ?>" onchange="toggleColumn(<?= $index ?>, this.checked)"> 
                                <?= htmlspecialchars(column_label($column)) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <a href="export_excel.php" class="btn btn-success">Excel'e Aktar</a>
            </div>

            <?php if (empty($devices)): ?>
                <p>Kayıt bulunamadı.</p>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table id="deviceTable" style="width:100%; border-collapse:collapse;">
                        <thead>
                            <tr>
                                <?php foreach ($displayColumns as $index => $column): ?>
                                    <th data-col-index="<?= $index ?>">
                                        <div style="margin-bottom: 6px; font-weight: 600;">
                                            <?= sort_link(column_label($column), $column, $sort, $order, $search) ?>
                                        </div>
                                        <div>
                                            <input 
                                                type="text" 
                                                class="column-filter" 
                                                data-col-index="<?= $index ?>" 
                                                placeholder="Filtrele..." 
                                                onkeyup="filterTable()"
                                            >
                                        </div>
                                    </th>
                                <?php endforeach; ?>
                                <th style="min-width: 180px;">İşlem</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($devices as $device): ?>
                                <tr>
                                    <?php foreach ($displayColumns as $index => $column): ?>
                                        <?php
                                        $value = $device[$column] ?? "";
                                        $value = show_value($column, $value, $brandMap, $modelMap, $locationMap);
                                        if ($value !== "" && in_array($column, ["created_at", "updated_at", "created_date", "updated_date"])) {
                                            $ts = strtotime($value);
                                            if ($ts) $value = date("d.m.Y H:i", $ts);
                                        }
                                        ?>
                                        <td data-col-index="<?= $index ?>" style="padding: 10px; border-bottom: 1px solid #e5e7eb;"><?= htmlspecialchars($value !== "" ? $value : "-") ?></td>
                                    <?php endforeach; ?>

                                    <td style="padding: 10px; border-bottom: 1px solid #e5e7eb; white-space: nowrap;">
                                        <?php if ($idColumn && isset($device[$idColumn])): ?>
                                            <a class="btn btn-primary" href="edit_device.php?id=<?= urlencode($device[$idColumn]) ?>">
                                                Düzenle
                                            </a>

                                            <button type="button" class="btn btn-info" onclick="openMaintenanceModal(<?= (int)$device[$idColumn] ?>)">
                                                Bakım
                                            </button>

                                            <a class="btn btn-warning" href="assign_device.php?device_id=<?= urlencode($device[$idColumn]) ?>">
                                                Zimmet
                                            </a>

                                            <?php if ($ipColumn && !empty($device[$ipColumn])): ?>
                                                <a class="btn btn-success" href="connect_vnc.php?id=<?= urlencode($device[$idColumn]) ?>">
                                                    VNC
                                                </a>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-secondary" disabled>
                                                    IP Yok
                                                </button>
                                            <?php endif; ?>

                                            <a 
                                                class="btn btn-danger" 
                                                href="delete_device.php?id=<?= urlencode($device[$idColumn]) ?>" 
                                                onclick="return confirm('Bu cihazı silmek istediğine emin misin?')"
                                            >
                                                Sil
                                            </a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal: Bakıma Gönder -->
<div id="maintenanceModal" class="modal" style="display:none;">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Bakıma Gönder</h2>
            <span class="close" onclick="closeMaintenanceModal()">&times;</span>
        </div>
        <div class="modal-body">
            <form id="maintenanceForm" method="POST" action="send_to_maintenance.php">
                <input type="hidden" name="device_id" id="maintenanceDeviceId">
                <p>Seçili cihazı bakıma göndermek istediğinize emin misiniz?</p>
                <div class="form-group">
                    <label for="maintenanceNotes">Bakım Notları (Opsiyonel):</label>
                    <textarea id="maintenanceNotes" name="notes" placeholder="Bakım ile ilgili notlar..." style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px; font-family:Arial; font-size:14px;"></textarea>
                </div>
            </form>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeMaintenanceModal()">İptal</button>
            <button type="button" class="btn btn-primary" onclick="submitMaintenanceForm()">Bakıma Gönder</button>
        </div>
    </div>
</div>

<style>
.modal {
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.4);
}

.modal-content {
    background-color: #fefefe;
    margin: 10% auto;
    padding: 0;
    border: 1px solid #888;
    border-radius: 8px;
    width: 90%;
    max-width: 500px;
    box-shadow: 0 4px 8px 0 rgba(0, 0, 0, 0.2);
}

.modal-header {
    padding: 20px;
    border-bottom: 1px solid #ddd;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.modal-header h2 {
    margin: 0;
    font-size: 20px;
}

.close {
    color: #aaa;
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
}

.close:hover {
    color: #000;
}

.modal-body {
    padding: 20px;
}

.modal-footer {
    padding: 20px;
    border-top: 1px solid #ddd;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}

.modal-body .form-group {
    margin-bottom: 15px;
}

.modal-body .form-group label {
    display: block;
    margin-bottom: 5px;
    font-weight: bold;
}
</style>

<script>
const defaultHiddenColumns = ["serial_no", "seri_no", "serial_number", "mac_address", "mac", "mac_adresi", "updated_at", "updated_date"];

function toggleColumnMenu() {
    const menu = document.getElementById('columnMenuContent');
    menu.style.display = menu.style.display === 'block' ? 'none' : 'block';
}

window.addEventListener('click', function(event) {
    const dropdown = document.querySelector('.column-toggle-dropdown');
    if (dropdown && !dropdown.contains(event.target)) {
        document.getElementById('columnMenuContent').style.display = 'none';
    }
});

function applyColumnVisibility(colIndex, isVisible) {
    const table = document.getElementById('deviceTable');
    if (!table) return;
    
    const cells = table.querySelectorAll(`[data-col-index="${colIndex}"]`);
    cells.forEach(cell => {
        cell.style.display = isVisible ? '' : 'none';
    });
}

function toggleColumn(colIndex, isVisible) {
    applyColumnVisibility(colIndex, isVisible);
    
    const checkboxes = document.querySelectorAll('.col-checkbox');
    let state = {};
    checkboxes.forEach(cb => {
        state[cb.getAttribute('data-col-index')] = cb.checked;
    });
    localStorage.setItem('it_envanter_column_states', JSON.stringify(state));
}

// Filtreleme yapıldığında hem satırları gizler hem de kalan kayıt sayısını günceller
function filterTable() {
    const table = document.getElementById('deviceTable');
    if (!table) return;
    
    const tbody = table.querySelector('tbody');
    const rows = tbody.querySelectorAll('tr');
    const filters = document.querySelectorAll('.column-filter');
    let visibleCount = 0;
    
    rows.forEach(row => {
        let showRow = true;
        
        filters.forEach(filter => {
            const colIndex = filter.getAttribute('data-col-index');
            const query = filter.value.toLowerCase().trim();
            
            if (query !== "") {
                const cell = row.querySelector(`td[data-col-index="${colIndex}"]`);
                if (cell) {
                    const cellText = cell.textContent.toLowerCase();
                    if (!cellText.includes(query)) {
                        showRow = false;
                    }
                }
            }
        });
        
        row.style.display = showRow ? '' : 'none';
        if (showRow) {
            visibleCount++;
        }
    });

    // Ekranda görünen kayıt sayısını anlık olarak güncelle
    const countSpan = document.getElementById('totalRecordCount');
    if (countSpan) {
        countSpan.textContent = visibleCount;
    }
}

document.addEventListener("DOMContentLoaded", function() {
    const checkboxes = document.querySelectorAll('.col-checkbox');
    const savedState = localStorage.getItem('it_envanter_column_states');
    
    checkboxes.forEach(cb => {
        const colIndex = cb.getAttribute('data-col-index');
        const colName = cb.value;
        let isChecked = true;

        if (savedState) {
            let state = JSON.parse(savedState);
            if (state[colIndex] !== undefined) {
                isChecked = state[colIndex];
            }
        } else {
            if (defaultHiddenColumns.includes(colName)) {
                isChecked = false;
            }
        }

        cb.checked = isChecked;
        applyColumnVisibility(colIndex, isChecked);
    });
});

function openMaintenanceModal(deviceId) {
    document.getElementById('maintenanceDeviceId').value = deviceId;
    document.getElementById('maintenanceNotes').value = '';
    document.getElementById('maintenanceModal').style.display = 'block';
}

function closeMaintenanceModal() {
    document.getElementById('maintenanceModal').style.display = 'none';
}

function submitMaintenanceForm() {
    const form = document.getElementById('maintenanceForm');
    if (confirm('Bu cihazı bakıma göndermek istediğinize emin misiniz?')) {
        form.submit();
    }
}

window.onclick = function(event) {
    const modal = document.getElementById('maintenanceModal');
    if (event.target === modal) {
        modal.style.display = 'none';
    }
}
</script>

</body>
</html>