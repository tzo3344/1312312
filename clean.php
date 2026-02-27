<?php
// clean.php - 仿爱影CMS 智能分批去重工具
// 核心原理：每次只处理 500 条，处理完自动刷新，绝不锁死数据库。

session_start();
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php'; // 引入你的数据库连接文件

// 防止脚本超时
set_time_limit(600);
ini_set('max_execution_time', 600);

// --- 配置区 ---
$limit = 500; // 每次清理多少条（建议 500-1000，太大会卡）
$action = $_GET['action'] ?? 'view';

// --- 样式 ---
echo '<!DOCTYPE html><html><head><title>极速去重工具</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<style>
    body{font-family:sans-serif;background:#f0f2f5;display:flex;justify-content:center;padding-top:50px;}
    .box{background:#fff;padding:30px;border-radius:10px;box-shadow:0 5px 15px rgba(0,0,0,0.1);width:600px;text-align:center;}
    h2{margin-top:0;color:#333;}
    .btn{padding:10px 25px;border:none;border-radius:5px;cursor:pointer;font-size:16px;text-decoration:none;display:inline-block;margin:10px;}
    .btn-blue{background:#007bff;color:#fff;}
    .btn-red{background:#dc3545;color:#fff;}
    .stat{font-size:24px;font-weight:bold;color:#28a745;margin:20px 0;}
    .tips{color:#666;font-size:12px;text-align:left;background:#f8f9fa;padding:10px;border-radius:5px;margin-top:20px;}
    .progress{background:#e9ecef;height:20px;border-radius:10px;overflow:hidden;margin:20px 0;}
    .bar{background:#28a745;height:100%;width:100%;animation:stripes 1s linear infinite;background-image:linear-gradient(45deg,rgba(255,255,255,.15) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.15) 50%,rgba(255,255,255,.15) 75%,transparent 75%,transparent);background-size:1rem 1rem;}
    @keyframes stripes{from{background-position:1rem 0}to{background-position:0 0}}
</style></head><body><div class="box">';

// --- 逻辑区 ---

if ($action == 'view') {
    // 1. 统计重复数据总量（只查询，不删除，速度快）
    // 这种写法比 JOIN 快很多，只查同名数量大于1的
    $sql_count = "SELECT count(*) as c FROM (
                    SELECT vod_name FROM videos GROUP BY vod_name HAVING count(*) > 1
                  ) as temp_table";
    $count = $db->query($sql_count)->fetch_assoc()['c'];

    echo "<h2>🎬 视频重复检测</h2>";
    
    if ($count > 0) {
        echo "<p>发现有 <b>$count</b> 组视频存在同名重复。</p>";
        echo "<p>每次清理 $limit 条，自动循环直到完成。</p>";
        echo "<a href='clean.php?action=run' class='btn btn-blue'>🚀 开始一键去重</a>";
    } else {
        echo "<div class='stat'>✅ 恭喜，暂无重复视频！</div>";
        echo "<p>数据库非常干净，无需操作。</p>";
        echo "<a href='admin.php' class='btn btn-blue'>返回后台</a>";
    }

} elseif ($action == 'run') {
    // 2. 执行分批删除 (核心防卡死逻辑)
    
    // 使用子查询 + LIMIT 限制删除数量，绝对不会锁表
    // 逻辑：找出重复的，保留 ID 最大的，删除 ID 较小的
    $sql_clean = "DELETE FROM videos 
                  WHERE id IN (
                      SELECT id FROM (
                          SELECT v1.id FROM videos v1
                          JOIN videos v2 ON v1.vod_name = v2.vod_name 
                          WHERE v1.id < v2.id
                          LIMIT $limit
                      ) as temp_ids
                  )";
    
    $db->query($sql_clean);
    $affected = $db->affected_rows;

    if ($affected > 0) {
        // 还有数据被删除，说明没删完，继续刷新页面
        echo "<h2>♻️ 正在清理中...</h2>";
        echo "<div class='progress'><div class='bar'></div></div>";
        echo "<p>本次已清理：<span style='color:red'>$affected</span> 条数据</p>";
        echo "<p>正在自动跳转下一批，请勿关闭页面...</p>";
        echo "<script>setTimeout(function(){ window.location.reload(); }, 500);</script>"; // 0.5秒后刷新
    } else {
        // 删除行数为0，说明删完了
        echo "<h2>🎉 清理完毕！</h2>";
        echo "<div class='stat'>所有重复视频已删除</div>";
        echo "<p>共保留了最新发布的视频，旧数据已清理。</p>";
        echo "<a href='clean.php' class='btn btn-blue'>返回检查</a>";
        echo "<a href='admin.php' class='btn btn-red'>返回后台</a>";
    }
}

// --- 尾部 ---
echo '<div class="tips">
    <strong>💡 为什么这个方法快？</strong><br>
    它没有试图一次性比对几十万条数据，而是每次只抓取 '.$limit.' 条“叛徒”拉出去枪毙。<br>
    清理完这一小批后，立即释放数据库资源，让服务器“喘口气”，然后再进行下一轮。<br>
    这就是 CMS 系统处理大数据的标准逻辑。
</div>';
echo '</div></body></html>';
?>