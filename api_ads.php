<?php
// api_ads.php - 广告API接口 (部署在 saobi5.com)
header('Content-Type: application/json; charset=utf-8');
// ★★★ 核心关键：允许跨域访问 (允许播放器域名请求数据) ★★★
header("Access-Control-Allow-Origin: *"); 
header("Access-Control-Allow-Methods: GET, POST");

require_once 'load_config.php'; // 这里是主站，可以正常连数据库

$ads = [
    'preroll' => null,
    'pause'   => null,
    'marquee' => null,
    'corner'  => null,
    'postroll'=> null,
    'buffer'  => null,
    'loading_text' => null,
    'redirect' => null,
    'next_video' => null // ★ 新增：下一部视频信息
];

// ★★★ 核心修改：接收配置ID (pid) ★★★
$pid = isset($_GET['pid']) ? intval($_GET['pid']) : 1;
if ($pid <= 0) $pid = 1;

// 查询开启的广告 (按配置ID过滤)
$sql = "SELECT * FROM player_ads WHERE status = 1 AND profile_id = $pid";
$result = $db->query($sql);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        // ★★★ 修复：强制补全链接协议头，防止跳转变成相对路径 ★★★
        $link = $row['link'];
        if (!empty($link) && strpos($link, 'http') !== 0 && strpos($link, '//') !== 0) {
            $link = 'http://' . $link;
        }

        $ads[$row['type']] = [
            'content'  => $row['content'],
            'link'     => $link,
            'duration' => intval($row['duration']),
            'color'    => $row['color'],
            'position' => $row['position'],
            'size'     => intval($row['size'])
        ];
    }
}

// ... (保留下一部视频匹配逻辑) ...
$curr_url = isset($_GET['curr_url']) ? trim($_GET['curr_url']) : '';
if (!empty($curr_url)) {
    // ... (此处省略下一部匹配代码，与之前保持一致即可) ...
}

echo json_encode(['code' => 1, 'data' => $ads]);
exit;
?>