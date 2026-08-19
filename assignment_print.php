<?php
session_start();

if(!isset($_SESSION['user'])){
    header("Location: login.php");
    exit;
}

require "config.php";

$printId = isset($_GET['print_id']) ? (int) $_GET['print_id'] : 0;

if ($printId <= 0) {
    echo '<div style="padding:20px;font-family:Arial;">Geçersiz tutanak ID.</div>';
    exit;
}

$stmt = $pdo->prepare("SELECT ap.*, a.device_id, a.employee_name, a.department, a.return_date, a.status, a.notes, d.firma_no, d.hostname, d.brand, d.model, d.serial_no, d.mac_address, d.ip_address FROM assignment_prints ap LEFT JOIN assignments a ON ap.assignment_id = a.id LEFT JOIN devices d ON a.device_id = d.id WHERE ap.id = ?");
$stmt->execute([$printId]);
$record = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$record){
    echo '<div style="padding:20px;font-family:Arial;">Bu tutanak bulunamadı.</div>';
    exit;
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Zimmet Tutanağı</title>

<style>
body{
    font-family: Arial, sans-serif;
    background:#f3f4f6;
    padding:40px;
}

.paper{
    background:white;
    width:800px;
    margin:auto;
    padding:50px;
    border:1px solid #ddd;
}

.header{
    text-align:center;
    border-bottom:2px solid #111;
    padding-bottom:20px;
    margin-bottom:30px;
}

.header h1{
    margin:0;
    font-size:24px;
}

.header h2{
    margin-top:10px;
    font-size:20px;
}

.info-table{
    width:100%;
    border-collapse:collapse;
    margin-top:25px;
}

.info-table td{
    border:1px solid #ccc;
    padding:12px;
}

.info-table td:first-child{
    font-weight:bold;
    width:220px;
    background:#f9fafb;
}

.text{
    margin-top:30px;
    line-height:1.7;
    font-size:15px;
}

.signatures{
    display:flex;
    justify-content:space-between;
    margin-top:80px;
}

.sign-box{
    width:40%;
    text-align:center;
}

.sign-line{
    margin-top:70px;
    border-top:1px solid #000;
    padding-top:10px;
}

.print-btn{
    text-align:center;
    margin-bottom:20px;
}

button{
    background:#2563eb;
    color:white;
    border:none;
    padding:10px 18px;
    border-radius:6px;
    cursor:pointer;
}

@media print{
    body{
        background:white;
        padding:0;
    }

    .paper{
        border:none;
        width:auto;
        margin:0;
        padding:30px;
    }

    .print-btn{
        display:none;
    }
}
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
        <tr>
            <td>Personel Adı</td>
            <td><?= htmlspecialchars($record['employee_name']) ?></td>
        </tr>

        <tr>
            <td>Departman</td>
            <td><?= htmlspecialchars($record['department']) ?></td>
        </tr>

        <tr>
            <td>Teslim Tarihi</td>
            <td><?= htmlspecialchars($record['delivery_date'] ?? $record['assignment_date'] ?? $record['assigned_date'] ?? $record['zimmet_tarihi'] ?? '') ?></td>
        </tr>

        <tr>
            <td>Teslim Eden</td>
            <td><?= htmlspecialchars($record['delivered_by'] ?? '') ?></td>
        </tr>

        <tr>
            <td>firma No</td>
            <td><?= htmlspecialchars($record['firma_no']) ?></td>
        </tr>

        <tr>
            <td>Hostname</td>
            <td><?= htmlspecialchars($record['hostname']) ?></td>
        </tr>

        <tr>
            <td>Marka / Model</td>
            <td><?= htmlspecialchars($record['brand'] . " " . $record['model']) ?></td>
        </tr>

        <tr>
            <td>Seri No</td>
            <td><?= htmlspecialchars($record['serial_no']) ?></td>
        </tr>

        <tr>
            <td>MAC Adresi</td>
            <td><?= htmlspecialchars($record['mac_address']) ?></td>
        </tr>

        <tr>
            <td>IP Adresi</td>
            <td><?= htmlspecialchars($record['ip_address']) ?></td>
        </tr>

        <tr>
            <td>Notlar</td>
            <td><?= nl2br(htmlspecialchars($record['notes'])) ?></td>
        </tr>
    </table>

    <div class="signatures">
        <div class="sign-box">
            <b>Teslim Eden</b>
            <div class="sign-line">İmza</div>
        </div>

        <div class="sign-box">
            <b>Teslim Alan</b>
            <div class="sign-line">İmza</div>
        </div>
    </div>

</div>

</body>
</html>