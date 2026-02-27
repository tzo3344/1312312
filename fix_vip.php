<?php
// fix_vip.php - 账号权益智能修复工具
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

// 1. 检查登录
session_start();
if (!isset($_SESSION['uid'])) die("请先登录网站后再访问此页面");
$uid = $_SESSION['uid'];

echo "<h2>🛠️ VIP 权益智能修复</h2>";

// 2. 获取本地信息
$user = $db->query("SELECT * FROM users WHERE id=$uid")->fetch_assoc();
$local_live_uid = $user['live_uid'];
$live_key = $user['live_key'];

echo "<p>当前本地记录: <strong>UID {$local_live_uid}</strong></p>";
echo "<p>当前密钥 (Key): " . substr($live_key, 0, 10) . "...</p>";

if (empty($live_key)) die("<h3 style='color:red'>❌ 错误：没有 Key，请先访问直播页生成账号。</h3>");

// 3. 连接直播接口，查验 Key 的真实身份
echo "<hr><h3>1. 正在验证密钥身份...</h3>";

// 定义 API 函数
function debug_call($url, $data) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

// 解密函数
function debug_decrypt($data) {
    global $sys_conf;
    $key = substr(str_pad($sys_conf['live_aes_key'], 16, "\0"), 0, 16);
    $iv = substr(str_pad($sys_conf['live_aes_iv'], 16, "\0"), 0, 16);
    return json_decode(openssl_decrypt($data, 'AES-128-CBC', $key, 0, $iv), true);
}

$api_base = rtrim($sys_conf['live_api_url'], '/');
$login_res = debug_call($api_base . '/api/v1/user/login', ['key' => $live_key]);

if (isset($login_res['data'])) $login_res['data'] = debug_decrypt($login_res['data']);

if (empty($login_res['data']['token'])) {
    echo "<h3 style='color:red'>❌ 密钥已失效！</h3>";
    echo "<p>系统将为您重新注册一个新账号...</p>";
    // 重新注册逻辑...
    exit;
}

$token = $login_res['data']['token'];
if (strpos($token, 'Bearer') === false) $token = 'Bearer ' . $token;

// 获取真实 UID
$info_ch = curl_init();
curl_setopt($info_ch, CURLOPT_URL, $api_base . '/api/v1/user/userinfo');
curl_setopt($info_ch, CURLOPT_RETURNTRANSFER, 1);
curl_setopt($info_ch, CURLOPT_HTTPHEADER, ["Authorization: $token"]);
curl_setopt($info_ch, CURLOPT_SSL_VERIFYPEER, false);
$info_res = json_decode(curl_exec($info_ch), true);
curl_close($info_ch);

if (isset($info_res['data'])) $info_res['data'] = debug_decrypt($info_res['data']);
$real_uid = $info_res['data']['uid'] ?? 0;

echo "<p>✅ 密钥验证成功！</p>";
echo "<p>该密钥对应的真实 LiveUID 是: <strong style='color:blue;font-size:18px;'>$real_uid</strong></p>";

// 4. 修正本地数据库
if ($real_uid != $local_live_uid) {
    echo "<h3 style='color:orange'>⚠️ 检测到身份错位！</h3>";
    echo "<p>本地记录的是 $local_live_uid，但密钥实际属于 $real_uid。</p>";
    echo "<p>正在修正本地记录...</p>";
    $db->query("UPDATE users SET live_uid=$real_uid WHERE id=$uid");
    echo "<p style='color:green'>✅ 修正完成！现在本地已绑定为 $real_uid</p>";
} else {
    echo "<p style='color:green'>✅ 身份一致，无需修正。</p>";
}

// 5. 强制补发 VIP
echo "<hr><h3>2. 正在检查订单并补发 VIP...</h3>";

// 查找最近一笔支付成功的订单
$order = $db->query("SELECT * FROM pay_orders WHERE user_id=$uid AND status=1 ORDER BY id DESC LIMIT 1")->fetch_assoc();

if ($order) {
    echo "<p>找到最近订单: {$order['order_no']} ({$order['vip_level']})</p>";
    echo "<p>正在向 <strong>$real_uid</strong> 发放权益...</p>";
    
    $plans = [
        'day' => 'day', 'week' => 'week', 'month' => 'month', 'quarter' => 'quarter'
    ];
    $level = $plans[$order['vip_level']] ?? 'day';
    
    // 发送授权请求
    $grant_data = [
        "partner_id"      => intval($sys_conf['live_partner_id']),
        "partner_key"     => $sys_conf['live_partner_key'],
        "user_id"         => intval($real_uid),
        "vip_type"        => "live_vip",
        "vip_level"       => $level,
        "camera_group_id" => intval($sys_conf['live_camera_group_id']),
        "remark"          => "FixVIP:{$order['order_no']}"
    ];
    
    $grant_res = debug_call($api_base . '/api/v1/partner/grantVip', $grant_data);
    
    // 同时发视频VIP
    $grant_data['vip_type'] = 'video_vip';
    debug_call($api_base . '/api/v1/partner/grantVip', $grant_data);
    
    if (($grant_res['code'] ?? -1) === 0 || isset($grant_res['expire_time'])) {
        echo "<h2 style='color:green'>🎉 修复成功！</h2>";
        echo "<p>VIP 权益已成功发放给账号 <strong>$real_uid</strong>。</p>";
        echo "<p>请返回直播页，刷新即可观看。</p>";
        echo "<a href='live.php' class='btn' style='padding:10px 20px;background:blue;color:white;text-decoration:none;'>返回直播页</a>";
    } else {
        echo "<h3 style='color:red'>❌ 授权失败</h3>";
        echo "API返回: " . json_encode($grant_res, JSON_UNESCAPED_UNICODE);
    }

} else {
    echo "<p style='color:red'>❌ 未找到支付成功的订单，无法补发。</p>";
}
?>
