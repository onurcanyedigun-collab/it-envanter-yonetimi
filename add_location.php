<?php
require_once "auth.php";
require_once "config.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
  Lokasyon tablo ayarı
  Sende tablo adı locations değilse sadece burayı değiştir.
*/
$tableName = "locations";

/*
  Tablo yoksa oluşturur.
  Daha önce tablo varsa dokunmaz.
*/
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `$tableName` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            location_name VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (PDOException $e) {
    die("Lokasyon tablosu kontrol edilirken hata oluştu: " . $e->getMessage());
}

/*
  Kolon adını otomatik bulur.
  Eski projede location_name yerine name kullandıysak da çalışsın diye.
*/
try {
    $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);

    $idColumn = in_array("id", $columns) ? "id" : null;

    $possibleNameColumns = ["location_name", "name", "lokasyon_adi", "lokasyon"];
    $nameColumn = null;

    foreach ($possibleNameColumns as $col) {
        if (in_array($col, $columns)) {
            $nameColumn = $col;
            break;
        }
    }

    if (!$idColumn || !$nameColumn) {
        die("Lokasyon tablosunda id veya lokasyon adı kolonu bulunamadı.");
    }
} catch (PDOException $e) {
    die("Lokasyon kolonları okunurken hata oluştu: " . $e->getMessage());
}

$success = $_SESSION["success"] ?? "";
$error = $_SESSION["error"] ?? "";

unset($_SESSION["success"], $_SESSION["error"]);

$editLocation = null;

/*
  Silme / Ekleme / Güncelleme işlemleri
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "add") {
        $locationName = trim($_POST["location_name"] ?? "");

        if ($locationName === "") {
            $_SESSION["error"] = "Lokasyon adı boş olamaz.";
        } else {
            try {
                $check = $pdo->prepare("SELECT `$idColumn` FROM `$tableName` WHERE `$nameColumn` = ? LIMIT 1");
                $check->execute([$locationName]);

                if ($check->fetch()) {
                    $_SESSION["error"] = "Bu lokasyon zaten kayıtlı.";
                } else {
                    $stmt = $pdo->prepare("INSERT INTO `$tableName` (`$nameColumn`) VALUES (?)");
                    $stmt->execute([$locationName]);

                    $_SESSION["success"] = "Lokasyon başarıyla eklendi.";
                }
            } catch (PDOException $e) {
                $_SESSION["error"] = "Lokasyon eklenirken hata oluştu: " . $e->getMessage();
            }
        }

        header("Location: add_location.php");
        exit;
    }

    if ($action === "update") {
        $locationId = intval($_POST["location_id"] ?? 0);
        $locationName = trim($_POST["location_name"] ?? "");

        if ($locationId <= 0) {
            $_SESSION["error"] = "Geçersiz lokasyon seçimi.";
        } elseif ($locationName === "") {
            $_SESSION["error"] = "Lokasyon adı boş olamaz.";
        } else {
            try {
                $check = $pdo->prepare("SELECT `$idColumn` FROM `$tableName` WHERE `$nameColumn` = ? AND `$idColumn` != ? LIMIT 1");
                $check->execute([$locationName, $locationId]);

                if ($check->fetch()) {
                    $_SESSION["error"] = "Bu lokasyon adı zaten başka bir kayıtta var.";
                } else {
                    $stmt = $pdo->prepare("UPDATE `$tableName` SET `$nameColumn` = ? WHERE `$idColumn` = ?");
                    $stmt->execute([$locationName, $locationId]);

                    $_SESSION["success"] = "Lokasyon başarıyla güncellendi.";
                }
            } catch (PDOException $e) {
                $_SESSION["error"] = "Lokasyon güncellenirken hata oluştu: " . $e->getMessage();
            }
        }

        header("Location: add_location.php");
        exit;
    }

    if ($action === "delete") {
        $locationId = intval($_POST["location_id"] ?? 0);

        if ($locationId <= 0) {
            $_SESSION["error"] = "Geçersiz lokasyon seçimi.";
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM `$tableName` WHERE `$idColumn` = ?");
                $stmt->execute([$locationId]);

                $_SESSION["success"] = "Lokasyon başarıyla silindi.";
            } catch (PDOException $e) {
                $_SESSION["error"] = "Bu lokasyon cihazlarda kullanıldığı için silinemedi.";
            }
        }

        header("Location: add_location.php");
        exit;
    }
}

/*
  Düzenlenecek kayıt
*/
if (isset($_GET["edit"])) {
    $editId = intval($_GET["edit"]);

    if ($editId > 0) {
        try {
            $stmt = $pdo->prepare("SELECT `$idColumn`, `$nameColumn` FROM `$tableName` WHERE `$idColumn` = ? LIMIT 1");
            $stmt->execute([$editId]);
            $editLocation = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $error = "Lokasyon bilgisi alınırken hata oluştu: " . $e->getMessage();
        }
    }
}

/*
  Lokasyon listesi
*/
try {
    $stmt = $pdo->query("SELECT `$idColumn`, `$nameColumn` FROM `$tableName` ORDER BY `$nameColumn` ASC");
    $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $locations = [];
    $error = "Lokasyonlar listelenirken hata oluştu: " . $e->getMessage();
}
?>

<?php include "sidebar.php"; ?>

<div class="page-content location-page">
    <div class="location-header">
        <div>
            <h1>Lokasyon Yönetimi</h1>
            <p>Şirket içindeki lokasyonları buradan ekleyebilir, düzenleyebilir veya silebilirsin.</p>
        </div>
    </div>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="location-grid">
        <div class="location-card">
            <h2><?= $editLocation ? "Lokasyon Düzenle" : "Yeni Lokasyon Ekle" ?></h2>

            <form method="POST" class="location-form">
                <?php if ($editLocation): ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="location_id" value="<?= htmlspecialchars($editLocation[$idColumn]) ?>">
                <?php else: ?>
                    <input type="hidden" name="action" value="add">
                <?php endif; ?>

                <label for="location_name">Lokasyon Adı</label>
                <input
                    type="text"
                    id="location_name"
                    name="location_name"
                    placeholder="Örn: Merkez Ofis, Depo, Üretim, Muhasebe"
                    value="<?= $editLocation ? htmlspecialchars($editLocation[$nameColumn]) : "" ?>"
                    required
                >

                <div class="form-buttons">
                    <button type="submit" class="btn-primary">
                        <?= $editLocation ? "Güncelle" : "Ekle" ?>
                    </button>

                    <?php if ($editLocation): ?>
                        <a href="add_location.php" class="btn-secondary">Vazgeç</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="location-card">
            <h2>Kayıtlı Lokasyonlar</h2>

            <?php if (count($locations) > 0): ?>
                <div class="location-list">
                    <?php foreach ($locations as $location): ?>
                        <div class="location-row">
                            <div class="location-name">
                                <?= htmlspecialchars($location[$nameColumn]) ?>
                            </div>

                            <div class="location-actions">
                                <a
                                    href="add_location.php?edit=<?= htmlspecialchars($location[$idColumn]) ?>"
                                    class="btn-edit"
                                >
                                    Düzenle
                                </a>

                                <form method="POST" onsubmit="return confirm('Bu lokasyonu silmek istediğine emin misin?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="location_id" value="<?= htmlspecialchars($location[$idColumn]) ?>">
                                    <button type="submit" class="btn-delete">Sil</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-box">
                    Henüz kayıtlı lokasyon yok.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.location-page {
    padding: 24px;
}

.location-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 22px;
}

.location-header h1 {
    margin: 0;
    font-size: 28px;
    font-weight: 700;
    color: #1f2937;
}

.location-header p {
    margin: 6px 0 0;
    color: #6b7280;
    font-size: 14px;
}

.location-grid {
    display: grid;
    grid-template-columns: 380px 1fr;
    gap: 20px;
    align-items: flex-start;
}

.location-card {
    background: #ffffff;
    border-radius: 16px;
    padding: 20px;
    border: 1px solid #e5e7eb;
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
}

.location-card h2 {
    margin: 0 0 16px;
    font-size: 18px;
    color: #111827;
}

.location-form label {
    display: block;
    margin-bottom: 8px;
    font-size: 14px;
    font-weight: 600;
    color: #374151;
}

.location-form input {
    width: 100%;
    box-sizing: border-box;
    padding: 12px 14px;
    border: 1px solid #d1d5db;
    border-radius: 10px;
    outline: none;
    font-size: 14px;
}

.location-form input:focus {
    border-color: #2563eb;
}

.form-buttons {
    display: flex;
    gap: 10px;
    margin-top: 14px;
}

.location-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.location-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    padding: 12px 14px;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    background: #f9fafb;
}

.location-name {
    font-weight: 600;
    color: #111827;
    word-break: break-word;
}

.location-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
}

.location-actions form {
    margin: 0;
}

.btn-primary,
.btn-secondary,
.btn-edit,
.btn-delete {
    border: none;
    text-decoration: none;
    border-radius: 9px;
    padding: 9px 12px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    white-space: nowrap;
}

.btn-primary {
    background: #2563eb;
    color: white;
}

.btn-secondary {
    background: #e5e7eb;
    color: #111827;
}

.btn-edit {
    background: #6ff21eff;
    color: white;
}

.btn-delete {
    background: #dc2626;
    color: white;
}

.alert {
    padding: 12px 14px;
    border-radius: 12px;
    margin-bottom: 16px;
    font-size: 14px;
    font-weight: 600;
}

.alert-success {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.alert-danger {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

.empty-box {
    padding: 16px;
    border-radius: 12px;
    background: #f9fafb;
    color: #6b7280;
    border: 1px dashed #d1d5db;
}

@media (max-width: 900px) {
    .location-grid {
        grid-template-columns: 1fr;
    }

    .location-row {
        align-items: flex-start;
        flex-direction: column;
    }

    .location-actions {
        width: 100%;
        justify-content: flex-start;
        flex-wrap: wrap;
    }
}
body {
    margin: 0;
    background: #f3f4f6;
    display: flex;
    align-items: stretch;
    min-height: 100vh;
}

.sidebar {
    flex: 0 0 215px;
    width: 215px;
    min-width: 215px;
    min-height: 100vh;
}

.page-content {
    flex: 1;
    width: auto;
    margin-left: 0 !important;
    padding: 24px 26px;
    min-width: 0;
}

.location-page {
    padding: 24px 26px;
}
</style>

