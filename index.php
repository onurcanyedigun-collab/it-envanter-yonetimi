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

function count_table($pdo, $table)
{
    if (!table_exists($pdo, $table)) {
        return 0;
    }

    return (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
}

function count_assignments_by_status($pdo, $statusName)
{
    if (!table_exists($pdo, "assignments")) {
        return 0;
    }

    $columns = get_columns($pdo, "assignments");
    $statusColumn = find_column($columns, ["status", "durum"]);

    if (!$statusColumn) {
        return 0;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `assignments` WHERE `$statusColumn` = ?");
    $stmt->execute([$statusName]);

    return (int) $stmt->fetchColumn();
}

function count_status($pdo, $statusName)
{
    if (!table_exists($pdo, "devices")) {
        return 0;
    }

    $columns = get_columns($pdo, "devices");
    $statusColumn = find_column($columns, ["status", "durum"]);

    if (!$statusColumn) {
        return 0;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `devices` WHERE `$statusColumn` = ?");
    $stmt->execute([$statusName]);

    return (int) $stmt->fetchColumn();
}

function safe_value($row, $columns)
{
    foreach ($columns as $column) {
        if (isset($row[$column]) && $row[$column] !== "") {
            return $row[$column];
        }
    }

    return "-";
}

function get_recent_devices($pdo)
{
    if (!table_exists($pdo, "devices")) {
        return [];
    }

    $columns = get_columns($pdo, "devices");

    $idColumn = find_column($columns, ["id", "device_id", "cihaz_id"]);
    $firmaColumn = find_column($columns, ["firma_no", "firma", "firma_number"]);
    $hostnameColumn = find_column($columns, ["hostname", "host_name", "cihaz_adi"]);
    $statusColumn = find_column($columns, ["status", "durum"]);
    $createdColumn = find_column($columns, ["created_at", "created_date"]);

    $orderColumn = $createdColumn ?: $idColumn;

    if (!$orderColumn) {
        return [];
    }

    $stmt = $pdo->query("SELECT * FROM `devices` ORDER BY `$orderColumn` DESC LIMIT 5");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $result = [];

    foreach ($rows as $row) {
        $result[] = [
            "firma" => $firmaColumn ? ($row[$firmaColumn] ?? "-") : "-",
            "hostname" => $hostnameColumn ? ($row[$hostnameColumn] ?? "-") : "-",
            "status" => $statusColumn ? ($row[$statusColumn] ?? "-") : "-",
            "date" => $createdColumn ? ($row[$createdColumn] ?? "-") : "-"
        ];
    }

    return $result;
}

function get_device_label_map($pdo)
{
    if (!table_exists($pdo, "devices")) {
        return [];
    }

    $columns = get_columns($pdo, "devices");

    $idColumn = find_column($columns, ["id", "device_id", "cihaz_id"]);
    $firmaColumn = find_column($columns, ["firma_no", "firma", "firma_number"]);
    $hostnameColumn = find_column($columns, ["hostname", "host_name", "cihaz_adi"]);
    $ipColumn = find_column($columns, ["ip_address", "ip", "ip_adresi"]);

    if (!$idColumn) {
        return [];
    }

    $stmt = $pdo->query("SELECT * FROM `devices`");
    $map = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $parts = [];

        if ($firmaColumn && !empty($row[$firmaColumn])) {
            $parts[] = $row[$firmaColumn];
        }

        if ($hostnameColumn && !empty($row[$hostnameColumn])) {
            $parts[] = $row[$hostnameColumn];
        }

        if ($ipColumn && !empty($row[$ipColumn])) {
            $parts[] = $row[$ipColumn];
        }

        $map[$row[$idColumn]] = !empty($parts) ? implode(" - ", $parts) : "Cihaz #" . $row[$idColumn];
    }

    return $map;
}

function get_recent_assignments($pdo)
{
    if (!table_exists($pdo, "assignments")) {
        return [];
    }

    $columns = get_columns($pdo, "assignments");

    $idColumn = find_column($columns, ["id", "assignment_id", "zimmet_id"]);
    $deviceColumn = find_column($columns, ["device_id", "cihaz_id"]);
    $personColumn = find_column($columns, [
        "person_name",
        "assigned_person",
        "assigned_to",
        "employee_name",
        "sorumlu_kisi",
        "kisi",
        "zimmetlenen"
    ]);
    $dateColumn = find_column($columns, ["assignment_date", "assigned_date", "zimmet_tarihi", "created_at"]);
    $statusColumn = find_column($columns, ["status", "durum"]);

    $orderColumn = $dateColumn ?: $idColumn;

    if (!$orderColumn) {
        return [];
    }

    $deviceMap = get_device_label_map($pdo);

    $sql = "SELECT * FROM `assignments`";
    if ($statusColumn) {
        $sql .= " WHERE `$statusColumn` = 'Zimmetli'";
    }
    $sql .= " ORDER BY `$orderColumn` DESC LIMIT 5";
    $stmt = $pdo->query($sql);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $result = [];

    foreach ($rows as $row) {
        $deviceLabel = "-";

        if ($deviceColumn && isset($row[$deviceColumn])) {
            $deviceLabel = $deviceMap[$row[$deviceColumn]] ?? "Cihaz #" . $row[$deviceColumn];
        }

        $result[] = [
            "device" => $deviceLabel,
            "person" => $personColumn ? ($row[$personColumn] ?? "-") : "-",
            "date" => $dateColumn ? ($row[$dateColumn] ?? "-") : "-"
        ];
    }

    return $result;
}

function get_recent_maintenance($pdo)
{
    $maintenanceTable = find_table($pdo, [
        "maintenance",
        "maintenances",
        "device_maintenance",
        "bakim",
        "bakimlar"
    ]);

    if (!$maintenanceTable) {
        return [];
    }

    $columns = get_columns($pdo, $maintenanceTable);

    $idColumn = find_column($columns, ["id", "maintenance_id", "bakim_id"]);
    $deviceColumn = find_column($columns, ["device_id", "cihaz_id"]);
    $problemColumn = find_column($columns, ["problem", "fault", "ariza", "description", "aciklama"]);
    $statusColumn = find_column($columns, ["status", "durum"]);
    $dateColumn = find_column($columns, ["sent_date", "send_date", "maintenance_date", "bakim_tarihi", "created_at"]);

    $orderColumn = $dateColumn ?: $idColumn;

    if (!$orderColumn) {
        return [];
    }

    $deviceMap = get_device_label_map($pdo);

    $stmt = $pdo->query("SELECT * FROM `$maintenanceTable` ORDER BY `$orderColumn` DESC LIMIT 5");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $result = [];

    foreach ($rows as $row) {
        $deviceLabel = "-";

        if ($deviceColumn && isset($row[$deviceColumn])) {
            $deviceLabel = $deviceMap[$row[$deviceColumn]] ?? "Cihaz #" . $row[$deviceColumn];
        }

        $result[] = [
            "device" => $deviceLabel,
            "problem" => $problemColumn ? ($row[$problemColumn] ?? "-") : "-",
            "status" => $statusColumn ? ($row[$statusColumn] ?? "-") : "-",
            "date" => $dateColumn ? ($row[$dateColumn] ?? "-") : "-"
        ];
    }

    return $result;
}

$totalDevices = count_table($pdo, "devices");
$activeAssignments = count_assignments_by_status($pdo, "Zimmetli");
$pastAssignments = count_assignments_by_status($pdo, "İade Edildi");
$totalMaintenance = count_table($pdo, "maintenance");

$activeDevices = count_status($pdo, "Aktif");
$emptyDevices = count_status($pdo, "Boşta");
$maintenanceDevices = count_status($pdo, "Bakımda");
$faultyDevices = count_status($pdo, "Arızalı");
$scrapDevices = count_status($pdo, "Hurda");

$recentDevices = get_recent_devices($pdo);
$recentAssignments = get_recent_assignments($pdo);
$recentMaintenance = get_recent_maintenance($pdo);
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Dashboard</title>

    <style>
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .dashboard-box {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .dashboard-box h3 {
            margin: 0;
            color: #374151;
            font-size: 15px;
        }

        .dashboard-box p {
            margin: 12px 0 0 0;
            font-size: 32px;
            font-weight: bold;
            color: #111827;
        }

        .quick-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .welcome-text {
            color: #4b5563;
            margin-bottom: 20px;
        }

        .recent-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 20px;
        }

        .small-text {
            color: #6b7280;
            font-size: 13px;
        }
    </style>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">Dashboard</h1>

        <p class="welcome-text">
            IT envanter sistemine hoş geldin. Cihaz, zimmet, bakım ve rapor özetlerini buradan takip edebilirsin.
        </p>

        <div class="dashboard-grid">
            <div class="dashboard-box">
                <h3>Toplam Cihaz</h3>
                <p><?= $totalDevices ?></p>
            </div>

            <div class="dashboard-box">
                <h3>Aktif Cihaz</h3>
                <p><?= $activeDevices ?></p>
            </div>

            <div class="dashboard-box">
                <h3>Boşta Cihaz</h3>
                <p><?= $emptyDevices ?></p>
            </div>

            <div class="dashboard-box">
                <h3>Bakımda</h3>
                <p><?= $maintenanceDevices ?></p>
            </div>

            <div class="dashboard-box">
                <h3>Arızalı</h3>
                <p><?= $faultyDevices ?></p>
            </div>

            <div class="dashboard-box">
                <h3>Hurda</h3>
                <p><?= $scrapDevices ?></p>
            </div>

            <div class="dashboard-box">
                <h3>Aktif Zimmet</h3>
                <p><?= $activeAssignments ?></p>
            </div>

            <div class="dashboard-box">
                <h3>Geçmiş Zimmet</h3>
                <p><?= $pastAssignments ?></p>
            </div>

            <div class="dashboard-box">
                <h3>Bakım Kaydı</h3>
                <p><?= $totalMaintenance ?></p>
            </div>
        </div>

        <div class="card">
            <h2>Hızlı İşlemler</h2>

            <div class="quick-actions">
                <a href="devices.php" class="btn btn-primary">Cihaz Listesi</a>
                <a href="add_device.php" class="btn btn-success">Yeni Cihaz Ekle</a>
                <a href="dhcp_devices.php" class="btn btn-primary">DHCP Cihazları</a>
                <a href="assign_device.php" class="btn btn-success">Yeni Zimmet</a>
                <a href="send_maintenance.php" class="btn btn-success">Bakıma Gönder</a>
                <a href="reports.php" class="btn btn-primary">Raporlar</a>
            </div>
        </div>

        <div class="recent-grid">
            <div class="card">
                <h2>Son Eklenen Cihazlar</h2>

                <?php if (empty($recentDevices)): ?>
                    <p class="small-text">Henüz cihaz kaydı yok.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>firma No</th>
                                <th>Hostname</th>
                                <th>Durum</th>
                                <th>Tarih</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentDevices as $device): ?>
                                <tr>
                                    <td><?= htmlspecialchars($device["firma"]) ?></td>
                                    <td><?= htmlspecialchars($device["hostname"]) ?></td>
                                    <td><?= htmlspecialchars($device["status"]) ?></td>
                                    <td><?= htmlspecialchars($device["date"]) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="card">
                <h2>Son Zimmetler</h2>

                <?php if (empty($recentAssignments)): ?>
                    <p class="small-text">Henüz zimmet kaydı yok.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Cihaz</th>
                                <th>Kişi</th>
                                <th>Tarih</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentAssignments as $assignment): ?>
                                <tr>
                                    <td><?= htmlspecialchars($assignment["device"]) ?></td>
                                    <td><?= htmlspecialchars($assignment["person"]) ?></td>
                                    <td><?= htmlspecialchars($assignment["date"]) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="card">
                <h2>Son Bakım Kayıtları</h2>

                <?php if (empty($recentMaintenance)): ?>
                    <p class="small-text">Henüz bakım kaydı yok.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Cihaz</th>
                                <th>Problem</th>
                                <th>Durum</th>
                                <th>Tarih</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentMaintenance as $maintenance): ?>
                                <tr>
                                    <td><?= htmlspecialchars($maintenance["device"]) ?></td>
                                    <td><?= htmlspecialchars($maintenance["problem"]) ?></td>
                                    <td><?= htmlspecialchars($maintenance["status"]) ?></td>
                                    <td><?= htmlspecialchars($maintenance["date"]) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

</body>
</html>