<?php
// recalc_vip.php - VIP 时间校正工具 (修复刷时长BUG)
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

// 简单的安全检查 (建议运行后删除此文件)
echo "<h2>🛠️ VIP 时间智能校正工具</h2>";
echo "<p style='color:red'>注意：此脚本会根据用户的【真实支付订单】重新计算 VIP 过期时间。</p>";
echo "<p>这可以修复因“刷新送一天”BUG导致的时间异常，将时间回滚到正确状态。</p>";
echo "<hr>";

$action = $_GET['act'] ?? '';

if ($action !== 'run') {
    echo "<a href='?act=run' style='background:#d9534f;color:white;padding:12px 25px;text-decoration:none;border-radius:5px;font-weight:bold;'>⚠️ 点击开始修复 (不可逆)</a>";
    exit;
}

// 1. 获取所有有直播订单的用户
$sql = "SELECT DISTINCT user_id FROM pay_orders WHERE status=1 AND vip_level LIKE 'live_%'";
$res = $db->query($sql);

$count = 0;
$days_map = ['day'=>1, 'week'=>7, 'month'=>30, 'quarter'=>90];

echo "<div style='font-family:monospace; background:#f5f5f5; padding:15px; border:1px solid #ddd;'>";

while ($u = $res->fetch_assoc()) {
    $uid = $u['user_id'];
    
    // 获取该用户所有直播订单 (按时间正序排列，模拟真实购买流程)
    $orders = $db->query("SELECT * FROM pay_orders WHERE user_id=$uid AND status=1 AND vip_level LIKE 'live_%' ORDER BY created_at ASC");
    
    $expire_time = 0;
    $log = [];
    
    while ($o = $orders->fetch_assoc()) {
        // 解析时长
        $level = str_replace('live_', '', $o['vip_level']);
        $days = $days_map[$level] ?? 0;
        if ($days == 0) continue;
        
        $pay_time = strtotime($o['pay_time'] ?? $o['created_at']);
        
        // 核心算法：
        // 如果当前已过期，则从这笔订单的支付时间开始算
        // 如果没过期，则在原过期时间基础上累加
        if ($expire_time < $pay_time) {
            $expire_time = $pay_time + ($days * 86400);
        } else {
            $expire_time += ($days * 86400);
        }
        $log[] = "{$level}(+{$days}天)";
    }
    
    if ($expire_time > 0) {
        $final_date = date('Y-m-d H:i:s', $expire_time);
        
        // 查询当前数据库里的错误时间
        $curr = $db->query("SELECT live_vip_expire FROM users WHERE id=$uid")->fetch_assoc();
        $curr_date = $curr['live_vip_expire'];
        
        // 只有当时间不一致时才更新
        if ($curr_date != $final_date) {
            $db->query("UPDATE users SET live_vip_expire='$final_date' WHERE id=$uid");
            
            echo "<div style='margin-bottom:10px;border-bottom:1px dashed #ccc;padding:5px;'>";
            echo "<strong>用户 ID: $uid</strong><br>";
            echo "订单记录: " . implode(' -> ', $log) . "<br>";
            echo "错误时间: <span style='color:red'>$curr_date</span><br>";
            echo "修正时间: <span style='color:green;font-weight:bold;'>$final_date</span>";
            echo "</div>";
            $count++;
        }
    }
}

echo "</div>";
echo "<hr><h3>✅ 修复完成！共校正了 $count 个用户的时间。</h3>";
echo "<p>请立即删除此文件 (recalc_vip.php) 以免被他人误用。</p>";
?>
