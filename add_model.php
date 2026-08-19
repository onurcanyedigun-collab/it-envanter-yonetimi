<?php
require_once "auth.php";
require_once "config.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$success = $_SESSION["success"] ?? "";
$error = $_SESSION["error"] ?? "";
unset($_SESSION["success"], $_SESSION["error"]);

$editBrand = null;
$editModel = null;

/*
  Ekleme / Güncelleme / Silme İşlemleri
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    // 1. MARKA EKLEME
    if ($action === "add_brand") {
        $brandName = trim($_POST["brand_name"] ?? "");

        if ($brandName === "") {
            $_SESSION["error"] = "Marka adı boş olamaz.";
        } else {
            try {
                $check = $pdo->prepare("SELECT id FROM brands WHERE name = ? LIMIT 1");
                $check->execute([$brandName]);

                if ($check->fetch()) {
                    $_SESSION["error"] = "Bu marka zaten kayıtlı.";
                } else {
                    $stmt = $pdo->prepare("INSERT INTO brands (name) VALUES (?)");
                    $stmt->execute([$brandName]);
                    $_SESSION["success"] = "Marka başarıyla eklendi.";
                }
            } catch (PDOException $e) {
                $_SESSION["error"] = "Marka eklenirken hata oluştu: " . $e->getMessage();
            }
        }
        header("Location: add_model.php");
        exit;
    }

    // 2. MODEL EKLEME
    if ($action === "add_model") {
        $modelName = trim($_POST["model_name"] ?? "");

        if ($modelName === "") {
            $_SESSION["error"] = "Model adı boş olamaz.";
        } else {
            try {
                $check = $pdo->prepare("SELECT id FROM models WHERE name = ? LIMIT 1");
                $check->execute([$modelName]);

                if ($check->fetch()) {
                    $_SESSION["error"] = "Bu model zaten kayıtlı.";
                } else {
                    $stmt = $pdo->prepare("INSERT INTO models (name) VALUES (?)");
                    $stmt->execute([$modelName]);
                    $_SESSION["success"] = "Model başarıyla eklendi.";
                }
            } catch (PDOException $e) {
                $_SESSION["error"] = "Model eklenirken hata oluştu: " . $e->getMessage();
            }
        }
        header("Location: add_model.php");
        exit;
    }

    // 3. MARKA GÜNCELLEME
    if ($action === "update_brand") {
        $brandId = intval($_POST["brand_id"] ?? 0);
        $brandName = trim($_POST["brand_name"] ?? "");

        if ($brandId <= 0 || $brandName === "") {
            $_SESSION["error"] = "Geçersiz işlem.";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE brands SET name = ? WHERE id = ?");
                $stmt->execute([$brandName, $brandId]);
                $_SESSION["success"] = "Marka güncellendi.";
            } catch (PDOException $e) {
                $_SESSION["error"] = "Güncelleme hatası: " . $e->getMessage();
            }
        }
        header("Location: add_model.php");
        exit;
    }

    // 4. MODEL GÜNCELLEME
    if ($action === "update_model") {
        $modelId = intval($_POST["model_id"] ?? 0);
        $modelName = trim($_POST["model_name"] ?? "");

        if ($modelId <= 0 || $modelName === "") {
            $_SESSION["error"] = "Geçersiz işlem.";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE models SET name = ? WHERE id = ?");
                $stmt->execute([$modelName, $modelId]);
                $_SESSION["success"] = "Model güncellendi.";
            } catch (PDOException $e) {
                $_SESSION["error"] = "Güncelleme hatası: " . $e->getMessage();
            }
        }
        header("Location: add_model.php");
        exit;
    }

    // 5. MARKA SİLME
    if ($action === "delete_brand") {
        $brandId = intval($_POST["brand_id"] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM brands WHERE id = ?");
            $stmt->execute([$brandId]);
            $_SESSION["success"] = "Marka silindi.";
        } catch (PDOException $e) {
            $_SESSION["error"] = "Bu marka cihazlarda kullanıldığı için silinemedi.";
        }
        header("Location: add_model.php");
        exit;
    }

    // 6. MODEL SİLME
    if ($action === "delete_model") {
        $modelId = intval($_POST["model_id"] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM models WHERE id = ?");
            $stmt->execute([$modelId]);
            $_SESSION["success"] = "Model silindi.";
        } catch (PDOException $e) {
            $_SESSION["error"] = "Bu model cihazlarda kullanıldığı için silinemedi.";
        }
        header("Location: add_model.php");
        exit;
    }
}

/*
  Düzenleme Modu Verilerini Çekme
*/
if (isset($_GET["edit_brand"])) {
    $bid = intval($_GET["edit_brand"]);
    $stmt = $pdo->prepare("SELECT * FROM brands WHERE id = ? LIMIT 1");
    $stmt->execute([$bid]);
    $editBrand = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (isset($_GET["edit_model"])) {
    $mid = intval($_GET["edit_model"]);
    $stmt = $pdo->prepare("SELECT * FROM models WHERE id = ? LIMIT 1");
    $stmt->execute([$mid]);
    $editModel = $stmt->fetch(PDO::FETCH_ASSOC);
}

/*
  Listeleri Çekme
*/
$brands = $pdo->query("SELECT * FROM brands ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$models = $pdo->query("SELECT * FROM models ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<?php include "sidebar.php"; ?>

<div class="page-content model-page">
    <div class="model-header">
        <div>
            <h1>Marka ve Model Yönetimi</h1>
            <p>Cihazlar için marka ve modelleri bağımsız olarak yönetebilirsin.</p>
        </div>
    </div>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="model-grid">
        <!-- MARKA İŞLEMLERİ KARTI -->
        <div class="model-card">
            <h2><?= $editBrand ? "Marka Düzenle" : "Yeni Marka Ekle" ?></h2>
            <form method="POST" class="model-form">
                <?php if ($editBrand): ?>
                    <input type="hidden" name="action" value="update_brand">
                    <input type="hidden" name="brand_id" value="<?= $editBrand['id'] ?>">
                <?php else: ?>
                    <input type="hidden" name="action" value="add_brand">
                <?php endif; ?>

                <label for="brand_name">Marka Adı</label>
                <input type="text" id="brand_name" name="brand_name" placeholder="Örn: Dell, HP" value="<?= $editBrand ? htmlspecialchars($editBrand['name']) : "" ?>" required>

                <div class="form-buttons">
                    <button type="submit" class="btn-primary"><?= $editBrand ? "Güncelle" : "Marka Ekle" ?></button>
                    <?php if ($editBrand): ?>
                        <a href="add_model.php" class="btn-secondary">Vazgeç</a>
                    <?php endif; ?>
                </div>
            </form>

            <h3 style="margin-top: 24px; font-size: 16px; color: #111827;">Kayıtlı Markalar</h3>
            <div class="model-list" style="max-height: 250px; overflow-y: auto;">
                <?php foreach ($brands as $b): ?>
                    <div class="model-row">
                        <div class="brand-name"><?= htmlspecialchars($b['name']) ?></div>
                        <div class="model-actions">
                            <a href="add_model.php?edit_brand=<?= $b['id'] ?>" class="btn-edit">Düzenle</a>
                            <form method="POST" onsubmit="return confirm('Bu markayı silmek istediğine emin misin?');">
                                <input type="hidden" name="action" value="delete_brand">
                                <input type="hidden" name="brand_id" value="<?= $b['id'] ?>">
                                <button type="submit" class="btn-delete">Sil</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- MODEL İŞLEMLERİ KARTI -->
        <div class="model-card">
            <h2><?= $editModel ? "Model Düzenle" : "Yeni Model Ekle" ?></h2>
            <form method="POST" class="model-form">
                <?php if ($editModel): ?>
                    <input type="hidden" name="action" value="update_model">
                    <input type="hidden" name="model_id" value="<?= $editModel['id'] ?>">
                <?php else: ?>
                    <input type="hidden" name="action" value="add_model">
                <?php endif; ?>

                <label for="model_name">Model Adı</label>
                <input type="text" id="model_name" name="model_name" placeholder="Örn: Latitude 5420" value="<?= $editModel ? htmlspecialchars($editModel['name']) : "" ?>" required>

                <div class="form-buttons">
                    <button type="submit" class="btn-primary"><?= $editModel ? "Güncelle" : "Model Ekle" ?></button>
                    <?php if ($editModel): ?>
                        <a href="add_model.php" class="btn-secondary">Vazgeç</a>
                    <?php endif; ?>
                </div>
            </form>

            <h3 style="margin-top: 24px; font-size: 16px; color: #111827;">Kayıtlı Modeller</h3>
            <div class="model-list" style="max-height: 250px; overflow-y: auto;">
                <?php foreach ($models as $m): ?>
                    <div class="model-row">
                        <div class="brand-name"><?= htmlspecialchars($m['name']) ?></div>
                        <div class="model-actions">
                            <a href="add_model.php?edit_model=<?= $m['id'] ?>" class="btn-edit">Düzenle</a>
                            <form method="POST" onsubmit="return confirm('Bu modeli silmek istediğine emin misin?');">
                                <input type="hidden" name="action" value="delete_model">
                                <input type="hidden" name="model_id" value="<?= $m['id'] ?>">
                                <button type="submit" class="btn-delete">Sil</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<style>
body { margin: 0; background: #f3f4f6; display: flex; align-items: stretch; min-height: 100vh; }
.sidebar { flex: 0 0 215px; width: 215px; min-width: 215px; min-height: 100vh; }
.page-content { flex: 1; width: auto; margin-left: 0 !important; padding: 24px 26px; min-width: 0; }
.model-header { margin-bottom: 22px; }
.model-header h1 { margin: 0; font-size: 28px; font-weight: 700; color: #1f2937; }
.model-header p { margin: 6px 0 0; color: #6b7280; font-size: 14px; }
.model-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; align-items: flex-start; }
.model-card { background: #ffffff; border-radius: 16px; padding: 20px; border: 1px solid #e5e7eb; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06); }
.model-card h2 { margin: 0 0 16px; font-size: 18px; color: #111827; }
.model-form label { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 600; color: #374151; }
.model-form input { width: 100%; box-sizing: border-box; padding: 12px 14px; border: 1px solid #d1d5db; border-radius: 10px; outline: none; font-size: 14px; margin-bottom: 14px; }
.model-form input:focus { border-color: #2563eb; }
.form-buttons { display: flex; gap: 10px; margin-top: 2px; }
.model-list { display: flex; flex-direction: column; gap: 10px; margin-top: 10px; }
.model-row { display: flex; justify-content: space-between; align-items: center; gap: 14px; padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 10px; background: #f9fafb; }
.brand-name { font-weight: 600; color: #111827; font-size: 14px; word-break: break-word; }
.model-actions { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
.model-actions form { margin: 0; }
.btn-primary, .btn-secondary, .btn-edit, .btn-delete { border: none; text-decoration: none; border-radius: 8px; padding: 8px 12px; font-size: 12px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; white-space: nowrap; }
.btn-primary { background: #2563eb; color: white; }
.btn-secondary { background: #e5e7eb; color: #111827; }
.btn-edit { background: #10b981; color: white; }
.btn-delete { background: #dc2626; color: white; }
.alert { padding: 12px 14px; border-radius: 12px; margin-bottom: 16px; font-size: 14px; font-weight: 600; }
.alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
.alert-danger { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
@media (max-width: 900px) {
    body { display: block; }
    .sidebar { width: 100%; min-width: 100%; min-height: auto; }
    .page-content { width: 100%; padding: 16px; }
    .model-grid { grid-template-columns: 1fr; }
}
</style>