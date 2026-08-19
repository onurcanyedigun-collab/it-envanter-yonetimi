<?php
require_once "auth.php";
require_once "config.php";
require_once "vnc_config.php";

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = new PDO(
        "mysql:host=localhost;port=3306;dbname=it_envanter;charset=utf8mb4",
        "root",
        ""
    );
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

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

$id = $_GET["id"] ?? "";

if ($id === "" || !is_numeric($id)) {
    header("Location: devices.php?error=invalid_id");
    exit;
}

$columns = get_columns($pdo, "devices");

$idColumn = find_column($columns, ["id", "device_id", "cihaz_id"]);
$ipColumn = find_column($columns, ["ip_address", "ip", "ip_adresi"]);

if (!$idColumn || !$ipColumn) {
    header("Location: devices.php?error=vnc_column_missing");
    exit;
}

$stmt = $pdo->prepare("SELECT `$ipColumn` FROM `devices` WHERE `$idColumn` = ? LIMIT 1");
$stmt->execute([$id]);

$ip = trim($stmt->fetchColumn() ?? "");

if ($ip === "") {
    header("Location: devices.php?error=ip_not_found");
    exit;
}

$vncPassword = defined("VNC_PASSWORD") ? VNC_PASSWORD : "";
$vncPort = defined("VNC_PORT") ? VNC_PORT : "5900";

if ($vncPassword !== "") {
    $vncUrl = "vnc://:" . rawurlencode($vncPassword) . "@" . $ip . ":" . $vncPort;
} else {
    $vncUrl = "vnc://" . $ip . ":" . $vncPort;
}

/*
    Mac:
    vnc://IP:5900 açılır.

    Windows:
    VNC Viewer vnc:// protokolünü destekliyorsa direkt açılır.

    Not:
    Bazı VNC programları URL içinden şifreyi kabul etmeyebilir.
    O durumda VNC açılır ama şifreyi yine sorabilir.
*/

header("Location: " . $vncUrl);
exit;