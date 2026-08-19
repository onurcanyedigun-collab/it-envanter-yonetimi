<?php
session_start();

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

require 'config.php';

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE IF NOT EXISTS assignment_prints (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assignment_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by VARCHAR(100) DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$stmt = $pdo->query("SELECT ap.id, ap.assignment_id, ap.created_at, ap.created_by, a.employee_name, a.department, d.hostname, d.firma_no FROM assignment_prints ap LEFT JOIN assignments a ON ap.assignment_id = a.id LEFT JOIN devices d ON a.device_id = d.id ORDER BY ap.id DESC");
$prints = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Tutanaklar</title>
<style>
body{font-family:Arial,sans-serif;background:#f3f4f6;padding:24px;} .card{background:white;padding:20px;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,0.1);margin-bottom:16px;} table{width:100%;border-collapse:collapse;} th,td{border:1px solid #ddd;padding:10px;text-align:left;} .btn{display:inline-block;padding:8px 12px;background:#2563eb;color:white;text-decoration:none;border-radius:6px;} .btn-secondary{background:#6b7280;}
</style>
</head>
<body>
<div class="card">
    <h2>Tutanaklar</h2>
    <a class="btn btn-secondary" href="assignments.php">Zimmetler Sayfasına Dön</a>
</div>
<div class="card">
    <?php if (empty($prints)): ?>
        <p>Henüz tutanak oluşturulmadı.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Zimmet ID</th>
                    <th>Personel</th>
                    <th>Departman</th>
                    <th>Cihaz</th>
                    <th>Oluşturma Tarihi</th>
                    <th>İşlem</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($prints as $print): ?>
                    <tr>
                        <td><?= (int) $print['id'] ?></td>
                        <td><?= (int) $print['assignment_id'] ?></td>
                        <td><?= htmlspecialchars($print['employee_name'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($print['department'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($print['hostname'] ?? $print['firma_no'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($print['created_at'] ?? '-') ?></td>
                        <td><a class="btn" href="assignment_print.php?print_id=<?= (int) $print['id'] ?>" target="_blank" rel="noopener noreferrer">Aç</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
</body>
</html>
