<?php

$files = [
    "index.php",
    "devices.php",
    "add_device.php",
    "edit_device.php",
    "add_model.php",
    "add_location.php",
    "dhcp_devices.php",
    "import_dhcp_single.php",
    "import_dhcp_devices.php",
    "assign_device.php",
    "assignments.php",
    "assignment_print.php",
    "maintenance.php",
    "send_maintenance.php",
    "reports.php"
];

$sidebarInclude = '<?php include "sidebar.php"; ?>';

foreach($files as $file){

    if(!file_exists($file)){
        echo "$file bulunamadı, geçildi.<br>";
        continue;
    }

    $content = file_get_contents($file);

    if(strpos($content, 'include "sidebar.php"') !== false){
        echo "$file zaten güncel.<br>";
        continue;
    }

    $newContent = preg_replace(
        '/<div class="sidebar">.*?<\/div>/s',
        $sidebarInclude,
        $content,
        1
    );

    if($newContent === $content){
        echo "$file içinde sidebar bulunamadı.<br>";
        continue;
    }

    copy($file, $file . ".backup");
    file_put_contents($file, $newContent);

    echo "$file güncellendi. Yedek: $file.backup<br>";
}

echo "<hr>";
echo "İşlem tamam. Artık tüm sayfalar ortak sidebar kullanıyor.";
?>