<?php
require_once "auth.php";
require_once "config.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$deviceId = intval($_GET["device_id"] ?? 0);

if ($deviceId <= 0) {
    $_SESSION["error"] = "Geçersiz cihaz seçimi.";
    header("Location: devices.php");
    exit;
}

try {
    $check = $pdo->prepare("SELECT id FROM devices WHERE id = ? LIMIT 1");
    $check->execute([$deviceId]);

    if (!$check->fetch()) {
        $_SESSION["error"] = "Cihaz bulunamadı.";
        header("Location: devices.php");
        exit;
    }

    $_SESSION["selected_assignment_device_id"] = $deviceId;

    header("Location: assignments.php?device_id=" . $deviceId);
    exit;

} catch (PDOException $e) {
    $_SESSION["error"] = "Cihaz zimmete gönderilirken hata oluştu: " . $e->getMessage();
    header("Location: devices.php");
    exit;
}