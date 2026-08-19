<?php
require_once "auth.php";
require_once "config.php";
require_once "fortigate_config.php";
require_once "activity_log.php";

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = new PDO(
        "mysql:host=localhost;port=3306;dbname=it_envanter;charset=utf8mb4",
        "root",
        ""
    );
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function fg_config_value($keys, $default = null)
{
    foreach ($keys as $key) {
        if (defined($key)) {
            return constant($key);
        }

        if (isset($GLOBALS[$key])) {
            return $GLOBALS[$key];
        }

        $lower = strtolower($key);
        if (isset($GLOBALS[$lower])) {
            return $GLOBALS[$lower];
        }
    }

    return $default;
}

function create_dhcp_cache_table($pdo)
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS dhcp_devices_cache (
            id INT AUTO_INCREMENT PRIMARY KEY,
            hostname VARCHAR(255) NULL,
            ip_address VARCHAR(100) NULL,
            mac_address VARCHAR(100) NULL,
            raw_data LONGTEXT NULL,
            fetched_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    try {
        $pdo->exec("ALTER TABLE dhcp_devices_cache ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER fetched_at");
    } catch (PDOException $e) {
    }
}

function find_ip_in_text($text)
{
    if (!is_string($text) && !is_numeric($text)) {
        return "";
    }

    $text = (string) $text;

    if (preg_match('/\b(?:\d{1,3}\.){3}\d{1,3}\b/', $text, $match)) {
        return $match[0];
    }

    return "";
}

function find_mac_in_text($text)
{
    if (!is_string($text) && !is_numeric($text)) {
        return "";
    }

    $text = (string) $text;

    if (preg_match('/\b([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})\b/', $text, $match)) {
        return strtoupper(str_replace("-", ":", $match[0]));
    }

    return "";
}

function pick_value($array, $keys)
{
    foreach ($keys as $key) {
        if (isset($array[$key]) && $array[$key] !== "" && !is_array($array[$key])) {
            return trim((string) $array[$key]);
        }
    }

    return "";
}

function is_assoc_array($array)
{
    if (!is_array($array)) {
        return false;
    }

    return array_keys($array) !== range(0, count($array) - 1);
}

function collect_dhcp_leases($data, &$leases)
{
    if (!is_array($data)) {
        return;
    }

    if (is_assoc_array($data)) {
        $hostname = pick_value($data, [
            "hostname",
            "host_name",
            "client_hostname",
            "client_name",
            "name",
            "device",
            "host",
            "fqdn"
        ]);

        $ip = pick_value($data, [
            "ip",
            "ip_address",
            "ipv4",
            "address",
            "client_ip",
            "lease_ip"
        ]);

        $mac = pick_value($data, [
            "mac",
            "mac_address",
            "macaddr",
            "hwaddr",
            "hardware_address",
            "client_mac"
        ]);

        if ($ip === "") {
            foreach ($data as $value) {
                if (!is_array($value)) {
                    $foundIp = find_ip_in_text($value);
                    if ($foundIp !== "") {
                        $ip = $foundIp;
                        break;
                    }
                }
            }
        }

        if ($mac === "") {
            foreach ($data as $value) {
                if (!is_array($value)) {
                    $foundMac = find_mac_in_text($value);
                    if ($foundMac !== "") {
                        $mac = $foundMac;
                        break;
                    }
                }
            }
        }

        if ($ip !== "" || $mac !== "") {
            $leases[] = [
                "hostname" => $hostname,
                "ip_address" => $ip,
                "mac_address" => strtoupper(str_replace("-", ":", $mac)),
                "raw_data" => json_encode($data, JSON_UNESCAPED_UNICODE)
            ];
        }
    }

    foreach ($data as $item) {
        if (is_array($item)) {
            collect_dhcp_leases($item, $leases);
        }
    }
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

function check_inventory_status($pdo, $ip, $mac)
{
    if (!table_exists($pdo, "devices")) {
        return [
            "exists" => false,
            "text" => "Yeni",
            "class" => "btn-secondary"
        ];
    }

    $columns = get_columns($pdo, "devices");

    $ipColumn = find_column($columns, ["ip_address", "ip", "ip_adresi"]);
    $macColumn = find_column($columns, ["mac_address", "mac", "mac_adresi"]);
    $firmaColumn = find_column($columns, ["firma_no", "firma", "firma_number"]);
    $hostnameColumn = find_column($columns, ["hostname", "host_name", "cihaz_adi"]);

    $where = [];
    $params = [];

    if ($macColumn && $mac !== "") {
        $where[] = "`$macColumn` = ?";
        $params[] = $mac;
    }

    if ($ipColumn && $ip !== "") {
        $where[] = "`$ipColumn` = ?";
        $params[] = $ip;
    }

    if (empty($where)) {
        return [
            "exists" => false,
            "text" => "Yeni",
            "class" => "btn-secondary"
        ];
    }

    $sql = "SELECT * FROM `devices` WHERE " . implode(" OR ", $where) . " LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        return [
            "exists" => false,
            "text" => "Yeni",
            "class" => "btn-secondary"
        ];
    }

    $labelParts = [];

    if ($firmaColumn && !empty($device[$firmaColumn])) {
        $labelParts[] = $device[$firmaColumn];
    }

    if ($hostnameColumn && !empty($device[$hostnameColumn])) {
        $labelParts[] = $device[$hostnameColumn];
    }

    return [
        "exists" => true,
        "text" => "Envanterde Var" . (!empty($labelParts) ? " - " . implode(" - ", $labelParts) : ""),
        "class" => "btn-success"
    ];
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

    return '<a href="dhcp_devices.php?' . htmlspecialchars($query) . '">' .
        htmlspecialchars($label . $arrow) .
        '</a>';
}

function fetch_fortigate_dhcp($url, $token, &$http_code, &$error)
{
    $cmd = "curl -k -s -m 20 -w " . escapeshellarg("\nHTTP_CODE:%{http_code}") .
        " -H " . escapeshellarg("Authorization: Bearer " . $token) .
        " " . escapeshellarg($url) . " 2>&1";

    $response = shell_exec($cmd);

    if ($response === null || trim($response) === "") {
        $error = "Terminal curl komutu çalışmadı veya boş cevap döndü.";
        return [];
    }

    if (preg_match("/HTTP_CODE:(\d+)/", $response, $match)) {
        $http_code = $match[1];
    }

    $body = preg_replace("/\nHTTP_CODE:\d+\s*$/", "", $response);
    $json = json_decode($body, true);

    if ($http_code != "200") {
        $error = "FortiGate API HTTP_CODE: " . htmlspecialchars($http_code) . " döndürdü.";
        return [];
    }

    if (!is_array($json)) {
        $error = "FortiGate cevabı JSON olarak okunamadı.";
        return [];
    }

    $leases = [];
    collect_dhcp_leases($json, $leases);

    $unique = [];

    foreach ($leases as $lease) {
        $key = $lease["ip_address"] . "|" . $lease["mac_address"];

        if (!isset($unique[$key])) {
            $unique[$key] = $lease;
        }
    }

    return array_values($unique);
}

function save_dhcp_cache($pdo, $leases)
{
    $pdo->exec("DELETE FROM dhcp_devices_cache");

    $stmt = $pdo->prepare("
        INSERT INTO dhcp_devices_cache 
        (hostname, ip_address, mac_address, raw_data, fetched_at)
        VALUES (?, ?, ?, ?, NOW())
    ");

    foreach ($leases as $lease) {
        $stmt->execute([
            $lease["hostname"],
            $lease["ip_address"],
            $lease["mac_address"],
            $lease["raw_data"]
        ]);
    }
}

create_dhcp_cache_table($pdo);

$fortigate_ip = fg_config_value(["FORTIGATE_IP", "FG_IP", "fortigate_ip"], "192.168.1.254");
$fortigate_port = fg_config_value(["FORTIGATE_PORT", "FG_PORT", "fortigate_port"], "16443");
$fortigate_token = fg_config_value([
    "FORTIGATE_TOKEN",
    "FG_TOKEN",
    "fortigate_token",
    "token",
    "access_token"
], "");

$dhcp_endpoint = fg_config_value([
    "FORTIGATE_DHCP_ENDPOINT",
    "FG_DHCP_ENDPOINT",
    "fortigate_dhcp_endpoint",
    "dhcp_endpoint"
], "/api/v2/monitor/system/dhcp");

if (strpos($dhcp_endpoint, "http://") === 0 || strpos($dhcp_endpoint, "https://") === 0) {
    $url = $dhcp_endpoint;
} else {
    if (substr($dhcp_endpoint, 0, 1) !== "/") {
        $dhcp_endpoint = "/" . $dhcp_endpoint;
    }

    $url = "https://" . $fortigate_ip . ":" . $fortigate_port . $dhcp_endpoint;
}

$error = "";
$success = "";
$http_code = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["fetch_dhcp"])) {
    try {
        if ($fortigate_token === "") {
            throw new Exception("FortiGate token bulunamadı. fortigate_config.php içini kontrol et.");
        }

        $leasesFromFortigate = fetch_fortigate_dhcp($url, $fortigate_token, $http_code, $error);

        if ($error !== "") {
            throw new Exception($error);
        }

        save_dhcp_cache($pdo, $leasesFromFortigate);

        $count = count($leasesFromFortigate);
        $success = "FortiGate DHCP listesi başarıyla çekildi ve MySQL'e yeniden yazıldı. Toplam kayıt: $count";

        logActivity($pdo, "DHCP_FETCH", "FortiGate'den DHCP listesi çekildi. $count cihaz bulundu.");
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$search = trim($_GET["search"] ?? "");
$sort = $_GET["sort"] ?? "ip_address";
$order = strtolower($_GET["order"] ?? "asc");

if (!in_array($sort, ["hostname", "ip_address", "mac_address", "fetched_at"])) {
    $sort = "ip_address";
}

if (!in_array($order, ["asc", "desc"])) {
    $order = "asc";
}

$whereSql = "";
$params = [];

if ($search !== "") {
    $whereSql = "
        WHERE hostname LIKE ?
        OR ip_address LIKE ?
        OR mac_address LIKE ?
    ";

    $params = [
        "%" . $search . "%",
        "%" . $search . "%",
        "%" . $search . "%"
    ];
}

$sql = "SELECT * FROM dhcp_devices_cache $whereSql ORDER BY `$sort` $order";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$leases = $stmt->fetchAll(PDO::FETCH_ASSOC);

$lastFetched = "-";
$stmt = $pdo->query("SELECT MAX(fetched_at) FROM dhcp_devices_cache");
$lastFetchedValue = $stmt->fetchColumn();

if ($lastFetchedValue) {
    $lastFetched = $lastFetchedValue;
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>DHCP Cihazları</title>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">DHCP Cihazları</h1>

        <?php if ($error !== ""): ?>
            <div class="alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($success !== ""): ?>
            <div class="alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <div class="card">
            <form method="post" action="dhcp_devices.php" style="display:inline-block;">
                <button type="submit" name="fetch_dhcp" value="1" class="btn btn-success">
                    FortiGate'den Cihazları Çek ve MySQL'e Yaz
                </button>
            </form>

            <a href="dhcp_devices.php" class="btn btn-secondary">Listeyi Yenile</a>

            <p style="margin-top:15px;">
                <strong>Son Çekme Tarihi:</strong> <?= htmlspecialchars($lastFetched) ?>
            </p>
        </div>

        <div class="card">
            <form method="get" action="dhcp_devices.php" style="display:flex; gap:10px; align-items:end;">
                <div style="flex:1;">
                    <label>Arama</label>
                    <input 
                        type="text" 
                        name="search" 
                        placeholder="Hostname, IP veya MAC ara..." 
                        value="<?= htmlspecialchars($search) ?>"
                    >
                </div>

                <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
                <input type="hidden" name="order" value="<?= htmlspecialchars($order) ?>">

                <button type="submit" class="btn btn-primary">Ara</button>
                <a href="dhcp_devices.php" class="btn btn-secondary">Temizle</a>
            </form>
        </div>

        <div class="card">
            <h2>MySQL'deki DHCP Cihaz Listesi</h2>

            <p><strong>Toplam kayıt:</strong> <?= count($leases) ?></p>

            <?php if (empty($leases)): ?>
                <p>Henüz DHCP cihazı yok. Üstteki <strong>FortiGate'den Cihazları Çek ve MySQL'e Yaz</strong> butonuna bas.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th><?= sort_link("Hostname", "hostname", $sort, $order, $search) ?></th>
                            <th><?= sort_link("IP Adresi", "ip_address", $sort, $order, $search) ?></th>
                            <th><?= sort_link("MAC Adresi", "mac_address", $sort, $order, $search) ?></th>
                            <th><?= sort_link("Çekilme Tarihi", "fetched_at", $sort, $order, $search) ?></th>
                            <th>Envanter Durumu</th>
                            <th>İşlem</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($leases as $lease): ?>
                            <?php
                            $inventoryStatus = check_inventory_status(
                                $pdo,
                                $lease["ip_address"] ?? "",
                                $lease["mac_address"] ?? ""
                            );

                            $raw = base64_encode($lease["raw_data"] ?? "");
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($lease["hostname"] ?: "-") ?></td>
                                <td><?= htmlspecialchars($lease["ip_address"] ?: "-") ?></td>
                                <td><?= htmlspecialchars($lease["mac_address"] ?: "-") ?></td>
                                <td><?= htmlspecialchars($lease["fetched_at"] ?: "-") ?></td>
                                <td>
                                    <span class="btn <?= htmlspecialchars($inventoryStatus["class"]) ?>">
                                        <?= htmlspecialchars($inventoryStatus["text"]) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($inventoryStatus["exists"]): ?>
                                        <button type="button" class="btn btn-secondary" disabled>Zaten Aktarıldı</button>
                                    <?php else: ?>
                                        <form method="post" action="import_dhcp_single.php" style="margin:0;">
                                            <input type="hidden" name="hostname" value="<?= htmlspecialchars($lease["hostname"]) ?>">
                                            <input type="hidden" name="ip_address" value="<?= htmlspecialchars($lease["ip_address"]) ?>">
                                            <input type="hidden" name="mac_address" value="<?= htmlspecialchars($lease["mac_address"]) ?>">
                                            <input type="hidden" name="raw_data" value="<?= htmlspecialchars($raw) ?>">

                                            <button type="submit" class="btn btn-success">Envantere Aktar</button>
                                        </form>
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