<?php
// ★★★ 顶级调试：放在文件最开头，检测请求是否到达服务器 ★★★
file_put_contents('payment_flow.log', date('[Y-m-d H:i:s] ') . "DEBUG_TOP: 收到请求 IP={$_SERVER['REMOTE_ADDR']} Method={$_SERVER['REQUEST_METHOD']} URI={$_SERVER['REQUEST_URI']}\n", FILE_APPEND);

// epay_notify.php - 彩虹易支付异步回调 (Rainbow/EPay Protocol)
error_reporting(0);
ini_set('display_errors', 0);
require_once 'load_config.php';
require_once 'live_core.php'; // ★★★ 引入核心库 ★★★

// ★★★ 调试：记录原始请求，排查 301 重定向问题 ★★★
$raw_log = date('[Y-m-d H:i:s] ') . "IP:{$_SERVER['REMOTE_ADDR']} | Method:{$_SERVER['REQUEST_METHOD']} | ";
$raw_log .= "GET:" . json_encode($_GET) . " | POST:" . json_encode($_POST) . "\n";
// 如果是 GET 请求且参数为空，极大概率是 HTTP -> HTTPS 重定向导致 POST 数据丢失
if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET)) $raw_log .= "⚠️ 警告：收到空 GET 请求，可能是 notify_url 填了 http 但网站强制 https，导致 POST 数据丢失！\n";
file_put_contents('epay_notify_debug.log', $raw_log, FILE_APPEND);

// ★★★ 修复：如果是 GET 请求且没有支付参数，才直接跳转 (防止拦截了 GET 方式的回调) ★★★
if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['sign']) && empty($_GET['trade_status'])) {
    header("Location: live.php?check_order=1&t=" . time()); // 加时间戳防缓存
    exit;
}

// 1. 获取配置
$key = $sys_conf['epay_key'];

// 2. 接收参数
$data = array_merge($_GET, $_POST); // ★★★ 修复：同时兼容 GET 和 POST 回调 ★★★

// ★★★ 埋点日志：收到回调 ★★★
file_put_contents('payment_flow.log', date('[Y-m-d H:i:s] ') . "STEP 3: 收到回调 IP={$_SERVER['REMOTE_ADDR']}, Data=" . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);

$sign = $data['sign'] ?? '';
$sign_type = $data['sign_type'] ?? '';
$order_no = $db->real_escape_string($data['out_trade_no'] ?? '');
$trade_status = $data['trade_status'] ?? '';

unset($data['sign']);
unset($data['sign_type']);

// 3. 验证签名 (彩虹易支付规则)
ksort($data);
$md5str = "";
foreach ($data as $k => $v) {
    if ($v !== '' && $k != 'sign' && $k != 'sign_type') {
        $md5str .= $k . "=" . $v . "&";
    }
}
$md5str = substr($md5str, 0, -1) . $key; // 彩虹易支付标准签名
$my_sign = md5($md5str);

if ($my_sign == $sign && $trade_status == 'TRADE_SUCCESS') {
    // ★★★ 埋点日志：签名验证通过 ★★★
    file_put_contents('payment_flow.log', date('[Y-m-d H:i:s] ') . "STEP 4: 签名验证通过! 准备发货 Order=$order_no\n", FILE_APPEND);

    // 4. 查询订单
    $order = $db->query("SELECT * FROM pay_orders WHERE order_no = '$order_no' LIMIT 1")->fetch_assoc();
    
    if ($order && $order['status'] == 0) {
        // 5. 更新订单状态
        $db->query("UPDATE pay_orders SET status=1, pay_time=NOW() WHERE id={$order['id']}");
        file_put_contents('payment_flow.log', date('[Y-m-d H:i:s] ') . "STEP 5: 本地订单状态已更新为支付成功\n", FILE_APPEND);
        
        // ★★★ 修复：区分视频VIP和直播VIP发货逻辑 ★★★
        $parts = explode('_', $order['vip_level']);
        $product_type = $parts[0] ?? 'live';
        $real_level = $parts[1] ?? $order['vip_level'];

        if ($product_type === 'video') {
            // === 视频VIP发货 ===
            // ★★★ 核心修复：确保字段存在，防止写入失败 ★★★
            $db->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS video_vip_expire DATETIME DEFAULT NULL");
            
            $days_map = ['day'=>1, 'week'=>7, 'month'=>30, 'quarter'=>90];
            $days = $days_map[$real_level] ?? 1;
            
            $u = $db->query("SELECT video_vip_expire FROM users WHERE id={$order['user_id']}")->fetch_assoc();
            // 修复 strtotime(null) 问题
            $current_expire = (!empty($u['video_vip_expire'])) ? strtotime($u['video_vip_expire']) : 0;
            $start_time = ($current_expire > time()) ? $current_expire : time();
            $new_expire = date('Y-m-d H:i:s', $start_time + $days * 86400);
            
            // ★★★ 强制更新：确保 is_vip=1 和 过期时间 同时写入 ★★★
            $up_res = $db->query("UPDATE users SET video_vip_expire='$new_expire', is_vip=1 WHERE id={$order['user_id']}");
            file_put_contents('payment_flow.log', date('[Y-m-d H:i:s] ') . "STEP 6: 视频VIP发货成功 Expire=$new_expire\n", FILE_APPEND);
        } else {
            // === 直播VIP发货 ===
            $live = new LiveAPI($db, $sys_conf);
            // 传入 real_level (如 day, week) 而不是 live_day
            $grant_res = $live->grantVip($order['user_id'], $real_level);
            
            // ★★★ 双重保险：如果 grantVip 返回 false (虽然修改后不会)，手动更新本地 ★★★
            if (!$grant_res) {
                $days_map = ['day'=>1, 'week'=>7, 'month'=>30, 'quarter'=>90];
                $days = $days_map[$real_level] ?? 1;
                $new_expire = date('Y-m-d H:i:s', time() + $days * 86400);
                $db->query("UPDATE users SET live_vip_expire='$new_expire', is_vip=1 WHERE id={$order['user_id']}");
                file_put_contents('payment_flow.log', date('[Y-m-d H:i:s] ') . "WARN: grantVip failed, forced local update Expire=$new_expire\n", FILE_APPEND);
            }
            
            file_put_contents('payment_flow.log', date('[Y-m-d H:i:s] ') . "STEP 6: 直播VIP发货结果 " . ($grant_res ? "成功" : "失败") . "\n", FILE_APPEND);
        }
        
        file_put_contents('epay_notify_debug.log', "Order $order_no success & granted.\n", FILE_APPEND);
    }
    
    // ★★★ 修复：如果是用户浏览器跳转过来的 (GET)，处理完后送回直播页显示成功 ★★★
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // ★★★ 修改：根据产品类型跳转回不同的页面 ★★★
        $jump_url = (isset($product_type) && $product_type === 'video') ? "detail.php?id=0&check_order=1" : "live.php?check_order=1";
        echo '<script>window.location.href = "' . $jump_url . '&t=' . time() . '";</script>';
        echo 'success'; // 同时输出 success 满足网关协议
        exit;
    }
    
    exit("success"); // 彩虹易支付要求返回 success
}

// ★★★ 调试：验证失败时记录日志 ★★★
file_put_contents('payment_flow.log', date('[Y-m-d H:i:s] ') . "ERROR: 签名验证失败! 本地[$my_sign] vs 远程[$sign]\n", FILE_APPEND);

// 验证失败也跳转回直播页，让前端去查单或报错，而不是显示空白页
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header("Location: live.php?check_order=1&t=" . time());
    exit;
}
exit("fail");