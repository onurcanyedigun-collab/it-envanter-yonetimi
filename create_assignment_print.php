<?php
require 'config.php';

$assignmentId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($assignmentId <= 0) {
    echo '<div style="padding:20px;font-family:Arial;">Geçersiz zimmet ID.</div>';
    exit;
}

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE IF NOT EXISTS assignment_prints (
        id INT AUTO_INCREMENT PRIMARY KEY,
        assignment_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        created_by VARCHAR(100) DEFAULT NULL,
        notes TEXT DEFAULT NULL,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $stmt = $pdo->prepare("INSERT INTO assignment_prints (assignment_id, created_by) VALUES (?, ?)");
    $stmt->execute([$assignmentId, $_SESSION['user'] ?? 'system']);

    $printId = (int) $pdo->lastInsertId();
    
    // Cihaz tablosundaki sütun yapısını kontrol et
    $deviceColumns = [];
    $stmtCols = $pdo->query("SHOW COLUMNS FROM `devices`");
    while ($row = $stmtCols->fetch(PDO::FETCH_ASSOC)) {
        $deviceColumns[$row["Field"]] = $row["Type"];
    }

    $brandCol = null;
    foreach (["brand_id"] as $col) {
        if (array_key_exists($col, $deviceColumns)) { $brandCol = $col; break; }
    }

    $modelCol = null;
    foreach (["model_id"] as $col) {
        if (array_key_exists($col, $deviceColumns)) { $modelCol = $col; break; }
    }

    $deviceTypeCol = null;
    foreach (["device_type"] as $col) {
        if (array_key_exists($col, $deviceColumns)) { $deviceTypeCol = $col; break; }
    }

    // Dinamik SELECT ve JOIN sorgusu oluştur
    $selectFields = [
        "ap.*", 
        "a.device_id", 
        "a.employee_name", 
        "a.department", 
        "a.return_date", 
        "a.status", 
        "a.notes", 
        "d.firma_no", 
        "d.hostname", 
        "d.serial_no", 
        "d.mac_address", 
        "d.ip_address"
    ];
    
    $joins = [];

    if ($brandCol) {
        if (strpos($brandCol, '_id') !== false) {
            $joins[] = "LEFT JOIN brands b_brand ON d.`$brandCol` = b_brand.`id`";
            $selectFields[] = "b_brand.`name` AS brand";
        } else {
            $selectFields[] = "d.`$brandCol` AS brand";
        }
    } else {
        $selectFields[] = "'' AS brand";
    }

    if ($modelCol) {
        if (strpos($modelCol, '_id') !== false) {
            $joins[] = "LEFT JOIN models b_model ON d.`$modelCol` = b_model.`id`";
            $selectFields[] = "b_model.`name` AS model";
        } else {
            $selectFields[] = "d.`$modelCol` AS model";
        }
    } else {
        $selectFields[] = "'' AS model";
    }

    if ($deviceTypeCol) {
        $selectFields[] = "d.`$deviceTypeCol` AS device_type";
    } else {
        $selectFields[] = "'' AS device_type";
    }

    $sql = "SELECT " . implode(", ", $selectFields) . " 
            FROM assignment_prints ap 
            LEFT JOIN assignments a ON ap.assignment_id = a.id 
            LEFT JOIN devices d ON a.device_id = d.id ";

    if (!empty($joins)) {
        $sql .= implode(" ", $joins) . " ";
    }

    $sql .= "WHERE ap.id = ?";

    $printStmt = $pdo->prepare($sql);
    $printStmt->execute([$printId]);
    $record = $printStmt->fetch(PDO::FETCH_ASSOC);

    if (!$record) {
        echo '<div style="padding:20px;font-family:Arial;">Tutanak oluşturulamadı.</div>';
        exit;
    }
    
    // Tutanak HTML'sini göster
    ?>
    <!DOCTYPE html>
    <html lang="tr">
    <head>
    <meta charset="UTF-8">
    <title>Zimmet Tutanağı</title>
    <style>
    body{font-family:Arial,sans-serif;background:#f3f4f6;padding:40px}
    .paper{background:white;width:800px;margin:auto;padding:50px;border:1px solid #ddd}
    .header{text-align:center;border-bottom:2px solid #111;padding-bottom:20px;margin-bottom:30px}
    .header h1{margin:0;font-size:24px}
    .header h2{margin-top:10px;font-size:20px}
    .info-table{width:100%;border-collapse:collapse;margin-top:25px}
    .info-table td{border:1px solid #ccc;padding:12px}
    .info-table td:first-child{font-weight:bold;width:220px;background:#f9fafb}
    .text{margin-top:30px;line-height:1.7;font-size:15px}
    .signatures{display:flex;justify-content:space-between;margin-top:80px}
    .sign-box{width:40%;text-align:center}
    .sign-line{margin-top:70px;border-top:1px solid #000;padding-top:10px}
    .print-btn{text-align:center;margin-bottom:20px}
    button{background:#2563eb;color:white;border:none;padding:10px 18px;border-radius:6px;cursor:pointer}
    @media print{body{background:white;padding:0}.paper{border:none;width:auto;margin:0;padding:30px}.print-btn{display:none}}
    </style>
    </head>
    <body>
    <div class="print-btn">
        <button onclick="window.print()">Yazdır / PDF Kaydet</button>
    </div>
    <div class="paper">
        <div class="header">
            <h1>firma</h1>
            <h2>BİLGİ TEKNOLOJİLERİ ZİMMET TUTANAĞI</h2>
        </div>
        <div class="text">
            Aşağıda bilgileri yer alan cihaz, belirtilen personele çalışır durumda teslim edilmiştir.
            Personel, cihazı şirket kurallarına uygun şekilde kullanmayı ve iade talep edildiğinde eksiksiz teslim etmeyi kabul eder.
        </div>
        <table class="info-table">
            <tr><td>Personel Adı</td><td><?= htmlspecialchars($record['employee_name'] ?? '') ?></td></tr>
            <tr><td>Departman / Lokasyon</td><td><?= htmlspecialchars($record['department'] ?? '') ?></td></tr>
            <tr><td>Cihaz Türü</td><td><?= htmlspecialchars($record['device_type'] ?? '') ?></td></tr>
            <tr><td>firma No</td><td><?= htmlspecialchars($record['firma_no'] ?? '') ?></td></tr>
            <tr><td>Hostname</td><td><?= htmlspecialchars($record['hostname'] ?? '') ?></td></tr>
            <tr><td>Marka / Model</td><td><?= htmlspecialchars(trim(($record['brand'] ?? '') . " " . ($record['model'] ?? '')) ?: '-') ?></td></tr>
            <tr><td>Seri No</td><td><?= htmlspecialchars($record['serial_no'] ?? '') ?></td></tr>
            <tr><td>MAC Adresi</td><td><?= htmlspecialchars($record['mac_address'] ?? '') ?></td></tr>
            <tr><td>IP Adresi</td><td><?= htmlspecialchars($record['ip_address'] ?? '') ?></td></tr>
        </table>
        <div class="signatures">
            <div class="sign-box">
                <p>Teslim Alan</p>
                <div class="sign-line"></div>
            </div>
            <div class="sign-box">
                <p>Teslim Eden</p>
                <div class="sign-line"></div>
            </div>
        </div>
    </div>
    </body>
    </html>
    <?php
} catch (PDOException $e) {
    echo '<div style="padding:20px;font-family:Arial;">Tutanak kaydı oluşturulamadı: ' . htmlspecialchars($e->getMessage()) . '</div>';
    exit;
}