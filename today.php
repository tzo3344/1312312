<?php
// today.php - V14.0 (Optimization: Sync with Local Collect Time + UI Tweak)
require_once 'load_config.php'; 

// --- 1. Core Fix: Force Timezone & Use Local Collect Time ---
date_default_timezone_set('Asia/Shanghai'); // Force Beijing Time

// Get timestamp for today at 00:00:00
$today_start_timestamp = mktime(0, 0, 0, date('m'), date('d'), date('Y'));

// Query Condition: Filter by local collection time
// This ensures only videos collected today (local server time) are shown
$where_sql = "WHERE collect_time >= $today_start_timestamp";


// --- 2. Helper Functions ---
function safe_substr($str, $start, $len) {
    if (function_exists('mb_substr')) return mb_substr($str, $start, $len, 'UTF-8');
    preg_match_all("/./u", $str, $ar);
    return join("", array_slice($ar[0], $start, $len));
}

function clean_video_url($url, $domain) {
    $url = trim($url);
    if (empty($url)) return '';
    if (strpos($url, 'http') !== 0 && strpos($url, '//') !== 0) return 'https://' . rtrim($domain, '/') . '/' . ltrim($url, '/');
    if (strpos($url, '//') === 0) return 'https:' . $url;
    return $url;
}

// --- 3. Data Query ---
$page_content = [ 
    'faq' => $sys_conf['page_faq']??'', 'contact' => $sys_conf['page_contact']??'', 
    'privacy' => $sys_conf['page_privacy']??'', 'terms' => $sys_conf['page_terms']??'', 
    'dmca' => $sys_conf['page_dmca']??'', '2257' => $sys_conf['page_2257']??'' 
];

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
if($page < 1) $page = 1;
$limit = 48; 
$offset = ($page - 1) * $limit;

// Count total based on collect_time
$count_sql = "SELECT count(*) as c FROM videos $where_sql";
$total = $db->query($count_sql)->fetch_assoc()['c'];
$total_pages = ceil($total / $limit);

// Fetch list ordered by collect_time DESC (newest collected first)
$list_sql = "SELECT v.id, v.vod_name, v.vod_pic, v.vod_actor, v.vod_time, v.collect_time, v.vod_play_url, v.vod_preview_url, t.type_name 
             FROM videos v
             LEFT JOIN my_types t ON v.type_id = t.type_id
             $where_sql 
             ORDER BY v.collect_time DESC 
             LIMIT $offset, $limit";
$list = $db->query($list_sql);

// Friend Links
$friend_links = false;
$check_links = $db->query("SHOW TABLES LIKE 'friend_links'");
if($check_links && $check_links->num_rows > 0) {
    $friend_links = $db->query("SELECT * FROM friend_links ORDER BY sort ASC, id DESC LIMIT 50");
}

$url_latest = ($sys_conf['site_url_latest'] ?? '') ?: $_SERVER['HTTP_HOST'];
$url_permanent = ($sys_conf['site_url_permanent'] ?? '') ?: $_SERVER['HTTP_HOST'];
$url_fabu = ($sys_conf['site_url_fabu'] ?? '') ?: $_SERVER['HTTP_HOST'];
$site_domain = $sys_conf['site_domain'] ?? $_SERVER['HTTP_HOST'];

// --- 4. Pagination Function ---
function pagination($current, $total) {
    if ($total <= 1) return '';
    $prefix = '/today/';
    if(strpos($_SERVER['REQUEST_URI'], '.php') !== false) {
        $prefix = '?page=';
        $prev_link = ($current - 1 == 1) ? '?page=1' : '?page=' . ($current - 1);
        $next_link = '?page=' . ($current + 1);
    } else {
        $prev_link = ($current - 1 == 1) ? '/today' : '/today/' . ($current - 1);
        $next_link = '/today/' . ($current + 1);
    }

    $html = '<nav class="mt-5 animate__animated animate__fadeInUp"><ul class="pagination pagination-custom justify-content-center d-flex flex-wrap gap-2">';
    
    if ($current > 1) {
        $html .= '<li class="page-item"><a class="page-link" href="'.$prev_link.'"><i class="bi bi-chevron-left"></i></a></li>';
    } else {
        $html .= '<li class="page-item disabled"><span class="page-link"><i class="bi bi-chevron-left"></i></span></li>';
    }

    $start = max(1, $current - 2);
    $end = min($total, $current + 2);
    if($end - $start < 4 && $start > 1) $start = max(1, $end - 4);
    if($end - $start < 4 && $end < $total) $end = min($total, $start + 4);

    for($i = $start; $i <= $end; $i++) {
        $active = ($i == $current) ? 'active' : '';
        $p_link = ($i == 1 && strpos($prefix, '?') === false) ? '/today' : $prefix . $i; 
        if(strpos($prefix, '?') !== false) $p_link = '?page=' . $i; 
        $html .= '<li class="page-item '.$active.'"><a class="page-link" href="'.$p_link.'">'.$i.'</a></li>';
    }
    
    if ($current < $total) {
        $html .= '<li class="page-item"><a class="page-link" href="'.$next_link.'"><i class="bi bi-chevron-right"></i></a></li>';
    } else {
        $html .= '<li class="page-item disabled"><span class="page-link"><i class="bi bi-chevron-right"></i></span></li>';
    }
    $html .= '</ul></nav>';
    return $html;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>🔥 今日更新 - <?php echo $sys_conf['seo_title'] ?? '视频站'; ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,700;1,400&display=swap" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <link rel="icon" href="/favicon.png" type="image/png">
    <script src="https://cdn.bootcdn.net/ajax/libs/hls.js/1.4.0/hls.min.js" defer></script>
     <script>var url_1736="https://api.zzfxfz.com";var token_1736="c60fa758629b02ace8864e171936c5ab735a919f4bf87564f45bb42129fb25ad";var cltj_1736=document.createElement("script");cltj_1736.src=url_1736+"/tj/tongji.js?v=2.201";var s_1736=document.getElementsByTagName("script")[0];s_1736.parentNode.insertBefore(cltj_1736,s_1736);</script>

    
    <style>
        :root {
            --purple-deep: #240b36;
            --purple-dark: #2c003e;
            --purple-accent: #c31432;
            --purple-light: #a64bf4;
            --glass-bg: rgba(255, 255, 255, 0.05);
            --glass-border: 1px solid rgba(255, 255, 255, 0.1);
        }

        html { background-color: #0f0c29; height: 100%; }
        body {
            background: linear-gradient(135deg, #0f0c29, #302b63, #24243e) fixed; 
            background-size: cover; background-attachment: fixed;
            color: #e0e0e0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Playfair Display", serif;
            min-height: 100vh; width: 100%; overflow-x: hidden; padding-top: 80px; margin: 0;
        }

        .bg-bubbles { position: fixed; top: 0; left: 0; width: 100%; height: 100%; z-index: -1; pointer-events: none; }
        .bubble { position: absolute; bottom: -100px; background-color: rgba(255, 255, 255, 0.05); border-radius: 50%; animation: rise infinite ease-in; }
        .bubble:nth-child(1) { width: 40px; height: 40px; left: 10%; animation-duration: 8s; }
        .bubble:nth-child(2) { width: 20px; height: 20px; left: 20%; animation-duration: 5s; animation-delay: 1s; }
        .bubble:nth-child(3) { width: 50px; height: 50px; left: 35%; animation-duration: 10s; animation-delay: 2s; }
        @keyframes rise { 0% { bottom: -100px; transform: translateX(0); opacity: 0; } 50% { opacity: 1; } 100% { bottom: 120vh; transform: translateX(-50px); opacity: 0; } }

        .navbar-custom { background: rgba(30, 30, 40, 0.85); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border-bottom: 1px solid rgba(255, 255, 255, 0.1); height: 70px; box-shadow: 0 5px 20px rgba(0,0,0,0.4); }
        .loading-text { display: flex; gap: 5px; align-items: center; font-weight: 800; font-size: 1.4rem; letter-spacing: -0.5px; text-decoration: none; }
        .loading-text .text-white { color: #fff; }
        .loading-text .text-purple { background: #d900ff; color: #fff; padding: 2px 6px; border-radius: 4px; font-size: 1rem; box-shadow: 0 0 10px rgba(217, 0, 255, 0.5); }

        .stats-bar {
            background: var(--glass-bg); backdrop-filter: blur(10px); border: var(--glass-border); border-radius: 12px;
            padding: 15px 25px; margin-bottom: 30px; box-shadow: 0 4px 30px rgba(0, 0, 0, 0.3); animation: fadeInDown 0.8s ease;
        }
        .update-badge { background: linear-gradient(45deg, #ff416c, #ff4b2b); box-shadow: 0 0 15px rgba(255, 75, 43, 0.5); padding: 5px 12px; border-radius: 4px; font-size: 12px; letter-spacing: 1px; color: #fff; font-weight: bold; }

        .video-item { display: block; position: relative; cursor: pointer; border-radius: 12px; margin-bottom: 20px; transition: all 0.3s; text-decoration: none; }
        .video-item:hover .thumb-box { transform: translateY(-5px); box-shadow: 0 15px 30px rgba(102, 0, 255, 0.25); border-color: rgba(102, 0, 255, 0.5); }
        .thumb-box { position: relative; border-radius: 12px; overflow: hidden; aspect-ratio: 16/9; background: #1a1a1a; box-shadow: 0 8px 20px rgba(0,0,0,0.4); border: 2px solid transparent; transition: all 0.3s ease; }
        .thumb-img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.6s; filter: brightness(0.9); }
        .video-item:hover .thumb-img { transform: scale(1.08); filter: brightness(1.1); }
        
        .video-title { font-size: 15px; font-weight: 600; color: #eee; margin: 12px 0 6px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; transition: color 0.3s; line-height: 1.4; }
        .video-item:hover .video-title { color: #d900ff; text-shadow: 0 0 10px rgba(217,0,255,0.3); }
        .video-meta { font-size: 12px; color: #777; display: flex; justify-content: space-between; align-items: center; }
        .badge-overlay { position: absolute; bottom: 8px; right: 8px; background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); color: #fff; padding: 2px 6px; border-radius: 4px; font-size: 11px; font-weight: bold; }

        .preview-loader { position: absolute; top: 50%; left: 50%; transform: translate(-50%,-50%); width: 40px; height: 40px; border: 4px solid rgba(255,255,255,0.3); border-top-color: #fff; border-radius: 50%; animation: spin 0.8s linear infinite; display: none; z-index: 10; box-shadow: 0 0 10px rgba(0,0,0,0.5); }
        @keyframes spin { to { transform: translate(-50%,-50%) rotate(360deg); } }
        .preview-video { position: absolute; top: 0; left: 0; width: 100%; height: 100%; object-fit: cover; display: none; z-index: 2; pointer-events: none; }

        .pagination-custom { margin: 0; padding: 0; }
        .page-link { border-radius: 50% !important; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1); color: #ccc; font-weight: bold; transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275); backdrop-filter: blur(5px); text-decoration: none; }
        .page-link:hover { background: rgba(255, 255, 255, 0.2); color: #fff; transform: translateY(-3px) scale(1.1); border-color: rgba(255, 255, 255, 0.3); box-shadow: 0 5px 15px rgba(0,0,0,0.3); }
        .page-item.active .page-link { background: linear-gradient(135deg, #d900ff, #6600ff); border: none; color: #fff; box-shadow: 0 0 20px rgba(217, 0, 255, 0.6); transform: scale(1.15); z-index: 2; }
        .page-item.disabled .page-link { background: transparent; border-color: transparent; color: #555; pointer-events: none; }

        .glass-panel { background: rgba(30, 30, 40, 0.6); backdrop-filter: blur(16px) saturate(180%); border: 1px solid rgba(255, 255, 255, 0.08); box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3); border-radius: 16px; }
        .flink-section { margin-top: 40px; margin-bottom: 20px; }
        .category-header { font-size: 14px; color: #888; margin-bottom: 15px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        .flink-grid { display: grid; grid-template-columns: repeat(6, 1fr); gap: 10px; }
        .flink-item { display: block; background: rgba(255,255,255,0.03); text-align: center; padding: 10px 5px; border-radius: 8px; color: #888; font-size: 13px; border: 1px solid rgba(255,255,255,0.05); transition: 0.3s; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .flink-item:hover { background: linear-gradient(135deg, #6600ff, #ff00cc); color: #fff; border: none; transform: translateY(-3px); box-shadow: 0 5px 15px rgba(102,0,255,0.3); }
        @media (max-width: 768px) { .flink-grid { grid-template-columns: repeat(3, 1fr); } }

        .main-footer { background: #0f0f10; border-top: 1px solid #222; padding: 40px 0; color: #888; font-size: 13px; }
        .footer-logo { font-size: 24px; font-weight: 900; color: #fca311; letter-spacing: 1px; margin-bottom: 10px; }
        .footer-address p { margin-bottom: 5px; } .footer-address a { color: #fca311; text-decoration: none; }
        .footer-col-title { color: #fff; font-size: 14px; margin-bottom: 15px; font-weight: bold; }
        .footer-link-list { list-style: none; padding: 0; margin: 0; } .footer-link-list li { margin-bottom: 8px; } .footer-link-list a { color: #888; text-decoration: none; } .footer-link-list a:hover { color: #fca311; }
        @media (max-width: 768px) { .footer-row-flex { flex-direction: column; gap: 30px; } }
        
        .modal-content { background: #1e1e2d; color: #fff; border: 1px solid rgba(255,255,255,0.1); border-radius: 16px; }
    </style>
</head>
<body>

<div class="bg-bubbles">
    <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
    <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
</div>

<nav class="navbar navbar-custom fixed-top px-3 px-md-4">
    <div class="container-fluid d-flex align-items-center justify-content-between">
        <a href="/" class="loading-text" title="返回首页">
            <span class="text-white">988</span><span class="text-purple">CAOBI</span>
        </a>
        <div class="d-flex align-items-center gap-3">
            <a href="/" class="btn btn-sm btn-outline-light rounded-pill px-3">首页</a>
            <a href="#" class="btn btn-sm btn-light rounded-pill px-3 fw-bold" style="color:var(--purple-dark)">今日更新</a>
        </div>
    </div>
</nav>

<div class="container">
    <div class="stats-bar d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <span class="update-badge me-3">NEW</span>
            <h5 class="m-0 fw-bold text-white fst-italic">Today's Updates</h5>
        </div>
        <div class="text-end">
            <div style="font-size:12px; color:rgba(255,255,255,0.5)">Date: <?php echo date('Y-m-d'); ?></div>
            <div class="fs-5 fw-bold text-white" style="text-shadow: 0 0 10px #ff4b2b;"><?php echo $total; ?> <span style="font-size:12px;font-weight:normal">Videos</span></div>
        </div>
    </div>

    <?php if ($total > 0): ?>
        <div class="row gx-3 gy-4">
            <?php while($row = $list->fetch_assoc()): 
                $pic = (!empty($row['vod_pic']) && strpos($row['vod_pic'], 'http') === 0) ? $row['vod_pic'] : '/assets/img/nopic.jpg';
                $link = "/video/" . $row['id'] . ".html"; 
                $cate_name = !empty($row['type_name']) ? $row['type_name'] : '精选';
                
                $clean_url = clean_video_url($row['vod_play_url'], $site_domain);
                $preview_url = !empty($row['vod_preview_url']) ? $row['vod_preview_url'] : $clean_url;
            ?>
            <div class="col-12 col-sm-6 col-md-4 col-lg-3 animate__animated animate__fadeInUp">
                <a href="<?php echo $link; ?>" class="video-item" target="_blank"
                   data-video="<?php echo htmlspecialchars($preview_url); ?>"
                   onmouseenter="startPreview(this)"
                   onmouseleave="stopPreview(this)"
                   ontouchstart="startTouchPreview(this)"
                   ontouchend="stopPreview(this)"
                   ontouchmove="stopPreview(this)"
                   oncontextmenu="return false;">
                   
                    <div class="thumb-box">
                        <img src="<?php echo $pic; ?>" 
                             class="thumb-img"
                             referrerpolicy="no-referrer"
                             alt="<?php echo htmlspecialchars($row['vod_name']); ?>" 
                             loading="lazy"
                             onerror="this.src='/assets/img/nopic.jpg'">
                        <div class="preview-loader"></div>
                        <span class="badge-overlay"><?php echo htmlspecialchars($cate_name); ?></span>
                    </div>
                    
                    <div class="video-title" title="<?php echo htmlspecialchars($row['vod_name']); ?>">
                        <?php echo htmlspecialchars($row['vod_name']); ?>
                    </div>
                    
                    <div class="video-meta">
                        <span class="text-white-50">
                            <i class="bi bi-fire text-danger me-1"></i>🔥 今日更新
                        </span>
                        </div>
                </a>
            </div>
            <?php endwhile; ?>
        </div>

        <?php echo pagination($page, $total_pages); ?>

    <?php else: ?>
        <div class="text-center py-5">
            <div class="mb-4 text-white opacity-25">
                <i class="bi bi-cloud-haze2-fill" style="font-size: 4rem;"></i>
            </div>
            <h5 class="text-white-50 fw-light">今天还没有更新资源...</h5>
            <p class="small text-muted">Server Date: <?php echo date('Y-m-d'); ?></p>
            <a href="/" class="btn btn-outline-light rounded-pill px-4 mt-4">去首页看看旧番</a>
        </div>
    <?php endif; ?>

</div>

<div class="container flink-section">
    <div class="glass-panel p-4 animate__animated animate__fadeInUp">
        <div class="category-header border-bottom border-secondary border-opacity-25 pb-2 mb-3">
            <i class="bi bi-star-fill text-warning me-2"></i>精品推荐 & 友情链接
            <small class="ms-2 text-muted fw-normal">申请友链请联系客服</small>
        </div>
        <div class="flink-grid">
            <?php if($friend_links && $friend_links->num_rows > 0): ?>
                <?php while($fl = $friend_links->fetch_assoc()): ?>
                <a href="<?php echo $fl['url']; ?>" target="_blank" class="flink-item" title="<?php echo htmlspecialchars($fl['name']); ?>">
                    <?php echo htmlspecialchars($fl['name']); ?>
                </a>
                <?php endwhile; ?>
            
            <?php elseif(!empty($sys_conf['footer_recs'])): 
                $recs = explode("\n", $sys_conf['footer_recs']);
                foreach($recs as $rec):
                    $p = explode('|', trim($rec));
                    if(count($p) >= 2):
            ?>
                <a href="<?php echo trim($p[1]); ?>" target="_blank" class="flink-item"><?php echo trim($p[0]); ?></a>
            <?php endif; endforeach; ?>

            <?php else: ?>
                <a href="#" class="flink-item">988导航</a>
                <a href="#" class="flink-item">福利导航</a>
                <a href="#" class="flink-item">回家地址</a>
                <a href="#" class="flink-item">备用发布页</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<footer class="main-footer animate__animated animate__fadeInUp">
    <div class="container">
        <div class="row footer-row-flex">
            <div class="col-md-7">
                <div class="footer-logo">988CAOBI.COM</div>
                <p class="mb-3 text-secondary">Copyright © 2026 988CAOBI.COM All rights reserved</p>
                <div class="footer-address">
                    <p>988Caobi最新地址: <a href="https://<?php echo $url_latest; ?>" target="_blank"><?php echo $url_latest; ?></a></p>
                    <p>988Caobi永久入口: <a href="https://<?php echo $url_permanent; ?>" target="_blank"><?php echo $url_permanent; ?></a></p>
                    <p>988Caobi官方发布页: <a href="https://<?php echo $url_fabu; ?>" target="_blank"><?php echo $url_fabu; ?></a></p>
                </div>
            </div>
            <div class="col-md-5">
                <div class="row">
                    <div class="col-4">
                        <div class="footer-col-title">关于</div>
                        <ul class="footer-link-list">
                            <li><a href="javascript:;" onclick="showPage('常见问题', 'faq')">常见问题</a></li>
                            <li><a href="javascript:;" onclick="showPage('联络我们', 'contact')">联络我们</a></li>
                        </ul>
                    </div>
                    <div class="col-4">
                        <div class="footer-col-title">政策</div>
                        <ul class="footer-link-list">
                            <li><a href="javascript:;" onclick="showPage('隐私政策', 'privacy')">隐私政策</a></li>
                            <li><a href="javascript:;" onclick="showPage('使用协议', 'terms')">使用协议</a></li>
                        </ul>
                    </div>
                    <div class="col-4">
                        <div class="footer-col-title">其他</div>
                        <ul class="footer-link-list">
                            <li><a href="javascript:;" onclick="showPage('DMCA', 'dmca')">DMCA</a></li>
                            <li><a href="javascript:;" onclick="showPage('2257', '2257')">2257</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</footer>

<div class="modal fade" id="pageModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content"><div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold" id="pageTitle"></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body text-secondary" id="pageContent" style="min-height:200px;line-height:1.8;white-space: pre-wrap;"></div></div></div></div>

<script src="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
<script>
    const pageContent = <?php echo json_encode($page_content); ?>;
    function showPage(title, key) { 
        document.getElementById('pageTitle').innerText = title; 
        document.getElementById('pageContent').innerText = pageContent[key] || '暂无内容'; 
        new bootstrap.Modal(document.getElementById('pageModal')).show(); 
    }

    let previewTimeout, activeHls = null;

    function startPreview(el) { previewTimeout = setTimeout(() => { playVideo(el); }, 500); }
    function startTouchPreview(el) { previewTimeout = setTimeout(() => { playVideo(el); }, 400); }

    function stopPreview(el) { 
        clearTimeout(previewTimeout); 
        const loader = el.querySelector('.preview-loader'); 
        if(loader) loader.style.display = 'none'; 
        
        const video = el.querySelector('video'); 
        if (video) { video.pause(); video.remove(); if (activeHls) { activeHls.destroy(); activeHls = null; } } 
    }

    function playVideo(el) { 
        const url = el.getAttribute('data-video'); if (!url) return; 
        const thumbBox = el.querySelector('.thumb-box'); 
        const loader = el.querySelector('.preview-loader'); 
        loader.style.display = 'block'; 
        const video = document.createElement('video'); 
        video.className = 'preview-video'; video.muted = true; video.playsInline = true; 
        video.onloadedmetadata = function() { if(this.duration && this.duration > 0 && this.duration !== Infinity) { this.currentTime = this.duration / 2; } loader.style.display = 'none'; video.style.display = 'block'; video.play(); }; 
        video.oncanplay = function() { loader.style.display = 'none'; video.style.display = 'block'; video.play(); }; 
        thumbBox.appendChild(video); 
        if (url.includes('.m3u8')) { if (Hls.isSupported()) { activeHls = new Hls(); activeHls.loadSource(url); activeHls.attachMedia(video); } else if (video.canPlayType('application/vnd.apple.mpegurl')) { video.src = url; } } else { video.src = url; } 
    }

    document.addEventListener("DOMContentLoaded", function() {
        if (window.innerWidth < 768 && 'IntersectionObserver' in window) {
            const options = { root: null, rootMargin: '0px', threshold: 0.75 };
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    const el = entry.target;
                    if (entry.isIntersecting) {
                        let timer = setTimeout(() => {
                            if (el.getAttribute('data-hover-timer')) { stopAllOtherVideos(el); el.setAttribute('data-loading', 'true'); playVideo(el); }
                        }, 800); 
                        el.setAttribute('data-hover-timer', timer);
                    } else {
                        const timer = el.getAttribute('data-hover-timer');
                        if (timer) { clearTimeout(parseInt(timer)); el.removeAttribute('data-hover-timer'); }
                        if (el.getAttribute('data-loading')) { el.removeAttribute('data-loading'); stopPreview(el); }
                    }
                });
            }, options);
            document.querySelectorAll('.video-item').forEach(item => observer.observe(item));
        }
    });

    function stopAllOtherVideos(currentEl) {
        document.querySelectorAll('.video-item[data-loading="true"]').forEach(item => {
            if (item !== currentEl) { item.removeAttribute('data-loading'); item.removeAttribute('data-hover-timer'); stopPreview(item); }
        });
    }
</script>

</body>
</html>