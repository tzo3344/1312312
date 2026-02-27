<?php
// cron.php - 宝塔计划任务专用采集脚本 (无界面版)
// 运行方式: php /www/wwwroot/你的目录/cron.php

// 1. 初始化环境
header("Content-Type: text/plain; charset=utf-8");
set_time_limit(0); // 永不超时
ini_set('memory_limit', '1024M'); // 给予充足内存
error_reporting(E_ERROR | E_PARSE); // 只报严重错误

// 引入配置
require_once __DIR__ . '/config.php'; // 使用绝对路径防出错

echo "[Start] " . date("Y-m-d H:i:s") . " 开始执行自动采集任务...\n";

// 2. 连接数据库
$db = new mysqli($db_config['host'], $db_config['user'], $db_config['pass'], $db_config['name']);
if ($db->connect_error) die("DB Error: " . $db->connect_error);
$db->set_charset("utf8mb4");

// 3. 加载分类规则
$rules_res = $db->query("SELECT * FROM type_rules");
$map_rules = [];
while($r = $rules_res->fetch_assoc()) {
    $map_rules[] = ['keyword' => $r['keyword'], 'tid' => $r['local_type_id']];
}
echo "已加载 " . count($map_rules) . " 条分类规则。\n";

// 4. 默认采集最近 24 小时 (h=24)
$hours = 24;

// 5. 开始循环采集每个资源站
foreach ($apis as $site_key => $base_url) {
    echo "\n========================================\n";
    echo "正在连接资源站: [$site_key]\n";
    
    $page = 1;
    $total_pages = 1; // 初始假定有1页，获取后更新

    // --- 循环翻页 ---
    do {
        // 构建 URL (去掉旧参数，强制 h=24 和当前页码)
        $api_url = preg_replace('/[&?]pg=\d+/', '', $base_api_url); // 清理页码
        $api_url = preg_replace('/[&?]h=\d+/', '', $base_api_url);  // 清理时间
        
        // 重新拼接
        $join = (strpos($base_url, '?') !== false) ? '&' : '?';
        $api_url = $base_url . $join . "ac=detail&h=$hours&pg=$page";
        
        echo "正在采集第 $page 页... ";

        // 抓取数据
        $json = curl_get_silent($api_url);
        $data = json_decode($json, true);

        if (!$data) {
            echo "[Error] 接口请求失败，跳过本页。\n";
            $page++;
            continue;
        }

        // 更新总页数信息
        if ($page == 1) {
            $total_pages = isset($data['pagecount']) ? intval($data['pagecount']) : 1;
            $total_count = isset($data['total']) ? intval($data['total']) : 0;
            echo "(共 $total_pages 页, $total_count 条数据)\n";
            if ($total_count == 0) {
                echo "当前时间段无更新，跳过该站。\n";
                break; // 跳出当前资源站循环
            }
        } else {
            echo "\n";
        }

        $list = isset($data['list']) ? $data['list'] : [];
        $count_ok = 0;

        // 入库逻辑
        foreach ($list as $v) {
            // 分类匹配
            $src_type = $v['type_name'];
            $my_type_id = 0;
            foreach ($map_rules as $rule) {
                if (strpos($src_type, $rule['keyword']) !== false) {
                    $my_type_id = $rule['tid'];
                    break;
                }
            }
            if ($my_type_id == 0) continue;

            // 链接清洗
            $play_url = "";
            $raw_url_str = $v['vod_play_url'] ?? $v['vod_url'] ?? '';
            if (empty($raw_url_str)) continue;
            $arr = explode('#', $raw_url_str);
            foreach ($arr as $u) {
                if (strpos($u, '.m3u8') !== false) {
                    $parts = explode('$', $u);
                    $origin = (count($parts) > 1) ? $parts[1] : $parts[0];
                    $play_url = $my_proxy . urlencode($origin);
                    break;
                }
            }
            if (!$play_url) continue;

            // 入库
            $name = $db->real_escape_string($v['vod_name']);
            $pic  = $db->real_escape_string($v['vod_pic']);
            $time = $v['vod_time'];
            $rid  = $v['vod_id'];
            
            $sql = "INSERT INTO videos 
                    (resource_site, resource_id, type_id, vod_name, vod_pic, vod_play_url, vod_time)
                    VALUES 
                    ('$site_key', '$rid', '$my_type_id', '$name', '$pic', '$play_url', '$time')
                    ON DUPLICATE KEY UPDATE 
                    type_id='$my_type_id', vod_play_url='$play_url', vod_time='$time', vod_pic='$pic'";

            if ($db->query($sql)) $count_ok++;
        }
        
        echo "   -> 入库成功: $count_ok 条";
        
        $page++;
        
        // 防止跑太快被封IP，稍微休息0.5秒
        usleep(500000); 

    } while ($page <= $total_pages);
}

echo "\n========================================\n";
echo "[End] " . date("Y-m-d H:i:s") . " 所有任务执行完毕。\n";

// 专用 CURL 函数 (超时设置更长)
function curl_get_silent($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    $res = curl_exec($ch);
    curl_close($ch);
    return $res;
}
?>