<?php
// api_watermark.php - V5.0 (Dynamic URL Matching)
// 放在主站根目录
// 核心逻辑：完全放弃 ID 匹配，改为“URL 关键词”实时匹配。
// 只要播放地址里包含了您在后台设置的“标识”，遮罩就会自动出现。

require_once 'load_config.php';
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=utf-8");

// 1. 获取传入的播放地址 (这是唯一需要的参数)
$url = isset($_GET['url']) ? urldecode($_GET['url']) : '';

// 如果没有 URL，直接退回
if (empty($url)) {
    echo json_encode(['code' => 0, 'msg' => 'Empty URL']);
    exit;
}

$matched_flag = '';

// 2. 从数据库获取所有已设置的“资源标识” (去重)
// 比如您后台加了: ffzy, lz, kuyun
$sql = "SELECT DISTINCT source_flag FROM watermark_rules";
$res = $db->query($sql);

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $db_flag = trim($row['source_flag']);
        
        // 跳过空标识
        if (empty($db_flag)) continue;

        // ★★★ 核心判断：播放地址是否包含这个标识？ ★★★
        // stripos 是不区分大小写的查找
        // 例如：URL是 "https://vip.ffzy.com/123.m3u8"，标识是 "ffzy" -> 命中！
        if (stripos($url, $db_flag) !== false) {
            $matched_flag = $db_flag;
            break; // 只要匹配到一个，就停止，避免冲突
        }
    }
}

// 3. 如果找到了匹配的标识，取出该标识下的所有遮罩规则
if (!empty($matched_flag)) {
    $safe_flag = $db->real_escape_string($matched_flag);
    
    // 获取该标识对应的所有遮罩位置 (左上、右下等)
    $rule_sql = "SELECT * FROM watermark_rules WHERE source_flag = '$safe_flag'";
    $rule_res = $db->query($rule_sql);
    
    $rules_list = [];
    if ($rule_res && $rule_res->num_rows > 0) {
        while ($row = $rule_res->fetch_assoc()) {
            $rules_list[] = $row;
        }
        
        // 返回规则给播放器
        echo json_encode([
            'code' => 1, 
            'match_mode' => 'URL_KEYWORD', // 模式：URL关键词匹配
            'matched_keyword' => $matched_flag, // 命中的关键词
            'rules' => $rules_list 
        ]);
        exit;
    }
}

// 没有匹配到任何规则
echo json_encode(['code' => 0, 'msg' => 'No Rule Matched', 'url' => $url]);
?>