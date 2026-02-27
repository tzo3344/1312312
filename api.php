<?php
// api.php - V130.14 (防崩溃版：优先保证采集成功，IP记录失败不报错)
// 功能：输出视频数据 + 容错式IP记录

// ================= 1. 初始化 =================
// 屏蔽所有报错显示，防止破坏JSON格式导致采集失败
error_reporting(0); 
ini_set('display_errors', 0);

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: *");
// 强制声明返回JSON，解决部分采集器不识别问题
header("Content-Type: application/json; charset=utf-8");

$request_uri = $_SERVER['REQUEST_URI'] ?? '';
$request_path = parse_url($request_uri, PHP_URL_PATH);
$user_agent   = $_SERVER['HTTP_USER_AGENT'] ?? '';

// 清空缓冲区，确保没有多余空格
while (ob_get_level()) ob_end_clean();
if(substr_count($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip')) ob_start("ob_gzhandler"); else ob_start();

date_default_timezone_set('PRC');
require_once 'load_config.php'; 

// 数据库连接保护
if (!isset($db)) {
    require_once 'config.php';
    $link = @mysqli_connect($db_config['host'], $db_config['user'], $db_config['pass'], $db_config['name']);
    if (!$link) {
        // 数据库连不上时，返回标准JSON错误，而不是PHP错误
        die(json_encode(['code'=>0, 'msg'=>'DB Connect Error']));
    }
    mysqli_set_charset($link, "utf8mb4");
} else {
    $link = $db; 
}

// ================= 2. 格式判断 =================
$out = 'json_mac'; 
if (preg_match('#/at/?$#i', $request_path) || preg_match('#/xml/?$#i', $request_path)) { $out = 'xml'; }
if (stripos($user_agent, 'TVBox') !== false || stripos($user_agent, 'XiaoYa') !== false || stripos($user_agent, 'kodi') !== false || stripos($user_agent, 'android') !== false) { $out = 'xml'; }
if ((isset($_GET['from']) && $_GET['from'] === 'iycms') || strpos($request_uri, 'iycms') !== false) { $out = 'json_iy'; }

// ================= 3. IP 自动感应 (防崩溃逻辑) =================
function get_real_ip() {
    return $_SERVER["HTTP_CF_CONNECTING_IP"] ?? (explode(',', $_SERVER["HTTP_X_FORWARDED_FOR"] ?? '')[0] ?? $_SERVER["REMOTE_ADDR"] ?? '0.0.0.0');
}
$client_ip = get_real_ip();
$ip_record_id = 0; 

// 使用 try-catch 思想的逻辑，确保这里出错不会影响后面输出
try {
    // 读取开关
    $ip_auth_enable = '0';
    $conf_res = @mysqli_query($link, "SELECT config_value FROM system_config WHERE config_key='ip_auth_enable' LIMIT 1");
    if ($conf_res && mysqli_num_rows($conf_res) > 0) {
        $ip_auth_enable = mysqli_fetch_assoc($conf_res)['config_value'];
    }

    // 尝试记录/查询IP
    $stmt = @mysqli_prepare($link, "SELECT id FROM ip_whitelist WHERE ip = ? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $client_ip);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($row = mysqli_fetch_assoc($res)) {
            $ip_record_id = $row['id'];
        } else {
            // IP不存在，且没开启强制鉴权，则自动插入
            if ($ip_auth_enable !== '1') {
                $stmt_ins = @mysqli_prepare($link, "INSERT INTO ip_whitelist (ip, note, created_at, end_time) VALUES (?, '自动感应访客', NOW(), '2099-12-31 00:00:00')");
                if ($stmt_ins) {
                    mysqli_stmt_bind_param($stmt_ins, "s", $client_ip);
                    if (mysqli_stmt_execute($stmt_ins)) {
                        $ip_record_id = mysqli_insert_id($link);
                    }
                    $stmt_ins->close();
                }
            }
        }
        $stmt->close();
    }
} catch (Exception $e) {
    // 这里的任何错误都忽略，保证采集正常
}

// 强制鉴权拦截 (仅当明确开启且IP不在库中时)
if ($ip_auth_enable === '1' && $ip_record_id === 0) {
    if ($client_ip !== '127.0.0.1' && $client_ip !== '::1' && $client_ip !== $_SERVER['SERVER_ADDR']) {
        die(json_encode(["code"=>0, "msg"=>"IP Access Denied: $client_ip"])); 
    }
}

// ================= 4. 数据查询 =================
$pg  = max(1, (int)($_GET['pg'] ?? 1));
$t   = (int)($_GET['t'] ?? 0);
$h   = (int)($_GET['h'] ?? 0);
$wd  = trim($_GET['wd'] ?? '');
$ids = trim($_GET['ids'] ?? '');

$class = [];
$c_res = @mysqli_query($link, "SELECT type_id, type_name FROM my_types ORDER BY type_id");
if($c_res) { while ($r = mysqli_fetch_assoc($c_res)) { $class[] = ["type_id" => (int)$r['type_id'], "type_name" => $r['type_name']]; } }

$where = "WHERE 1=1";
if ($t > 0) $where .= " AND type_id = $t";
if ($wd !== '') $where .= " AND vod_name LIKE '%" . mysqli_real_escape_string($link, $wd) . "%'";
if ($h > 0) $where .= " AND vod_time >= DATE_SUB(NOW(), INTERVAL $h HOUR)";
if ($ids !== '') {
    $id_arr = array_filter(array_map('intval', explode(',', $ids)));
    if (!empty($id_arr)) $where .= " AND id IN (" . implode(',', $id_arr) . ")";
}

$total_res = @mysqli_query($link, "SELECT COUNT(*) FROM videos $where");
$total = $total_res ? (int)mysqli_fetch_row($total_res)[0] : 0;
$limit = 20;
$pagecount = ceil($total / $limit);
$offset = ($pg - 1) * $limit;

// ================= 5. 辅助函数 =================
function extract_real_url($raw_url, $protocol, $current_host) {
    $real_source = $raw_url;
    if (strpos($raw_url, 'proxy.php') !== false) {
        $parts = explode('url=', $raw_url);
        if (count($parts) > 1) { $real_source = urldecode($parts[1]); }
    }
    if (strpos($real_source, 'http') === false) {
        $real_source = $protocol . $current_host . '/' . ltrim($real_source, '/');
    }
    return $real_source;
}

// ================= 6. 列表构建 =================
$list = [];
if ($total > 0) {
    $sql = "SELECT id, vod_name, type_id, vod_pic, vod_remarks, vod_time, vod_play_url, vod_content, vod_director, vod_actor, vod_area, vod_lang, vod_year 
            FROM videos $where ORDER BY vod_time DESC LIMIT $offset, $limit";
    $v_res = mysqli_query($link, $sql);
    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https://" : "http://";
    $current_host = $_SERVER['HTTP_HOST'];

    while ($v = mysqli_fetch_assoc($v_res)) {
        $tname = '';
        foreach ($class as $c) { if ($c['type_id'] == $v['type_id']) { $tname = $c['type_name']; break; } }
        $db_play_url = $v['vod_play_url'];
        $final_play_str = "";

        if (strpos($db_play_url, '#') !== false || strpos($db_play_url, '$') !== false) {
            $episodes = explode('#', $db_play_url);
            $new_episodes = [];
            foreach ($episodes as $ep) {
                $parts = explode('$', $ep);
                if (count($parts) > 1) {
                    $ep_name = $parts[0]; $ep_url = $parts[1];
                    $clean_url = extract_real_url($ep_url, $protocol, $current_host);
                    $new_episodes[] = $ep_name . '$' . $clean_url;
                } else {
                    $clean_url = extract_real_url($parts[0], $protocol, $current_host);
                    $new_episodes[] = '正片$' . $clean_url;
                }
            }
            $final_play_str = implode('#', $new_episodes);
        } else {
            $clean_url = extract_real_url($db_play_url, $protocol, $current_host);
            $final_play_str = "在线播放$" . $clean_url;
        }

        $item = [
            "vod_id"        => (int)$v['id'],
            "vod_name"      => $v['vod_name'],
            "type_id"       => (int)$v['type_id'],
            "type_name"     => $tname,
            "vod_pic"       => $v['vod_pic'],
            "vod_time"      => $v['vod_time'],
            "vod_remarks"   => $v['vod_remarks'] ?: '',
            "vod_play_from" => "988m3u8", // 播放器标识
            "vod_play_url"  => $final_play_str,
            "vod_content"   => $v['vod_content'] ?: '',
            "vod_area"      => $v['vod_area'] ?: '未知',
            "vod_lang"      => $v['vod_lang'] ?: '国语',
            "vod_year"      => $v['vod_year'] ?: '',
            "vod_director"  => $v['vod_director'] ?: '',
            "vod_actor"     => $v['vod_actor'] ?: ''
        ];
        $list[] = $item;
    }
}

// ================= 7. 输出构建 =================
if ($out === 'xml') {
    header('Content-Type: text/xml; charset=utf-8');
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\r\n";
    $xml .= '<rss version="5.1">' . "\r\n";
    $xml .= "<list page=\"$pg\" pagecount=\"$pagecount\" pagesize=\"$limit\" recordcount=\"$total\">\r\n";
    foreach ($list as $v) {
        $xml_play_url = $v['vod_play_url'];
        if (substr_count($xml_play_url, '$') === 1 && strpos($xml_play_url, '在线播放$') === 0) {
            $xml_play_url = explode('$', $xml_play_url)[1];
        }
        $xml .= "<video>\r\n";
        $xml .= "<last>{$v['vod_time']}</last><id>{$v['vod_id']}</id><tid>{$v['type_id']}</tid>";
        $xml .= "<name><![CDATA[{$v['vod_name']}]]></name><type>{$v['type_name']}</type><pic>{$v['vod_pic']}</pic>";
        $xml .= "<note><![CDATA[{$v['vod_remarks']}]]></note>";
        $xml .= "<dl><dd flag=\"988m3u8\"><![CDATA[$xml_play_url]]></dd></dl>";
        $xml .= "</video>\r\n";
    }
    $xml .= "</list>\r\n<class>\r\n";
    foreach ($class as $c) { $xml .= "<ty id=\"{$c['type_id']}\">{$c['type_name']}</ty>\r\n"; }
    $xml .= "</class>\r\n</rss>";
    $output = $xml;
} elseif ($out === 'json_iy') {
    header('Content-Type: application/json; charset=utf-8');
    $data = ["code" => 1, "msg"  => "iycms_json", "page" => ["page" => (int)$pg, "pagecount" => (int)$pagecount, "pagesize" => (int)$limit, "recordcount" => (int)$total], "type" => $class, "data" => $list];
    $output = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} else {
    header('Content-Type: application/json; charset=utf-8');
    $data = ["code" => 1, "msg" => "ok", "page" => (string)$pg, "pagecount" => (int)$pagecount, "limit" => (string)$limit, "total" => (int)$total, "list" => $list, "class" => $class];
    $output = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

// ================= 8. 流量统计 (允许失败) =================
if ($ip_record_id > 0) {
    $bytes = strlen($output);
    
    // ★★★ 增强版：捕获来源域名 (支持 Referer 和 Origin) ★★★
    $ref = $_SERVER['HTTP_REFERER'] ?? $_SERVER['HTTP_ORIGIN'] ?? '';
    $domain_sql = "";
    if (!empty($ref)) {
        $host = parse_url($ref, PHP_URL_HOST);
        // 如果 parse_url 失败（例如没有 http://），尝试简单正则提取
        if (!$host && preg_match('/^(?:https?:\/\/)?([^\/]+)/i', $ref, $matches)) {
            $host = $matches[1];
        }
        
        if ($host) {
            // 去除端口号 (如 www.111.com:8080 -> www.111.com)
            $host = explode(':', $host)[0];
            $safe_host = mysqli_real_escape_string($link, $host);
            $domain_sql = ", domain='$safe_host'";
        }
    }
    
    @mysqli_query($link, "UPDATE ip_whitelist SET total_traffic=total_traffic+$bytes, today_traffic=today_traffic+$bytes, last_req_time=NOW() $domain_sql WHERE id=$ip_record_id");
}

echo $output;
exit;
?>