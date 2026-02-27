<?php
// test_live_full.php - 直播接口全流程诊断工具
// 作用：模拟完整流程，找出为什么开通VIP失败
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

// 读取配置
$api_config = [
    'base_url'    => $sys_conf['live_api_url']     ?? 'https://api.xldoet.com',
    'partner_key' => $sys_conf['live_partner_key'] ?? '718c49da',
    'partner_id'  => $sys_conf['live_partner_id']  ?? 1,
    'group_id'    => $sys_conf['live_camera_group_id'] ?? 1,
    'aes_key'     => !empty($sys_conf['live_aes_key']) ? $sys_conf['live_aes_key'] : 'wAbhMRWLMjxh5YI3',
    'aes_iv'      => !empty($sys_conf['live_aes_iv'])  ? $sys_conf['live_aes_iv']  : 'wAbhMRWLMjxh5YI3',
];

function debug_api($endpoint, $method, $data, $token=null) {
    global $api_config;
    $url = rtrim($api_config['base_url'], '/') . $endpoint;
    echo "<div style='background:#f5f5f5;padding:10px;margin:10px 0;border:1px solid #ddd;'>";
    echo "<strong>请求:</strong> $method $url<br>";
    echo "<strong>数据:</strong> " . json_encode($data, JSON_UNESCAPED_UNICODE) . "<br>";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $headers = ["Content-Type: application/json"];
    if($token) $headers[] = "Authorization: $token";
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    }
    
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    
    if ($err) echo "<strong style='color:red'>CURL错误:</strong> $err<br>";
    else echo "<strong>返回:</strong> " . htmlspecialchars(substr($res, 0, 500)) . "<br>";
    
    $json = json_decode($res, true);
    echo "</div>";
    return $json;
}

// 解密函数
function debug_decrypt($data) {
    global $api_config;
    if(!is_string($data)) return $data;
    $key = substr(str_pad($api_config['aes_key'], 16, "\0"), 0, 16);
    $iv = substr(str_pad($api_config['aes_iv'], 16, "\0"), 0, 16);
    $dec = openssl_decrypt($data, 'AES-128-CBC', $key, 0, $iv);
    return json_decode($dec, true);
}

echo "<h2>🔍 直播接口全流程诊断</h2>";
echo "配置检查：PartnerID={$api_config['partner_id']}, GroupID={$api_config['group_id']}<hr>";

// 1. 注册
echo "<h3>1. 测试注册 (Register)</h3>";
$equip = 'Debug_Test_' . time();
$reg_res = debug_api('/api/v1/user/register', 'POST', [
    'equipment' => $equip,
    'partner_key' => $api_config['partner_key']
]);

$uid = 0;
$key = '';

if (isset($reg_res['data'])) {
    $dec = debug_decrypt($reg_res['data']);
    echo "<strong>解密后数据:</strong> "; print_r($dec); echo "<br>";
    if (!empty($dec['user_id'])) {
        $uid = $dec['user_id'];
        $key = $dec['key'];
        echo "<span style='color:green'>✅ 注册成功! UID: $uid, Key: $key</span>";
    } else {
        echo "<span style='color:red'>❌ 注册失败: 无法解析UID</span>";
    }
} else {
    echo "<span style='color:red'>❌ 注册接口返回异常</span>";
}

if ($uid > 0) {
    // 2. 授权VIP
    echo "<h3>2. 测试授权VIP (Grant VIP)</h3>";
    $grant_data = [
        "partner_id"      => intval($api_config['partner_id']), // ★★★ 补回 partner_id ★★★
        "partner_key"     => $api_config['partner_key'],
        "user_id"         => intval($uid),
        "vip_type"        => "live_vip",
        "vip_level"       => "day",
        "camera_group_id" => intval($api_config['group_id']),
        "remark"          => "Debug Test"
    ];
    
    $grant_res = debug_api('/api/v1/partner/grantVip', 'POST', $grant_data);
    
    if (($grant_res['code'] ?? -1) === 0 || isset($grant_res['expire_time'])) {
        echo "<span style='color:green'>✅ 授权成功!</span>";
    } else {
        echo "<span style='color:red'>❌ 授权失败! 请检查 Partner ID 或 Group ID 是否正确。</span>";
        echo "<br>常见原因：商户ID错误、余额不足、或该商户没有权限操作该设备组。";
    }
}

// 3. 获取设备组列表 (新增功能)
echo "<h3>3. 获取设备组列表 (Check Groups)</h3>";
echo "<p>这里显示的是您接口下所有可用的房间分组：</p>";

$group_res = debug_api('/api/v1/camera/camera_group_list_nologin', 'GET', [
    'partner_key' => $api_config['partner_key']
]);

if (isset($group_res['data'])) {
    $groups = $group_res['data'];
    // 尝试解密 (如果返回是加密字符串)
    if (is_string($groups)) $groups = debug_decrypt($groups);
    
    if (is_array($groups)) {
        echo "<table border='1' cellpadding='5' style='border-collapse:collapse; width:100%;'>";
        echo "<tr style='background:#eee'><th>ID</th><th>名称</th><th>包含设备数</th><th>默认</th></tr>";
        foreach ($groups as $g) {
            $cam_count = isset($g['camera_ids']) ? count(explode(',', $g['camera_ids'])) : 0;
            echo "<tr><td><strong>{$g['id']}</strong></td><td>{$g['name']}</td><td>{$cam_count} 个</td><td>".($g['is_default']?'是':'')."</td></tr>";
        }
        echo "</table>";
    } else {
        echo "<span style='color:orange'>⚠️ 数据格式异常或为空</span>";
    }
}
?>
