<?php
// test_stream.php - 测试是否支持长连接流式输出
header('Content-Type: text/html; charset=utf-8');
// 禁用缓存，强制实时输出
header('X-Accel-Buffering: no'); // Nginx 专用
@ini_set('output_buffering', 'off');
@ini_set('zlib.output_compression', false);

// 设置 PHP 脚本永不超时
set_time_limit(0);
ob_end_flush(); // 关闭 PHP 输出缓冲
ob_implicit_flush(1); // 开启隐式刷新

echo "<h2>🚀 长连接防超时测试 (模拟 AI 生成过程)</h2>";
echo "<p>如果这个页面能一直动，而不是卡住不动最后报错，说明你的服务器支持流式输出。</p>";
echo "<hr>";

// 模拟耗时 120 秒 (超过 Cloudflare 的 100秒限制)
$total_time = 120; 

for ($i = 1; $i <= $total_time; $i++) {
    // 模拟 AI生成思考时间
    sleep(1); 
    
    // 每秒输出一行内容
    echo "<div>⏳ 第 <b>$i</b> 秒：正在生成内容... (保持连接活跃)</div>";
    
    // 强制把缓冲区的内容推送到浏览器
    if (ob_get_level() > 0) ob_flush();
    flush();
    
    // 如果浏览器断开了，停止脚本
    if (connection_aborted()) break;
}

echo "<hr>";
echo "<h3 style='color:green'>✅ 测试成功！连接保持了 $total_time 秒没有中断。</h3>";
echo "<p>结论：如果刚才你能看到数字在跳动，说明你可以通过<b>流式传输</b>来绕过 504 错误。</p>";
?>