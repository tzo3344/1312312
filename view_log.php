<?php
// view_log.php - 支付日志查看工具
header("Content-Type: text/html; charset=utf-8");

// 定义要查看的日志文件
$files = [
    'epay_notify_debug.log' => '📡 回调接收日志 (Debug)',
    'epay_notify_error.log' => '❌ 验签错误日志 (Error)',
    'grant_vip_debug.log'   => '🎁 VIP发放日志 (Grant)'
];

// 清空日志逻辑
if (isset($_GET['clear'])) {
    $f = $_GET['clear'];
    if (isset($files[$f]) && file_exists($f)) {
        file_put_contents($f, '');
        echo "<script>alert('已清空 $f');location.href='view_log.php';</script>";
        exit;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>支付日志查看器</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body { font-family: -apple-system, sans-serif; padding: 20px; background: #f4f6f8; color: #333; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .btn { text-decoration: none; padding: 8px 15px; border-radius: 4px; font-size: 14px; font-weight: bold; transition: 0.2s; }
        .btn-refresh { background: #007bff; color: #fff; }
        .btn-clear { background: #dc3545; color: #fff; float: right; }
        .card { background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); margin-bottom: 20px; overflow: hidden; }
        .card-header { background: #f8f9fa; padding: 12px 20px; border-bottom: 1px solid #eee; font-weight: bold; display: flex; justify-content: space-between; align-items: center; }
        textarea { width: 100%; height: 250px; border: none; padding: 15px; font-family: Consolas, monospace; font-size: 12px; background: #2d2d2d; color: #00ff9d; line-height: 1.5; resize: vertical; box-sizing: border-box; }
        .empty-tip { padding: 30px; text-align: center; color: #999; font-style: italic; }
        .status-bar { padding: 5px 20px; background: #fff; font-size: 12px; color: #666; border-top: 1px solid #eee; }
    </style>
</head>
<body>
    <div class="header">
        <h2>🔍 支付日志监控</h2>
        <a href="view_log.php" class="btn btn-refresh">🔄 刷新日志</a>
    </div>

    <?php foreach($files as $file => $name): ?>
    <div class="card">
        <div class="card-header">
            <span><?php echo $name; ?></span>
            <?php if(file_exists($file)): ?>
            <a href="?clear=<?php echo $file; ?>" class="btn btn-clear" onclick="return confirm('确定清空吗？')">清空</a>
            <?php endif; ?>
        </div>
        
        <?php if(file_exists($file) && filesize($file) > 0): ?>
            <textarea readonly><?php echo htmlspecialchars(file_get_contents($file)); ?></textarea>
            <div class="status-bar">
                文件: <?php echo $file; ?> | 
                大小: <?php echo round(filesize($file)/1024, 2); ?> KB | 
                更新: <?php echo date('Y-m-d H:i:s', filemtime($file)); ?>
            </div>
        <?php else: ?>
            <div class="empty-tip">暂无日志记录 (文件不存在或为空)</div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    
    <div style="text-align:center; color:#999; font-size:12px; margin-top:30px;">
        提示：如果支付后这里没有任何记录，说明回调请求根本没有到达您的服务器。<br>
        请检查支付后台的“异步通知地址”是否填写正确，或服务器防火墙是否拦截了请求。
    </div>
</body>
</html>
