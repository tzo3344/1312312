<?php
// test_manual.php - 浏览器直连测试 (排除服务器IP问题)
require_once 'load_config.php';

$api_url = $sys_conf['epay_url'];
$pid = $sys_conf['epay_id'];
$key = $sys_conf['epay_key'];

// 构造易安支付参数
$base_url = preg_replace('/\/[^\/]+\.(php|html)$/i', '', $api_url);
$gateway = rtrim($base_url, '/') . '/submit.php';

$data = [
    "pid"          => $pid,
    "type"         => "alipay",
    "out_trade_no" => date("YmdHis"),
    "notify_url"   => "http://localhost",
    "return_url"   => "http://localhost",
    "name"         => "VIP",
    "money"        => "1.00",
    "sitename"     => "Test"
];

ksort($data);
$str = "";
foreach ($data as $k => $v) {
    if ($v !== '') $str .= "$k=$v&";
}
$str = substr($str, 0, -1) . $key;
$data['sign'] = md5($str);
$data['sign_type'] = 'MD5';
?>
<!DOCTYPE html>
<html>
<head><title>手动跳转测试</title></head>
<body>
    <h2>手动跳转测试</h2>
    <p>点击下方按钮，将直接从你的浏览器跳转到支付网关。</p>
    <p>如果跳转后能看到支付页面，说明是<b>服务器IP被拦截</b>。</p>
    <p>如果跳转后依然显示 error，说明<b>商户ID或密钥错误</b>。</p>
    
    <form action="<?php echo $gateway; ?>" method="post" target="_blank">
        <?php foreach ($data as $k => $v): ?>
            <div style="margin-bottom:5px;">
                <label><?php echo $k; ?>:</label>
                <input type="text" name="<?php echo $k; ?>" value="<?php echo $v; ?>" style="width:300px;">
            </div>
        <?php endforeach; ?>
        <br>
        <button type="submit" style="padding:10px 20px;font-size:16px;background:blue;color:white;">🚀 立即跳转测试</button>
    </form>
</body>
</html>