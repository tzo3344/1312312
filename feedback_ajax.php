<?php
// feedback_ajax.php - 接收用户反馈
require_once 'load_config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. 获取 IP
    $ip = $_SERVER['REMOTE_ADDR'];
    if (isset($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP']; // 如果用了 Cloudflare
    }
    $ip = $db->real_escape_string($ip);

    // 2. 获取数据
    $speed = intval($_POST['speed']); // 页面加载耗时 (ms)
    $v_status = $db->real_escape_string($_POST['video_status']); // 视频状态 (流畅/卡顿)
    $content = $db->real_escape_string($_POST['content']); // 文字反馈
    $url = $db->real_escape_string($_POST['url']); // 当前页面

    // 3. 简单的防刷限制 (可选: 限制同一IP 1分钟内只能发1次)
    // ... 这里省略复杂逻辑，直接入库

    // ★★★ 修复：自动建表，防止因表不存在导致提交失败 ★★★
    $db->query("CREATE TABLE IF NOT EXISTS `site_feedback` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `user_ip` varchar(50) DEFAULT '',
      `page_speed` int(11) DEFAULT 0,
      `video_status` varchar(50) DEFAULT '',
      `content` text,
      `url` varchar(255) DEFAULT '',
      `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 4. 插入数据库
    $sql = "INSERT INTO site_feedback (user_ip, page_speed, video_status, content, url, created_at) 
            VALUES ('$ip', $speed, '$v_status', '$content', '$url', NOW())";
    
    if ($db->query($sql)) {
        echo json_encode(['code' => 1, 'msg' => '感谢您的反馈！']);
    } else {
        echo json_encode(['code' => 0, 'msg' => '提交失败，请重试']);
    }
}
?>