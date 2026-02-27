<?php
// collect.php - V18.0 (Feature: 增加 collect_time 本地采集时间字段)
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';
// Release Resource Limits
@ini_set('memory_limit', '1024M');
@ini_set('max_execution_time', 0);
@set_time_limit(0);
date_default_timezone_set('Asia/Shanghai'); // 采集也强制北京时间

// ★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★
// ★★★ 预览片生成函数（保持不变） ★★★
// ★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★★
function generatePreviewFromM3u8($m3u8_url, $video_id, $site_domain) {
    global $db;

    // 临时目录和预览目录
    $temp_dir     = __DIR__ . '/temp/';
    $preview_dir  = __DIR__ . '/uploads/previews/';
    if (!is_dir($temp_dir))    mkdir($temp_dir, 0777, true);
    if (!is_dir($preview_dir)) mkdir($preview_dir, 0777, true);

    $temp_file    = $temp_dir . $video_id . '.ts';
    $preview_file = $preview_dir . $video_id . '.mp4';
    $preview_url  = rtrim($site_domain, '/') . '/uploads/previews/' . $video_id . '.mp4';

    if (file_exists($preview_file)) {
        $db->query("UPDATE videos SET vod_preview_url = '" . $db->real_escape_string($preview_url) . "' WHERE id = " . intval($video_id));
        return true;
    }

    $cmd_download = sprintf(
        'ffmpeg -user_agent "Mozilla/5.0" -headers "Referer: %s" -i "%s" -t 40 -c copy -bsf:a aac_adtstoasc "%s" -y > /dev/null 2>&1',
        escapeshellarg($m3u8_url),
        escapeshellarg($m3u8_url),
        escapeshellarg($temp_file)
    );
    exec($cmd_download);

    if (!file_exists($temp_file) || filesize($temp_file) < 100 * 1024) {
        @unlink($temp_file);
        return false; 
    }

    $cmd_preview = sprintf(
        'ffmpeg -i "%s" -filter_complex '
        . '"[0:v]trim=0:1,setpts=PTS-STARTPTS[v0];'
        . '[0:v]trim=4:5,setpts=PTS-STARTPTS[v1];'
        . '[0:v]trim=8:9,setpts=PTS-STARTPTS[v2];'
        . '[0:v]trim=12:13,setpts=PTS-STARTPTS[v3];'
        . '[0:v]trim=16:17,setpts=PTS-STARTPTS[v4];'
        . '[0:v]trim=20:21,setpts=PTS-STARTPTS[v5];'
        . '[0:v]trim=24:25,setpts=PTS-STARTPTS[v6];'
        . '[0:v]trim=28:29,setpts=PTS-STARTPTS[v7];'
        . '[0:v]trim=32:33,setpts=PTS-STARTPTS[v8];'
        . '[0:v]trim=36:37,setpts=PTS-STARTPTS[v9];'
        . '[v0][v1][v2][v3][v4][v5][v6][v7][v8][v9]concat=n=10:v=1:a=0[outv]" '
        . '-map "[outv]" -c:v libx264 -preset veryfast -crf 28 -movflags +faststart "%s" -y > /dev/null 2>&1 &',
        escapeshellarg($temp_file),
        escapeshellarg($preview_file)
    );

    exec($cmd_preview); 
    @unlink($temp_file);
    $db->query("UPDATE videos SET vod_preview_url = '" . $db->real_escape_string($preview_url) . "' WHERE id = " . intval($video_id));
    return true;
}

// Enhanced CURL
function curl_get_fast($url) {
    $ch = curl_init();
    $uas = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
    ];
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => 1,
        CURLOPT_SSL_VERIFYPEER => 0,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_USERAGENT => $uas[array_rand($uas)],
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    return $res;
}

// ============================================================
// ★★★ Dynamic Source Loader (Sync from DB) ★★★
// ============================================================
$apis = [];
$player_flags = [];
$res = $db->query("SELECT name, url, play_from, note FROM source_apis WHERE status=1");
while ($row = $res->fetch_assoc()) {
    $apis[$row['name']] = $row['url'];
    $player_flags[$row['name']] = !empty($row['play_from']) ? $row['play_from'] : 'm3u8';
}

// ============================================================
// ★★★ Backend API ★★★
// ============================================================
if (isset($_GET['action'])) {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json');
    error_reporting(0);
    
    $act = $_GET['action'];
    $hours = $_GET['h'] ?? '24';
    $site_key = $_GET['key'] ?? '';
    
    // 1. Init Task
    if ($act === 'init') {
        if (!isset($apis[$site_key])) {
            echo json_encode(['code'=>0, 'msg'=>'资源站不存在或已禁用']); exit;
        }
        $api_url = $apis[$site_key];
        $api_url .= (strpos($api_url, '?')!==false ? '&' : '?') . "ac=detail&pg=1";
        if ($hours != 'all') $api_url .= "&h=" . intval($hours);
        
        $json = curl_get_fast($api_url);
        $data = json_decode($json, true);
        
        if ($data && isset($data['pagecount'])) {
            echo json_encode(['code'=>1, 'pagecount'=>intval($data['pagecount']), 'recordcount'=>intval($data['recordcount'])]);
        } else {
            echo json_encode(['code'=>0, 'msg'=>'无法连接资源站或返回格式错误']);
        }
        exit;
    }
    
    // 2. Collect Specific Page
    if ($act === 'collect_page') {
        $pg = intval($_GET['pg']);
        if (!isset($apis[$site_key])) { echo json_encode(['code'=>0, 'msg'=>'Key Error']); exit; }
        
        $current_play_from = $player_flags[$site_key] ?? 'm3u8';
        $api_url = $apis[$site_key];
        $api_url = preg_replace('/[&?]pg=\d+/', '', $api_url);
        $api_url .= (strpos($api_url, '?')!==false ? '&' : '?') . "ac=detail&pg=$pg";
        if ($hours != 'all') $api_url .= "&h=" . intval($hours);
        
        $json = curl_get_fast($api_url);
        $data = json_decode($json, true);
        
        if (!$data || !isset($data['list'])) {
            echo json_encode(['code'=>0, 'msg'=>"第 $pg 页解析失败"]); exit;
        }
        
        $rules = $db->query("SELECT * FROM type_rules")->fetch_all(MYSQLI_ASSOC);
        $count = 0;
        
        if (!empty($data['list'])) {
            foreach ($data['list'] as $v) {
                
                // -------------------------------------------------------
                // ★ 0. 安全过滤：检查标题是否包含违禁词
                // -------------------------------------------------------
                $filter_raw = $sys_conf['collect_filter_words'] ?? '';
                if (!empty($filter_raw)) {
                    $bad_words = preg_split('/[,，]/', $filter_raw);
                    foreach ($bad_words as $bw) {
                        $bw = trim($bw);
                        if (!empty($bw) && mb_strpos($v['vod_name'], $bw) !== false) {
                            continue 2;
                        }
                    }
                }
                
                // -------------------------------------------------------
                // 1. Category Matching
                // -------------------------------------------------------
                $my_tid = 0;
                foreach ($rules as $r) {
                    if (stripos($v['type_name'], $r['keyword']) !== false) {
                        $my_tid = $r['local_type_id'];
                        break;
                    }
                }
                if ($my_tid == 0) continue;

                // -------------------------------------------------------
                // ★ 优化核心：标题重复检测 (在解析链接前拦截，极大提高效率)
                // -------------------------------------------------------
                $name_check = $db->real_escape_string($v['vod_name']);
                // 查询数据库是否已存在同名视频
                $dup_check = $db->query("SELECT id FROM videos WHERE vod_name = '$name_check' LIMIT 1");
                if ($dup_check && $dup_check->num_rows > 0) {
                    // 如果存在同名视频，直接跳过当前循环，不进行后续处理
                    continue; 
                }
                // -------------------------------------------------------
                
                // 2. Extract M3U8
                $play_url = "";
                $raw_str = $v['vod_play_url'] ?? $v['vod_url'] ?? '';
                $arr = explode('#', $raw_str);
                foreach ($arr as $u) {
                    if (strpos($u, '.m3u8') !== false) {
                        $p = explode('$', $u);
                        $play_url = count($p) > 1 ? $p[1] : $p[0];
                        break;
                    }
                }
                if (empty($play_url)) {
                      foreach ($arr as $u) {
                        if (strpos($u, '.mp4') !== false) {
                            $p = explode('$', $u);
                            $play_url = count($p) > 1 ? $p[1] : $p[0];
                            break;
                        }
                    }
                }
                
                if (!empty($play_url)) {
                    $rid = $db->real_escape_string($v['vod_id']);
                    $name = $db->real_escape_string($v['vod_name']);
                    $pic = $db->real_escape_string($v['vod_pic']);
                    
                    // ★★★ 关键修改：分开处理源站时间和采集时间 ★★★
                    $vod_time_src = $v['vod_time']; // 源站时间（保留展示）
                    $collect_time_local = time();   // 本地采集时间（用于排序和今日更新）
                    
                    $tag = $db->real_escape_string($v['vod_tag']??'');
                    $remarks = $db->real_escape_string($v['vod_remarks']??'');
                    $site = $db->real_escape_string($site_key);
                    $pf = $db->real_escape_string($current_play_from);
                    
                    // 写入两个时间字段
                    $sql = "INSERT INTO videos (resource_site, resource_id, type_id, vod_name, vod_pic, vod_play_url, vod_play_from, vod_time, collect_time, vod_tag, vod_remarks)
                            VALUES ('$site', '$rid', '$my_tid', '$name', '$pic', '$play_url', '$pf', '$vod_time_src', '$collect_time_local', '$tag', '$remarks')";
                    
                    // 防止并发插入报错
                    $sql = str_replace("INSERT INTO", "INSERT IGNORE INTO", $sql);
                    
                    if ($db->query($sql)) {
                         if ($db->affected_rows > 0) {
                            $count++;
                            
                            // ★★★ 新增：入库成功后自动生成预览 MP4 ★★★
                            $new_video_id = $db->insert_id;
                            if ($new_video_id && strpos($play_url, '.m3u8') !== false) {
                                generatePreviewFromM3u8($play_url, $new_video_id, $sys_conf['site_domain']);
                            }
                         }
                    }
                }
            }
        }
        echo json_encode(['code'=>1, 'count'=>$count]);
        exit;
    }
}

// ============================================================
// ★★★ Frontend Console ★★★
// ============================================================
$source_list = [];
$res = $db->query("SELECT name, note, play_from FROM source_apis WHERE status=1 ORDER BY id ASC");
while ($row = $res->fetch_assoc()) {
    $label = $row['note'] ?: $row['name'];
    if (!empty($row['play_from']) && $row['play_from'] !== 'm3u8') {
        $label .= ' [' . $row['play_from'] . ']';
    }
    $source_list[] = ['key' => $row['name'], 'name' => $label];
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>极速采集控制台</title>
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.1.3/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f0f2f5; padding: 20px; font-family: 'Microsoft YaHei', sans-serif; }
        .console-card { background: #fff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); overflow: hidden; }
        .console-header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #fff; padding: 15px 20px; }
        .log-box { background: #1e1e2d; color: #00ff9d; height: 500px; overflow-y: auto; padding: 15px; font-family: monospace; font-size: 13px; border-top: 5px solid #2a2a35; }
        .log-line { margin-bottom: 4px; border-bottom: 1px dashed #333; padding-bottom: 2px; }
        .stat-num { font-size: 24px; font-weight: bold; color: #333; }
        .progress { height: 10px; border-radius: 5px; background: #e9ecef; }
        .config-row { background: #f8f9fa; padding: 15px; border-bottom: 1px solid #eee; }
    </style>
</head>
<body>
    <div class="container">
        <div class="console-card">
            <div class="console-header d-flex justify-content-between align-items-center">
                <h5 class="m-0">🚀 极速并发采集系统 V18.0 (Collect Time Mode)</h5>
                <div>
                    <a href="admin.php" class="btn btn-sm btn-light text-primary fw-bold">返回后台</a>
                </div>
            </div>

            <div class="config-row">
                <div class="row g-3 align-items-center">
                    <div class="col-auto">
                        <label class="col-form-label fw-bold">采集源:</label>
                    </div>
                    <div class="col-auto">
                        <select id="targetSite" class="form-select form-select-sm" style="min-width: 150px;">
                            <option value="all">🌐 全部资源站 (自动轮询)</option>
                            <?php foreach($source_list as $s): ?>
                            <option value="<?php echo $s['key']; ?>"><?php echo $s['name']; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-auto">
                        <label class="col-form-label fw-bold">范围:</label>
                    </div>
                    <div class="col-auto">
                        <select id="collectHours" class="form-select form-select-sm">
                            <option value="24">最近 24 小时</option>
                            <option value="168">最近 7 天</option>
                            <option value="all">采集所有数据 (慎用)</option>
                        </select>
                    </div>

                    <div class="col-auto">
                        <label class="col-form-label fw-bold">线程:</label>
                    </div>
                    <div class="col-auto">
                        <select id="threadCount" class="form-select form-select-sm">
                            <option value="1">1 线程</option>
                            <option value="3" selected>3 线程 (推荐)</option>
                            <option value="5">5 线程 (极速)</option>
                            <option value="10">10 线程 (狂暴)</option>
                        </select>
                    </div>

                    <div class="col-auto">
                        <button class="btn btn-primary btn-sm px-4" onclick="startEngine()" id="btnStart">🔥 开始采集</button>
                        <button class="btn btn-danger btn-sm px-4" onclick="stopEngine()" id="btnStop" disabled>⛔ 停止</button>
                    </div>
                </div>
            </div>

            <div class="row text-center py-3">
                <div class="col-3 border-end">
                    <small class="text-muted">当前资源站</small>
                    <div class="stat-num text-primary" id="curSite">待命</div>
                </div>
                <div class="col-3 border-end">
                    <small class="text-muted">总进度 (页)</small>
                    <div class="stat-num" id="progressTxt">0 / 0</div>
                </div>
                <div class="col-3 border-end">
                    <small class="text-muted">成功入库</small>
                    <div class="stat-num text-success" id="successCount">0</div>
                </div>
                <div class="col-3">
                    <small class="text-muted">当前线程</small>
                    <div class="stat-num text-warning" id="activeThreads">0</div>
                </div>
            </div>
            
            <div class="px-3 pb-3">
                <div class="progress">
                    <div id="progressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%"></div>
                </div>
            </div>

            <div class="log-box" id="logWindow">
                <div class="text-secondary text-center mt-5">准备就绪... 请选择采集源并点击“开始”。<br><span style="color:#f39c12">已启用：标题去重模式（同名视频不入库）</span></div>
            </div>
        </div>
    </div>

    <script>
        // 全部资源站列表
        const allSites = <?php echo json_encode(array_column($source_list, 'key')); ?>;
        
        let isRunning = false;
        let siteQueue = []; // 待采集的站点队列
        let totalSuccess = 0;
        
        // 单个站点任务变量
        let pageQueue = [];       
        let totalPages = 0;       
        let activeWorkers = 0;
        let maxWorkers = 3;       
        let currentSiteKey = '';
        let currentHours = '24';

        function log(msg, color='white') {
            const box = document.getElementById('logWindow');
            if(box.innerText.includes('准备就绪')) box.innerHTML = '';
            
            const time = new Date().toLocaleTimeString();
            const div = document.createElement('div');
            div.className = 'log-line';
            div.style.color = color;
            div.innerHTML = `[${time}] ${msg}`;
            box.appendChild(div);
            box.scrollTop = box.scrollHeight;
            
            if(box.childNodes.length > 500) box.removeChild(box.firstChild);
        }

        async function startEngine() {
            // 构建站点队列
            const target = document.getElementById('targetSite').value;
            if (target === 'all') {
                siteQueue = [...allSites]; // 复制所有站点
            } else {
                siteQueue = [target]; // 只采集选中的
            }

            if(siteQueue.length === 0) { alert('没有有效的采集源！'); return; }
            
            isRunning = true;
            totalSuccess = 0;
            
            // 锁定UI
            document.getElementById('btnStart').disabled = true;
            document.getElementById('btnStop').disabled = false;
            document.getElementById('targetSite').disabled = true;
            document.getElementById('collectHours').disabled = true;
            document.getElementById('threadCount').disabled = true;
            
            maxWorkers = parseInt(document.getElementById('threadCount').value);
            currentHours = document.getElementById('collectHours').value;
            
            log(`🚀 引擎启动！共 ${siteQueue.length} 个站点任务待执行...`, '#00ff9d');
            
            // 开始处理第一个站点
            processNextSite();
        }

        function stopEngine() {
            isRunning = false;
            log("🛑 用户终止了任务。", 'red');
            resetUI();
        }

        function resetUI() {
            document.getElementById('btnStart').disabled = false;
            document.getElementById('btnStop').disabled = true;
            document.getElementById('targetSite').disabled = false;
            document.getElementById('collectHours').disabled = false;
            document.getElementById('threadCount').disabled = false;
            document.getElementById('activeThreads').innerText = 0;
        }

        // 处理站点队列
        async function processNextSite() {
            if (!isRunning) return;

            // 队列空了，全部完成
            if (siteQueue.length === 0) {
                log("🎉🎉🎉 所有选定任务全部完成！", '#00ff9d');
                alert("所有任务已完成！");
                resetUI();
                return;
            }

            // 取出下一个站点
            currentSiteKey = siteQueue.shift();
            document.getElementById('curSite').innerText = currentSiteKey;
            log(`🌐 [切换站点] 正在连接：${currentSiteKey}...`, 'yellow');

            // 1. 初始化：获取总页数
            try {
                const res = await fetch(`collect.php?action=init&key=${currentSiteKey}&h=${currentHours}`);
                const data = await res.json();
                
                if (data.code === 1) {
                    totalPages = data.pagecount;
                    log(`✅ 连接成功！共 ${totalPages} 页，${data.recordcount} 条数据。`, '#52c41a');
                    
                    // 生成任务队列 [1, 2, ..., totalPages]
                    pageQueue = [];
                    for(let i=1; i<=totalPages; i++) pageQueue.push(i);
                    
                    // 开始多线程调度
                    startScheduler();
                } else {
                    log(`❌ 连接失败：${data.msg}，跳过此站。`, 'red');
                    setTimeout(processNextSite, 1000); // 失败直接下一个
                }
            } catch (e) {
                log(`❌ 网络错误或JSON解析失败，跳过此站。`, 'red');
                setTimeout(processNextSite, 1000);
            }
        }

        // 调度器：负责派发任务给工人
        function startScheduler() {
            const timer = setInterval(() => {
                if (!isRunning) { clearInterval(timer); return; }

                // 更新进度条
                const completed = totalPages - pageQueue.length - activeWorkers;
                const pct = Math.floor(((totalPages - pageQueue.length) / totalPages) * 100);
                document.getElementById('progressTxt').innerText = `${totalPages - pageQueue.length} / ${totalPages}`;
                document.getElementById('progressBar').style.width = pct + '%';
                document.getElementById('activeThreads').innerText = activeWorkers;

                // 本站完成判断
                if (pageQueue.length === 0 && activeWorkers === 0) {
                    clearInterval(timer);
                    log(`🏁 站点 ${currentSiteKey} 采集完毕！`, 'cyan');
                    setTimeout(processNextSite, 2000); // 休息2秒去下一站
                    return;
                }

                // 派活
                if (pageQueue.length > 0 && activeWorkers < maxWorkers) {
                    const page = pageQueue.shift(); 
                    activeWorkers++;
                    runWorker(page);
                }
            }, 200); 
        }

        // 工人：负责采集具体某一页
        function runWorker(page) {
            fetch(`collect.php?action=collect_page&key=${currentSiteKey}&h=${currentHours}&pg=${page}`)
            .then(res => res.json())
            .then(data => {
                if (data.code === 1) {
                    totalSuccess += data.count;
                    document.getElementById('successCount').innerText = totalSuccess;
                    if(data.count > 0) {
                        log(`⚡ 第 ${page} 页：成功入库 ${data.count} 条`, '#aaa');
                    } else {
                        // 如果0条入库，可能是因为都是重复的
                        log(`⚪ 第 ${page} 页：0 条入库 (可能全是重复视频)`, '#666');
                    }
                } else {
                    log(`⚠️ 第 ${page} 页：${data.msg}`, 'orange');
                }
            })
            .catch(err => {
                log(`❌ 第 ${page} 页：网络请求失败`, 'red');
            })
            .finally(() => {
                activeWorkers--; // 工人下班
            });
        }
    </script>
</body>
</html>