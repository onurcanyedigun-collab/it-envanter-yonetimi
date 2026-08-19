<?php
require_once "auth.php";
require_once "config.php";
require_once "activity_log.php";

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = new PDO(
        "mysql:host=localhost;port=3306;dbname=it_envanter;charset=utf8mb4",
        "root",
        ""
    );
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

ensure_activity_logs_table($pdo);

$search = trim($_GET["search"] ?? "");
$action_filter = trim($_GET["action_type"] ?? "");
$page = max(1, (int)($_GET["page"] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$where = [];
$params = [];

if ($search !== "") {
    $where[] = "description LIKE ?";
    $params[] = "%$search%";
}

if ($action_filter !== "") {
    $where[] = "action_type = ?";
    $params[] = $action_filter;
}

$whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs $whereSql");
$countStmt->execute($params);
$totalLogs = (int)$countStmt->fetchColumn();
$totalPages = max(1, ceil($totalLogs / $perPage));

$stmt = $pdo->prepare("
    SELECT * FROM activity_logs
    $whereSql
    ORDER BY created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$actionTypes = $pdo->query("SELECT DISTINCT action_type FROM activity_logs ORDER BY action_type")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>İşlem Geçmişi</title>
</head>
<body>

<div class="layout">
    <?php include "sidebar.php"; ?>

    <div class="content">
        <h1 class="top-title">İşlem Geçmişi</h1>

        <div class="card">
            <form method="get" action="logs.php" style="display:flex; gap:10px; align-items:end; flex-wrap:wrap;">
                <div style="flex:1; min-width:200px;">
                    <label>Ara</label>
                    <input type="text" name="search" placeholder="İşlem detayında ara..." value="<?= htmlspecialchars($search) ?>">
                </div>

                <div style="min-width:150px;">
                    <label>İşlem Türü</label>
                    <select name="action_type">
                        <option value="">Tümü</option>
                        <?php foreach ($actionTypes as $at): ?>
                            <option value="<?= htmlspecialchars($at) ?>" <?= $action_filter === $at ? "selected" : "" ?>>
                                <?= htmlspecialchars($at) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary">Filtrele</button>
                <a href="logs.php" class="btn btn-secondary">Temizle</a>
            </form>
        </div>

        <div class="card">
            <p><strong>Toplam kayıt:</strong> <?= $totalLogs ?></p>

            <?php if (empty($logs)): ?>
                <p>Henüz işlem kaydı bulunmuyor.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Tarih</th>
                            <th>İşlem Türü</th>
                            <th>Detay</th>
                            <th>Cihaz</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td style="white-space:nowrap;">
                                    <?php
                                    $ts = strtotime($log["created_at"]);
                                    echo $ts ? date("d.m.Y H:i", $ts) : htmlspecialchars($log["created_at"]);
                                    ?>
                                </td>
                                <td>
                                    <span class="status-badge" style="
                                        background: <?php
                                            $colors = [
                                                'EKLE' => '#dcfce7',
                                                'GÜNCELLE' => '#dbeafe',
                                                'SİL' => '#fee2e2',
                                                'ZİMMET' => '#fef3c7',
                                                'ZİMMET_KALDIR' => '#ffedd5',
                                                'BAKIM' => '#e0e7ff',
                                                'BAKIM_TAMAMLA' => '#d1fae5',
                                                'DHCP_FETCH' => '#f3e8ff',
                                                'DHCP_AKTAR' => '#e0f2fe',
                                            ];
                                            echo $colors[$log["action_type"]] ?? '#f3f4f6';
                                        ?>;
                                        color: #111827;
                                        padding:4px 10px;
                                        border-radius:999px;
                                        font-size:12px;
                                        font-weight:bold;
                                        white-space:nowrap;
                                    ?>">
                                        <?= htmlspecialchars($log["action_type"]) ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($log["description"] ?? "-") ?></td>
                                <td>
                                    <?php if ($log["device_id"]): ?>
                                        <a href="edit_device.php?id=<?= (int)$log["device_id"] ?>">
                                            Cihaz #<?= (int)$log["device_id"] ?>
                                        </a>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if ($totalPages > 1): ?>
                    <div style="margin-top:15px; display:flex; gap:5px; justify-content:center;">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <a href="logs.php?page=<?= $i ?>&search=<?= urlencode($search) ?>&action_type=<?= urlencode($action_filter) ?>"
                               class="btn <?= $i === $page ? 'btn-primary' : 'btn-secondary' ?>"
                               style="padding:6px 12px;">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
</html>
