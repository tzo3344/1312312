<?php
// test_sign.php - 易支付签名组合穷举测试工具
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

$api_url = $sys_conf['epay_url'] ?? '';
$pid = $sys_conf['epay_id'] ?? '';
$key = $sys_conf['epay_key'] ?? '';

if (empty($api_url) || empty($pid) || empty($key)) {
    die("❌ 请先在后台配置易支付信息");
}

// 自动修正 API 地址
$base_url = preg_replace('/\/[^\/]+\.(php|html)$/i', '', $api_url);
$gateway = rtrim($base_url, '/') . '/Pay_Index.html'; 

echo "<h2>🔍 易支付签名组合穷举测试</h2>";
echo "<strong>网关地址:</strong> $gateway<br>";
echo "<strong>商户ID:</strong> $pid<br>";
echo "<strong>密钥:</strong> " . substr($key, 0, 4) . "****" . substr($key, -4) . "<br><hr>";

$order_no = date("YmdHis");
$money_float = "1.00";
$money_int = "1";

// 基础参数模板
$base_params = [
    "pay_memberid"    => $pid,
    "pay_orderid"     => $order_no,
    "pay_applydate"   => date("Y-m-d H:i:s"),
    "pay_bankcode"    => "903",
    "pay_notifyurl"   => "http://" . $_SERVER['HTTP_HOST'] . "/epay_notify.php",
    "pay_callbackurl" => "http://" . $_SERVER['HTTP_HOST'] . "/live.php",
    "pay_amount"      => $money_float,
    "pay_productname" => "VIP",
    "pay_return_format" => 1
];

// 定义测试场景
$test_cases = [
    "Case 1: 全参数签名 + 小数金额 (1.00)" => [
        'params' => $base_params,
        'exclude_sign' => []
    ],
    "Case 2: 全参数签名 + 整数金额 (1)" => [
        'params' => array_merge($base_params, ['pay_amount' => $money_int]),
        'exclude_sign' => []
    ],
    "Case 3: 排除 pay_productname + 小数金额" => [
        'params' => $base_params,
        'exclude_sign' => ['pay_productname']
    ],
    "Case 4: 排除 pay_return_format + 小数金额" => [
        'params' => $base_params,
        'exclude_sign' => ['pay_return_format']
    ],
    "Case 5: 排除 productname & return_format + 小数金额" => [
        'params' => $base_params,
        'exclude_sign' => ['pay_productname', 'pay_return_format']
    ],
    "Case 6: 排除 productname & return_format + 整数金额" => [
        'params' => array_merge($base_params, ['pay_amount' => $money_int]),
        'exclude_sign' => ['pay_productname', 'pay_return_format']
    ],
    "Case 7: 仅签必填项 (排除 productname, return_format, bankcode)" => [
        'params' => array_merge($base_params, ['pay_amount' => $money_int]),
        'exclude_sign' => ['pay_productname', 'pay_return_format', 'pay_bankcode'] 
    ]
];

foreach ($test_cases as $name => $config) {
    echo "<h3>$name</h3>";
    test_request($gateway, $config['params'], $key, $config['exclude_sign']);
    echo "<hr>";
    flush();
    sleep(1); // 防止请求过快被拦截
}

function test_request($url, $data, $key, $exclude_keys) {
    // 1. 生成签名
    ksort($data);
    $signStr = "";
    foreach ($data as $k => $v) {
        if ($v === '') continue;
        if ($k === 'pay_md5sign') continue;
        if (in_array($k, $exclude_keys)) continue; // 排除指定字段
        
        $signStr .= $k . "=" . $v . "&";
    }
    $signStr .= "key=" . $key;
    $sign = strtoupper(md5($signStr));
    $data['pay_md5sign'] = $sign;
    
    echo "<div style='background:#f9f9f9;padding:10px;font-size:12px;border-left:4px solid #ccc;'>";
    echo "<strong>签名明文:</strong> $signStr<br>";
    echo "<strong>生成签名:</strong> $sign<br>";
    
    // 2. 发送请求
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/115.0.0.0 Safari/537.36');
    
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    
    if ($err) {
        echo "<strong style='color:red'>请求失败:</strong> $err";
    } else {
        echo "<strong>网关返回:</strong> " . htmlspecialchars(substr($res, 0, 300));
        $json = json_decode($res, true);
        if (isset($json['payurl'])) {
            echo "<br><h4 style='color:green;margin:5px 0;'>✅ 测试通过！成功获取支付链接!</h4>";
        }
    }
    echo "</div>";
}
?>
