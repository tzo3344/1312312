<?php
// debug_vip.php - 直播权限深度诊断工具 (V3.0 - 智能ID识别版)
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

// 1. 尝试获取用户身份
session_start();
$input_id = 0;

if (isset($_GET['uid'])) {
    $input_id = intval($_GET['uid']);
} elseif (isset($_SESSION['uid'])) {
    $input_id = intval($_SESSION['uid']);
}

// 显示输入表单
if ($input_id <= 0) {
    echo "<!DOCTYPE html><html><head><title>诊断工具</title><meta name='viewport' content='width=device-width, initial-scale=1'></head><body style='font-family:sans-serif;padding:20px;'>";
    echo "<h2>🕵️‍♂️ 直播权限深度诊断</h2>";
    echo "<div style='padding:20px; border:1px solid #ddd; background:#f5f5f5; border-radius:8px; max-width:500px;'>";
    echo "<p><strong>⚠️ 请输入用户 ID</strong></p>";
    echo "<form method='get' action='debug_vip.php'>";
    echo "<input type='number' name='uid' placeholder='输入 本地ID 或 直播ID' required style='padding:8px;width:200px;'> ";
    echo "<button type='submit' style='padding:8px 15px;background:#007bff;color:white;border:none;border-radius:4px;cursor:pointer;'>开始诊断</button>";
    echo "</form>";
    echo "</div></body></html>";
    exit;
}

// 2. 智能查找用户 (核心修改)
// 先按本地 ID 查
$user = $db->query("SELECT * FROM users WHERE id=$input_id")->fetch_assoc();
$search_type = "本地ID";

// 如果没查到，尝试按 直播ID (live_uid) 查
if (!$user) {
    $user = $db->query("SELECT * FROM users WHERE live_uid=$input_id")->fetch_assoc();
    $search_type = "直播ID";
}

if (!$user) {
    die("<h3>❌ 错误：在本地数据库中找不到 ID={$input_id} 的用户。</h3><p>请确认：<br>1. 您输入的是网站注册的 ID 吗？<br>2. 或者该用户是否还未在本地生成记录？</p>");
}

$uid = $user['id']; // 获取真实的本地 ID
$local_key = $user['live_key'] ?? '';
$local_live_uid = $user['live_uid'] ?? 0;

// 3. 获取配置
$api_config = [
    'base_url'    => $sys_conf['live_api_url']     ?? 'https://api.xldoet.com',
    'partner_key' => $sys_conf['live_partner_key'] ?? '38fa8010',
    'partner_id'  => $sys_conf['live_partner_id']  ?? 8, 
    'aes_key'     => !empty($sys_conf['live_aes_key']) ? $sys_conf['live_aes_key'] : 'wAbhMRWLMjxh5YI3',
    'aes_iv'      => !empty($sys_conf['live_aes_iv'])  ? $sys_conf['live_aes_iv']  : 'wAbhMRWLMjxh5YI3',
];

echo "<!DOCTYPE html><html><head><title>诊断报告</title><meta name='viewport' content='width=device-width, initial-scale=1'></head><body style='font-family:sans-serif;padding:20px;line-height:1.6;'>";
echo "<h2>🕵️‍♂️ 直播权限深度诊断报告</h2>";
echo "<div style='background:#eef;padding:10px;border-radius:5px;margin-bottom:20px;'>";
echo "<strong>识别模式：</strong> 通过 [{$search_type}] 找到用户<br>";
echo "<strong>本地用户名：</strong> {$user['username']} (本地UID: $uid)<br>";
echo "<strong>直播 LiveUID：</strong> $local_live_uid<br>";
echo "<strong>本地 LiveKey：</strong> " . ($local_key ? substr($local_key, 0, 10).'...' : '<span style="color:red">无</span>') . "<br>";
echo "</div>";

if (empty($local_key)) {
    echo "<h3 style='color:red'>❌ 致命错误：本地没有 Key</h3>";
    echo "<p>该用户从未进入过直播间，或者注册失败。</p>";
    echo "<p><strong>建议操作：</strong>请让用户重新访问直播页面，或者点击下方按钮尝试修复。</p>";
    echo "<a href='live.php?refresh=1' target='_blank' style='display:inline-block;padding:10px 20px;background:green;color:white;text-decoration:none;border-radius:5px;'>👉 尝试自动修复 (跳转)</a>";
    exit;
}

// 4. 尝试登录远程接口
echo "<h3>1. 连接直播接口 (Login)...</h3>";
$login_res = call_api('/api/v1/user/login', 'POST', ['key' => $local_key]);

if (isset($login_res['data']) && is_string($login_res['data'])) {
    $login_res['data'] = api_decrypt($login_res['data']);
}

if (empty($login_res['data']['token'])) {
    echo "<h3 style='color:red'>❌ 登录失败！Key 可能已失效</h3>";
    echo "<div style='background:#eee;padding:10px;font-size:12px;'>API返回: " . json_encode($login_res, JSON_UNESCAPED_UNICODE) . "</div>";
    echo "<br><a href='live.php?refresh=1' target='_blank' style='display:inline-block;padding:10px 20px;background:#f0ad4e;color:white;text-decoration:none;border-radius:5px;'>👉 Key 已失效，点此强制刷新</a>";
    exit;
}

$token = $login_res['data']['token'];
if (strpos($token, 'Bearer') === false) $token = 'Bearer ' . $token;
echo "<span style='color:green'>✅ 远程登录成功！Token 获取正常。</span><br>";

// 5. 查询远程 VIP 状态
echo "<h3>2. 查询远程 VIP 状态 (UserInfo)...</h3>";
$info_res = call_api('/api/v1/user/userinfo', 'GET', [], $token);
if (isset($info_res['data']) && is_string($info_res['data'])) {
    $info_res['data'] = api_decrypt($info_res['data']);
}

$remote_data = $info_res['data'];
$is_vip = $remote_data['is_vip'] ?? 0;
$is_live_vip = $remote_data['is_live_vip'] ?? 0;

echo "<div style='background:#f9f9f9; padding:15px; border-left:4px solid #2196F3; border-radius:4px;'>";
echo "<strong>远程昵称:</strong> " . ($remote_data['nickname'] ?? '-') . "<br>";
echo "<strong>远程 UID:</strong> " . ($remote_data['uid'] ?? '-') . "<br>";
echo "<strong>视频 VIP:</strong> " . ($is_vip ? "<span style='color:green'>是</span>" : "<span style='color:red'>否</span>") . "<br>";
echo "<strong>直播 VIP:</strong> " . ($is_live_vip ? "<span style='color:green'>是</span>" : "<span style='color:red'>否</span>") . "<br>";
echo "<strong>过期时间:</strong> " . ($remote_data['livevip_expire_time'] ?? '无') . "<br>";
echo "</div>";

// 6. 诊断结论
echo "<h3>3. 最终诊断结论</h3>";

if ($is_live_vip == 1) {
    echo "<h2 style='color:green'>✅ 账号状态正常！</h2>";
    echo "<p>您的账号在直播服务器上确实是 VIP。</p>";
    echo "<p>如果播放器仍显示无权限，可能是以下原因：</p>";
    echo "<ul>";
    echo "<li><strong>缓存问题：</strong>播放器记住了旧状态。请尝试 <a href='live.php?refresh=1'>强制刷新</a>。</li>";
    echo "<li><strong>设备组限制：</strong>您购买的 VIP 可能不包含当前播放器默认加载的设备组。</li>";
    echo "</ul>";
    
    // 7. 检查设备组权限
    echo "<h4>4. 检查设备组权限 (关键)</h4>";
    $group_res = call_api('/api/v1/camera/camera_group_list', 'GET', [], $token);
    if (isset($group_res['data']) && is_string($group_res['data'])) {
        $group_res['data'] = api_decrypt($group_res['data']);
    }
    
    if (!empty($group_res['data']) && is_array($group_res['data'])) {
        foreach ($group_res['data'] as $g) {
            $status = $g['is_unlock'] ? "<span style='color:green'>✅ 已解锁</span>" : "<span style='color:red'>❌ 未解锁 (无权)</span>";
            echo "设备组 [ID: {$g['id']}] {$g['name']} -> $status<br>";
        }
    } else {
        echo "❌ 无法获取设备组列表，可能接口异常或无权限。<br>";
        echo "API返回: " . json_encode($group_res, JSON_UNESCAPED_UNICODE);
    }

} else {
    echo "<h2 style='color:red'>❌ 账号未授权！</h2>";
    echo "<p>虽然您的本地数据库可能显示 VIP，但直播服务器上显示<strong>非 VIP</strong>。</p>";
    echo "<p><strong>解决方法：</strong>请点击下方的“尝试自动修复”按钮，系统会尝试重新同步订单。</p>";
    
    // 自动修复表单
    echo "<form method='post' action='live_ajax.php' target='_blank'>";
    echo "<input type='hidden' name='action' value='check_pay'>";
    echo "<button type='submit' style='padding:12px 25px; background:#d9534f; color:white; border:none; border-radius:5px; cursor:pointer; font-size:16px;'>🛠️ 尝试自动修复 (同步订单)</button>";
    echo "</form>";
}

echo "</body></html>";

// --- 工具函数 ---
function call_api($endpoint, $method, $data, $token=null) {
    global $api_config;
    $url = rtrim($api_config['base_url'], '/') . $endpoint;
    $ch = curl_init();
    if ($method === 'GET' && !empty($data)) $url .= '?' . http_build_query($data);
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $headers = ["Content-Type: application/json"];
    if ($token) $headers[] = "Authorization: " . $token;
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    }
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}
function api_decrypt($data) {
    global $api_config;
    $key = substr(str_pad($api_config['aes_key'], 16, "\0"), 0, 16);
    $iv = substr(str_pad($api_config['aes_iv'], 16, "\0"), 0, 16);
    $dec = openssl_decrypt($data, 'AES-128-CBC', $key, 0, $iv);
    return json_decode($dec, true);
}
?>
