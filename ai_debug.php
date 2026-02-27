<?php
// ai_debug.php - AI 接口独立诊断脚本
header("Content-Type: text/html; charset=utf-8");
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 1. 尝试加载系统配置
echo "<h3>1. 系统环境检查</h3>";
if (file_exists('load_config.php')) {
    require_once 'load_config.php';
    echo "✅ load_config.php 加载成功<br>";
} else {
    die("❌ 错误：找不到 load_config.php，请确保此脚本在网站根目录。");
}

if (!isset($db)) {
    die("❌ 错误：数据库连接失败 ($db 变量不存在)。");
} else {
    echo "✅ 数据库连接正常<br>";
}

if (!function_exists('curl_init')) {
    die("❌ 错误：服务器未安装 php-curl 扩展，无法发起请求。");
} else {
    echo "✅ PHP cURL 扩展已安装<br>";
}

// 2. 读取数据库中的 AI 配置
echo "<h3>2. 读取数据库配置 (System Config)</h3>";
$provider = $sys_conf['ai_provider'] ?? 'openai';
$grok_key = $sys_conf['grok_api_key'] ?? '';
$openai_key = $sys_conf['ai_api_key'] ?? '';
$openai_url = $sys_conf['ai_api_url'] ?? '';

echo "<table border='1' cellpadding='5' style='border-collapse:collapse; width:100%; max-width:600px;'>";
echo "<tr style='background:#f0f0f0'><th>配置项 (Key)</th><th>当前数据库值 (Value)</th><th>状态检查</th></tr>";

// 检查提供商
echo "<tr><td>当前 AI 供应商 (ai_provider)</td><td><strong>" . htmlspecialchars($provider) . "</strong></td>";
echo "<td>" . ($provider ? "✅" : "❌ 未设置(默认openai)") . "</td></tr>";

// 检查 Grok Key
$grok_mask = substr($grok_key, 0, 5) . '******' . substr($grok_key, -4);
echo "<tr><td>Grok Key (grok_api_key)</td><td>" . ($grok_key ? $grok_mask : '<em>空</em>') . "</td>";
echo "<td>" . ($provider == 'grok' ? ($grok_key ? "✅" : "❌ 必填") : "⚪ 忽略") . "</td></tr>";

// 检查 OpenAI Key
$oa_mask = substr($openai_key, 0, 5) . '******' . substr($openai_key, -4);
echo "<tr><td>OpenAI Key (ai_api_key)</td><td>" . ($openai_key ? $oa_mask : '<em>空</em>') . "</td>";
echo "<td>" . ($provider != 'grok' ? ($openai_key ? "✅" : "❌ 必填") : "⚪ 忽略") . "</td></tr>";

// 检查 OpenAI URL
echo "<tr><td>OpenAI URL (ai_api_url)</td><td>" . htmlspecialchars($openai_url) . "</td>";
echo "<td>" . ($provider != 'grok' ? ($openai_url ? "✅" : "❌ 必填") : "⚪ 忽略") . "</td></tr>";

echo "</table>";

// 3. 发起真实连接测试
echo "<h3>3. 发起真实连接测试</h3>";

// 准备测试数据
$test_api_url = '';
$test_api_key = '';
$test_model = '';

if ($provider === 'grok') {
    $test_api_url = 'https://api.x.ai/v1/chat/completions';
    $test_api_key = $grok_key;
    $test_model = $sys_conf['grok_model'] ?? 'grok-beta';
    echo "正在测试 <strong>Grok (xAI)</strong> 接口...<br>";
} else {
    $test_api_url = $openai_url;
    $test_api_key = $openai_key;
    $test_model = $sys_conf['ai_model'] ?? 'gpt-3.5-turbo';
    echo "正在测试 <strong>OpenAI / 通用</strong> 接口...<br>";
}

if (!$test_api_key) {
    die("<p style='color:red'>❌ 无法测试：当前模式的 API Key 为空。</p>");
}
if (!$test_api_url) {
    die("<p style='color:red'>❌ 无法测试：API 地址为空。</p>");
}

// 构造简单请求
$payload = [
    "model" => $test_model,
    "messages" => [
        ["role" => "user", "content" => "Say Hello in Chinese"]
    ],
    "max_tokens" => 10,
    "stream" => false // 测试时不使用流式，以便看到完整报错
];

echo "<div><strong>请求地址：</strong> $test_api_url</div>";
echo "<div><strong>请求模型：</strong> $test_model</div>";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $test_api_url);
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json",
    "Authorization: Bearer $test_api_key"
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // 忽略 SSL 证书错误
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
curl_setopt($ch, CURLOPT_TIMEOUT, 15); // 15秒超时

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

echo "<hr>";

// 4. 分析结果
if ($curl_error) {
    echo "<h2 style='color:red'>❌ 网络连接失败</h2>";
    echo "<p><strong>cURL 错误信息：</strong> $curl_error</p>";
    echo "<p>可能的含义：服务器无法连接到 API 地址。请检查防火墙、DNS 或地址是否拼写错误。</p>";
} else {
    echo "<div><strong>HTTP 状态码：</strong> " . $http_code . "</div>";
    
    if ($http_code == 200) {
        echo "<h2 style='color:green'>✅ 接口测试成功！</h2>";
        $json = json_decode($response, true);
        $reply = $json['choices'][0]['message']['content'] ?? '未解析到内容';
        echo "<div style='background:#e8f5e9; padding:15px; border:1px solid green; border-radius:5px;'>";
        echo "<strong>AI 回复：</strong> " . htmlspecialchars($reply);
        echo "</div>";
        echo "<p>说明：如果这里能通，但 admin.php 报错，请检查 admin.php 里的代码是否被缓存或未正确替换。</p>";
    } else {
        echo "<h2 style='color:red'>❌ 接口返回错误 (HTTP $http_code)</h2>";
        echo "<div style='background:#ffebee; padding:15px; border:1px solid red; border-radius:5px;'>";
        echo "<strong>API 返回原始内容：</strong><br>";
        echo "<pre>" . htmlspecialchars($response) . "</pre>";
        echo "</div>";
        
        // 常见错误分析
        echo "<h4>可能的原因分析：</h4>";
        if ($http_code == 401) echo "<li><strong>401 Unauthorized:</strong> API Key 错误。请检查密钥是否填错。</li>";
        if ($http_code == 404) echo "<li><strong>404 Not Found:</strong> 接口地址填错了。如果是 Grok，不需要手动填地址。</li>";
        if ($http_code == 429) echo "<li><strong>429 Too Many Requests:</strong> 额度用尽或请求太快。</li>";
        if ($http_code == 500) echo "<li><strong>500 Server Error:</strong> AI 供应商服务器崩了。</li>";
    }
}
?>