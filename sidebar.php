<?php
$current_page = basename($_SERVER['PHP_SELF']);
?>

<style>
    body {
        margin: 0;
        font-family: Arial, sans-serif;
        background: #f4f6f9;
    }

    .layout {
        display: flex;
        min-height: 100vh;
    }

    .sidebar {
        width: 200px;
        background: #1f2937;
        color: white;
        padding: 20px 0;
        flex-shrink: 0;
    }

    .sidebar h2 {
        font-size: 20px;
        text-align: center;
        margin-bottom: 25px;
        color: #ffffff;
    }

    .sidebar a {
        display: block;
        padding: 13px 22px;
        color: #d1d5db;
        text-decoration: none;
        font-size: 15px;
    }

    .sidebar a:hover {
        background: #374151;
        color: white;
    }

    .sidebar a.active {
        background: #2563eb;
        color: white;
        font-weight: bold;
    }

    .content {
        flex: 1;
        padding: 25px;
    }

    .top-title {
        margin-top: 0;
        color: #111827;
    }

    .card {
        background: white;
        padding: 20px;
        border-radius: 10px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        margin-bottom: 20px;
    }

    table {
        width: 100%;
        border-collapse: collapse;
        background: white;
    }

    th, td {
        padding: 3px;
        border-bottom: 1px solid #e5e7eb;
        text-align: left;
        font-size: 14px;
    }

    th {
        background: #f9fafb;
        font-weight: bold;
    }

    th a {
        color: #111827;
        text-decoration: none;
    }

    th a:hover {
        text-decoration: underline;
    }

    .btn {
        display: inline-block;
        padding: 8px 12px;
        border-radius: 6px;
        text-decoration: none;
        border: none;
        cursor: pointer;
        font-size: 14px;
        margin: 2px;
    }

    .btn-primary {
        background: #2563eb;
        color: white;
    }

    .btn-success {
        background: #16a34a;
        color: white;
    }

    .btn-danger {
        background: #dc2626;
        color: white;
    }

    .btn-secondary {
        background: #6b7280;
        color: white;
    }

    input, select, textarea {
        width: 100%;
        padding: 10px;
        margin-top: 6px;
        margin-bottom: 14px;
        border: 1px solid #d1d5db;
        border-radius: 6px;
        box-sizing: border-box;
    }

    label {
        font-weight: bold;
        color: #374151;
    }

    .alert-success {
        background: #dcfce7;
        color: #166534;
        padding: 12px;
        border-radius: 6px;
        margin-bottom: 15px;
    }

    .alert-error {
        background: #fee2e2;
        color: #991b1b;
        padding: 12px;
        border-radius: 6px;
        margin-bottom: 15px;
    }

    .status-badge {
        display: inline-block;
        padding: 5px 9px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: bold;
        white-space: nowrap;
    }

    .status-aktif {
        background: #dcfce7;
        color: #166534;
    }

    .status-bosta {
        background: #e5e7eb;
        color: #374151;
    }

    .status-bakimda {
        background: #ffedd5;
        color: #9a3412;
    }

    .status-arizali {
        background: #fee2e2;
        color: #991b1b;
    }

    .status-hurda {
        background: #111827;
        color: #f9fafb;
    }
</style>

<div class="sidebar">
    <img src="logo/logo.jpeg" alt="Logo" style="max-width:180px; display:block; margin:0 auto 10px;">
    <h2>IT Envanter</h2>

    <a href="index.php" class="<?= $current_page == 'index.php' ? 'active' : '' ?>">Dashboard</a>
    <a href="devices.php" class="<?= $current_page == 'devices.php' ? 'active' : '' ?>">Cihaz Listesi</a>
    <a href="add_device.php" class="<?= $current_page == 'add_device.php' ? 'active' : '' ?>">Yeni Cihaz</a>
    <a href="add_model.php" class="<?= $current_page == 'add_model.php' ? 'active' : '' ?>">Marka / Model</a>
    <a href="add_location.php" class="<?= $current_page == 'add_location.php' ? 'active' : '' ?>">Lokasyon</a>
   
    <a href="assignments.php" class="<?= $current_page == 'assignments.php' ? 'active' : '' ?>">Zimmet</a>
    <a href="maintenance.php" class="<?= $current_page == 'maintenance.php' ? 'active' : '' ?>">Bakım</a>
    <a href="reports.php" class="<?= $current_page == 'reports.php' ? 'active' : '' ?>">Raporlar</a>
    <a href="logs.php" class="<?= $current_page == 'logs.php' ? 'active' : '' ?>">İşlem Geçmişi</a>
    <a href="logout.php">Çıkış</a>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const statusMap = {
        "Aktif": "status-aktif",
        "Boşta": "status-bosta",
        "Bakımda": "status-bakimda",
        "Arızalı": "status-arizali",
        "Hurda": "status-hurda"
    };

    document.querySelectorAll("td").forEach(function (td) {
        const text = td.textContent.trim();

        if (statusMap[text]) {
            td.innerHTML = '<span class="status-badge ' + statusMap[text] + '">' + text + '</span>';
        }
    });
});
</script>