<?php
// check_db.php - 查看数据库里有哪些表
require_once 'load_config.php'; // 引入你的数据库连接配置

echo "<h3>数据库里的所有表：</h3><hr>";
$result = $db->query("SHOW TABLES");
if ($result) {
    while ($row = $result->fetch_array()) {
        $tableName = $row[0];
        // 如果表名里包含 ad, banner, slide 等字眼，标红显示
        if (strpos($tableName, 'ad') !== false || strpos($tableName, 'banner') !== false) {
            echo "<strong style='color:red; font-size:18px;'>Found: " . $tableName . " (可能是这个!)</strong><br>";
        } else {
            echo $tableName . "<br>";
        }
    }
} else {
    echo "读取失败，请检查 load_config.php 是否正确加载";
}
?>