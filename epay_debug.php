<?php
// test_epay_init.php - 易支付发起调试工具
// 作用：检查后台配置是否正确，生成的支付链接是否符合预期
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

// 1. 获取配置
$epay_url = $sys_conf['epay_url'] ?? '';
$epay_id  = $sys_conf['epay_id'] ?? '';
$epay_key = $sys_conf['epay_key'] ?? '';

echo "<h2>🔍 易支付发起诊断</h2>";
echo "<div style='background:#f5f5f5;padding:15px;border:1px solid #ddd;border-radius:5px;font-family:sans-serif;'>";

// 2. 检查基础配置
echo "<h3>1. 检查后台配置</h3>";
echo "<ul>";
echo "<li><strong>API 地址 (epay_url):</strong> " . htmlspecialchars($epay_url) . " " . (empty($epay_url) ? "❌ <span style='color:red'>未填写</span>" : "✅") . "</li>";
echo "<li><strong>商户 ID (epay_id):</strong> " . htmlspecialchars($epay_id) . " " . (empty($epay_id) ? "❌ <span style='color:red'>未填写</span>" : "✅") . "</li>";
echo "<li><strong>商户密钥 (epay_key):</strong> " . (empty($epay_key) ? "❌ <span style='color:red'>未填写</span>" : "✅ 已填写 (隐藏显示)") . "</li>";
echo "</ul>";

if (empty($epay_url) || empty($epay_id) || empty($epay_key)) {
    die("<h3 style='color:red'>❌ 配置不完整，请先去后台【系统设置】->【支付配置】填写。</h3></div>");
}

// 3. 模拟生成订单
echo "<h3>2. 模拟生成支付链接</h3>";

// ★★★ 自动修正逻辑 (与 live_ajax.php 同步) ★★★
$base_url = $epay_url;
if (stripos($base_url, 'submit.php') !== false) {
    $base_url = str_ireplace('submit.php', '', $base_url);
    echo "<p style='color:orange'>⚠️ 检测到 API 地址包含 'submit.php'，已自动修正。</p>";
}
$gateway = rtrim($base_url, '/') . '/submit.php';

$order_no = "TEST_" . date("YmdHis");
$money = "1.00";
$name = "支付测试订单";
$pay_type = "alipay";

$native = [
    "pid"          => $epay_id,
    "type"         => $pay_type,
    "out_trade_no" => $order_no,
    "notify_url"   => "http://" . $_SERVER['HTTP_HOST'] . "/epay_notify.php",
    "return_url"   => "http://" . $_SERVER['HTTP_HOST'] . "/live.php",
    "name"         => $name,
    "money"        => $money,
    "sitename"     => "988Live"
];

// 签名
ksort($native);
$signStr = "";
foreach ($native as $key => $val) {
    if ($val != "" && $key != "sign" && $key != "sign_type") {
        $signStr .= $key . "=" . $val . "&";
    }
}
$signStr = substr($signStr, 0, -1) . $epay_key;
$native["sign"] = md5($signStr);
$native["sign_type"] = "MD5";

$pay_url = $gateway . '?' . http_build_query($native);

echo "<ul>";
echo "<li><strong>计算出的网关地址:</strong> " . htmlspecialchars($gateway) . "</li>";
echo "<li><strong>生成的完整跳转链接:</strong><br><textarea style='width:100%;height:80px;margin-top:5px;padding:5px;'>" . htmlspecialchars($pay_url) . "</textarea></li>";
echo "</ul>";

echo "<h3>3. 诊断建议</h3>";
echo "<ul>";
echo "<li>如果点击下方按钮后显示 <strong>404 Not Found</strong>，说明 <strong>API 地址</strong> 填错了。</li>";
echo "<li><strong>常见错误1：</strong> API地址填了 <code>http://pay.com/submit.php</code> -> 导致实际请求 <code>http://pay.com/submit.php/submit.php</code> (404)</li>";
echo "<li><strong>正确填法：</strong> 应该填 <code>http://pay.com/</code> (以 / 结尾，不要带文件名)</li>";
echo "<li><strong>常见错误2：</strong> 支付平台本身没有 <code>submit.php</code> 文件 (有些平台是 <code>/pay/submit.php</code> 或其他路径)，请咨询支付平台客服。</li>";
echo "</ul>";

echo "<hr>";
echo "<a href='$pay_url' target='_blank' style='background:#007bff;color:#fff;padding:12px 25px;text-decoration:none;border-radius:5px;display:inline-block;font-weight:bold;'>🚀 点击这里测试跳转</a>";

echo "</div>";
?>
