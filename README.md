



Markdown
# 🖥️ BT Envanter Yönetim Sistemi (IT Inventory Management)

Kurumsal ölçekte bilgi teknolojileri (BT) donanım varlıklarını, zimmet süreçlerini, cihaz bakım geçmişlerini ve ağ entegrasyonlarını tek bir merkezden yönetmek için geliştirilmiş kapsamlı bir **IT Envanter Takip ve Yönetim Sistemi**'dir.

---

## 📌 Özellikler

- 📦 **Cihaz & Varlık Yönetimi:** Donanımların (masaüstü, laptop, monitör, yazıcı, ağ cihazları vb.) teknik özellikleri, seri numaraları, konum ve durum bilgileriyle sisteme kaydedilmesi ve güncellenmesi.
- 👤 **Zimmet Takip Modülü:** Cihazların personele atanması, teslim alma / geri alma süreçleri ve resmi zimmet/teslim tutanağı oluşturup yazdırma (PDF / Yazdırma formatı).
- 🛠️ **Bakım ve Onarım Yönetimi:** Arızalı veya periyodik bakıma gönderilen cihazların servis süreçlerinin takibi ve bakım tamamlama kayıtları.
- 🌐 ** Entegrasyon & DHCP Tarama:** Ağ üzerindeki DHCP kira (lease) tabloları ve  ağa bağlı aktif cihazların otomatik/manuel tespiti ve envantere tek tıkla aktarılması (`import_dhcp`).
- 🖥️ **Uzak Bağlantı (VNC Entegrasyonu):** Kayıtlı cihazlara tek tıkla doğrudan VNC protokolü üzerinden uzaktan yönetim desteği.
- 📊 **Raporlama & Excel Dışa Aktarma:** Envanter ve zimmet listelerinin dinamik filtrelenmesi, analitik raporların oluşturulması ve `.xlsx` / `.csv` formatında dışa aktarımı.
- 📝 **Aktivite ve Olay Günlükleri (Audit Log):** Sistemde yapılan tüm cihaz ekleme, güncelleme, silme ve zimmet hareketlerinin ayrıntılı geçmiş kaydı.
- 🔒 **Güvenli Kimlik Doğrulama:** Oturum yönetimi ve yetkilendirme altyapısı.

---

## 🛠️ Kullanılan Teknolojiler

- **Backend:** PHP (8.x uyumlu)
- **Veritabanı:** MySQL / MariaDB (`it_envanter.sql`)
- **Frontend:** HTML5, CSS3, JavaScript, AJAX
- **Protokol / Entegrasyonlar:**  VNC (Virtual Network Computing), DHCP Lease Parser

---

## 📂 Proje Dizin Yapısı


envanter/
├── config.php                  # Veritabanı ve genel sistem yapılandırması
├── auth.php                    # Oturum ve kimlik doğrulama kontrolleri
├── login.php / logout.php      # Giriş ve çıkış işlemleri
├── index.php                   # Ana gösterge paneli (Dashboard)
├── devices.php                 # Cihaz listesi ve yönetim ekranı
├── add_device.php              # Yeni cihaz ekleme
├── edit_device.php             # Cihaz düzenleme
├── delete_device.php           # Cihaz silme
├── assignments.php             # Zimmet yönetimi ve listeleme
├── assign_device.php           # Cihaz zimmetleme işlemi
├── assignment_print.php        # Zimmet teslim / iade tutanağı yazdırma
├── maintenance.php             # Bakım ve arıza takip ekranı
├── send_to_maintenance.php     # Cihazı servise/bakıma gönderme
├── complete_maintenance.php    # Bakım tamamlama
├── dhcp_devices.php            # Ağdaki DHCP cihazlarını görüntüleme
├── import_dhcp_devices.php     # DHCP cihazlarını envantere aktarma
├── vnc_config.php              # Uzak masaüstü VNC ayarları
├── connect_vnc.php             # Cihaza VNC bağlantısı başlatma
├── export_excel.php            # Verileri Excel formatında dışa aktarma
├── activity_log.php / logs.php # Sistem hareketleri ve log kayıtları
├── it_envanter.sql             # Veritabanı şeması ve başlangıç verileri
└── logo/                       # Arayüz ve şirket logoları
🚀 Kurulum ve Çalıştırma
Gereksinimler
Web Sunucusu: Apache / Nginx (XAMPP, WampServer veya MAMP)

PHP Sürümü: 7.4+ veya 8.x

MySQL / MariaDB

Adım Adım Kurulum
Projeyi Klonlayın:

Bash
git clone [https://github.com/kullaniciadi/envanter.git](https://github.com/kullaniciadi/envanter.git)
(Dosyaları web sunucunuzun kök dizinine taşıyın, örn: htdocs/envanter veya /var/www/html/envanter)

Veritabanını İçe Aktarın:

phpMyAdmin veya MySQL CLI açın.

it_envanter adında yeni bir veritabanı oluşturun.

Proje ana dizinindeki it_envanter.sql dosyasını bu veritabanına içe aktarın (Import).

Veritabanı ve Ağ Ayarlarını Yapılandırın:

config.php dosyasını açarak veritabanı bağlantı bilgilerinizi güncelleyin:

PHP
$host = "localhost";
$user = "root";
$pass = "root";
$db   = "it_envanter";

Projeyi Başlatın:

Tarayıcınızdan http://localhost/envanter adresine giderek giriş yapabilirsiniz.

📄 Lisans
Bu proje kişisel / kurumsal kullanım ve portfolyo amacıyla geliştirilmiştir.


README.md
README.md görüntüleniyor.
