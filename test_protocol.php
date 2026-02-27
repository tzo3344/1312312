<?php
// test_protocol.php - 支付网关协议自动探测工具
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

$api_url = $sys_conf['epay_url'] ?? '';
$pid = $sys_conf['epay_id'] ?? '';
$key = $sys_conf['epay_key'] ?? '';

if (empty($api_url) || empty($pid) || empty($key)) die("❌ 请先在后台配置易支付信息");

// 自动修正 API 地址
$base_url = preg_replace('/\/[^\/]+\.(php|html)$/i', '', $api_url);

echo "<h2>🕵️‍♂️ 支付网关协议探测</h2>";
echo "<strong>网关主页:</strong> $base_url<br>";
echo "<strong>商户ID:</strong> $pid<br><hr>";

$order_no = date("YmdHis");
$money = "1.00";

// === 方案 A: 易安支付 (YiAnPay) ===
// 特征: pay_memberid, pay_bankcode, Pay_Index.html
$url_a = rtrim($base_url, '/') . '/Pay_Index.html';
$data_a = [
    "pay_memberid"    => $pid,
    "pay_orderid"     => $order_no,
    "pay_applydate"   => date("Y-m-d H:i:s"),
    "pay_bankcode"    => "903",
    "pay_notifyurl"   => "http://localhost",
    "pay_callbackurl" => "http://localhost",
    "pay_amount"      => $money,
    "pay_productname" => "VIP",
    "pay_return_format" => 1
];
ksort($data_a);
$str_a = "";
foreach ($data_a as $k => $v) $str_a .= "$k=$v&";
$data_a['pay_md5sign'] = strtoupper(md5($str_a . "key=" . $key));

echo "<h3>🧪 测试协议 A: 易安支付 (YiAnPay)</h3>";
test_request($url_a, $data_a);

// === 方案 B: 彩虹易支付 (Rainbow EPay) ===
// 特征: pid, type, submit.php / api.php
$url_b = rtrim($base_url, '/') . '/submit.php'; // 或者是 /api.php?act=order
$data_b = [
    "pid"          => $pid,
    "type"         => "alipay",
    "out_trade_no" => $order_no,
    "notify_url"   => "http://localhost",
    "return_url"   => "http://localhost",
    "name"         => "VIP",
    "money"        => $money,
    "sitename"     => "Test"
];
ksort($data_b);
$str_b = "";
foreach ($data_b as $k => $v) if($v!=='') $str_b .= "$k=$v&";
$str_b = substr($str_b, 0, -1) . $key;
$data_b['sign'] = md5($str_b);
$data_b['sign_type'] = 'MD5';

echo "<h3>🧪 测试协议 B: 彩虹易支付 (Rainbow/EPay)</h3>";
test_request($url_b, $data_b);


function test_request($url, $data) {
    echo "<strong>请求地址:</strong> $url<br>";
    echo "<strong>发送参数:</strong> " . json_encode($data, JSON_UNESCAPED_UNICODE) . "<br>";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');
    
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    echo "<strong>状态码:</strong> $code<br>";
    echo "<strong>返回内容:</strong> <textarea style='width:100%;height:60px;'>" . htmlspecialchars(substr($res, 0, 500)) . "</textarea>";
    
    if (strpos($res, 'payurl') !== false || strpos($res, 'alipay') !== false || strpos($res, '二维码') !== false) {
        echo "<div style='color:green;font-weight:bold;margin-top:5px;'>✅ 看起来成功了！请使用此协议。</div>";
    } elseif (strpos($res, '商户') !== false || strpos($res, 'ID') !== false) {
        echo "<div style='color:red;font-weight:bold;margin-top:5px;'>❌ 商户ID错误，请检查后台配置。</div>";
    } elseif (strpos($res, '签名') !== false) {
        echo "<div style='color:red;font-weight:bold;margin-top:5px;'>❌ 签名错误，请检查密钥。</div>";
    } else {
        echo "<div style='color:orange;font-weight:bold;margin-top:5px;'>⚠️ 未知错误，可能是IP被拦截或参数不对。</div>";
    }
    echo "<hr>";
}
?>
