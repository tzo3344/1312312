<?php
// debug_payment.php - 支付全流程诊断工具
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

// 读取日志
$log_file = 'payment_flow.log';
$logs = file_exists($log_file) ? file_get_contents($log_file) : "暂无日志";

// 读取最近订单
$orders = $db->query("SELECT * FROM pay_orders ORDER BY id DESC LIMIT 5");

// 清空日志功能
if (isset($_GET['clear'])) {
    file_put_contents($log_file, "");
    header("Location: debug_payment.php");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>支付诊断控制台</title>
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <meta http-equiv="refresh" content="5"> <!-- 每5秒自动刷新 -->
    <style>
        .log-box { background: #1e1e1e; color: #00ff00; padding: 15px; height: 500px; overflow-y: auto; font-family: monospace; font-size: 13px; border-radius: 5px; }
        .step-1 { color: #00ffff; } /* 发起 */
        .step-3 { color: #ffff00; } /* 回调 */
        .step-4 { color: #00ff00; font-weight: bold; } /* 签名成功 */
        .error { color: #ff0000; font-weight: bold; background: #330000; }
    </style>
</head>
<body class="bg-light p-4">
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-6">
                <div class="card shadow-sm mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="m-0">📜 实时支付日志 (payment_flow.log)</h5>
                        <a href="?clear=1" class="btn btn-sm btn-danger">清空日志</a>
                    </div>
                    <div class="card-body p-0">
                        <div class="log-box" id="logBox">
                            <?php 
                            $lines = explode("\n", $logs);
                            foreach ($lines as $line) {
                                if (empty(trim($line))) continue;
                                $cls = '';
                                if (strpos($line, 'STEP 1') !== false) $cls = 'step-1';
                                if (strpos($line, 'STEP 3') !== false) $cls = 'step-3';
                                if (strpos($line, 'STEP 4') !== false) $cls = 'step-4';
                                if (strpos($line, 'ERROR') !== false || strpos($line, 'FAIL') !== false) $cls = 'error';
                                echo "<div class='$cls'>" . htmlspecialchars($line) . "</div>";
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card shadow-sm">
                    <div class="card-header">📦 最近 5 笔订单 (数据库状态)</div>
                    <div class="card-body">
                        <table class="table table-bordered table-sm text-center">
                            <thead><tr><th>ID</th><th>订单号</th><th>金额</th><th>状态</th><th>时间</th></tr></thead>
                            <tbody>
                                <?php while($row = $orders->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo $row['id']; ?></td>
                                    <td><?php echo $row['order_no']; ?></td>
                                    <td><?php echo $row['amount']; ?></td>
                                    <td>
                                        <?php if($row['status'] == 1): ?>
                                            <span class="badge bg-success">已支付</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">未支付</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $row['created_at']; ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                        <div class="alert alert-info small mt-3">
                            <strong>排查指南：</strong><br>
                            1. <strong>只有 STEP 1, 2</strong>：说明用户跳转去支付了，但网关没回调回来（检查 notify_url 是否为公网可访问，或网关配置错误）。<br>
                            2. <strong>有 STEP 3 但报错</strong>：说明回调收到了，但签名不对（检查商户 Key）。<br>
                            3. <strong>有 STEP 4 但没 STEP 6</strong>：说明发货逻辑卡住了（检查 live_core.php）。<br>
                            4. <strong>全都有但前台没反应</strong>：说明是前端轮询或缓存问题。
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
        // 自动滚动到底部
        var logBox = document.getElementById('logBox');
        logBox.scrollTop = logBox.scrollHeight;
    </script>
</body>
</html>
