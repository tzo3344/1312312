<?php
// index.php - V300.41 (Fixed: Syntax Error & Cleaned Spaces)
// ★★★ 修复：优先开启缓冲，防止 Session 启动前有输出 ★★★
if (substr_count($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip')) ob_start("ob_gzhandler"); else ob_start();
// ★★★ 修复登录状态丢失：保持与 auth_ajax.php 一致的 Session 配置 ★★★
ini_set('session.cookie_path', '/');
ini_set('session.cookie_domain', ''); 
ini_set('session.gc_maxlifetime', 86400 * 7); 
session_set_cookie_params(86400 * 7, '/');
session_start();
header("Content-Type: text/html; charset=utf-8");

require_once 'load_config.php';


// ================= Ad Config (对接后台 System Config) =================
$ads = [
    'popup'       => [ 'img' => $sys_conf['ad_popup_img'] ?? '', 'url' => $sys_conf['ad_popup_link'] ?? '' ],
    'top'         => [ 'img' => $sys_conf['ad_top_img'] ?? '', 'url' => $sys_conf['ad_top_link'] ?? '' ],
    'bottom'      => [ 'img' => $sys_conf['ad_bottom_img'] ?? '', 'url' => $sys_conf['ad_bottom_link'] ?? '' ],
    'side_left'   => [ 'img' => $sys_conf['ad_left_img'] ?? '', 'url' => $sys_conf['ad_left_link'] ?? '' ],
    'side_right'  => [ 'img' => $sys_conf['ad_right_img'] ?? '', 'url' => $sys_conf['ad_right_link'] ?? '' ],
    'mobile_feed' => [ 'img' => $sys_conf['ad_mobile_feed_img'] ?? '', 'url' => $sys_conf['ad_mobile_feed_link'] ?? '' ]
];

// URLs & Config
$site_domain = $sys_conf['site_domain'] ?? 'https://' . $_SERVER['HTTP_HOST'];
$collect_json = $sys_conf['collect_json_url'] ?? '暂未配置';
$collect_xml = $sys_conf['collect_xml_url'] ?? '暂未配置';
$collect_player = $sys_conf['collect_player_url'] ?? '暂未配置';
$collect_player_js = $sys_conf['collect_player_js'] ?? "MacPlayer.Html = '<iframe border=\"0\" src=\"https://www.iwatch.vip/index.php?url=' + MacPlayer.PlayUrl + '\" width=\"100%\" height=\"100%\" marginWidth=\"0\" frameSpacing=\"0\" marginHeight=\"0\" frameBorder=\"0\" scrolling=\"no\" vspale=\"0\" noResize></iframe>'; MacPlayer.Show();";
$url_latest = ($sys_conf['site_url_latest'] ?? '') ?: $site_domain;
$url_permanent = ($sys_conf['site_url_permanent'] ?? '') ?: $site_domain;
$url_fabu = ($sys_conf['site_url_fabu'] ?? '') ?: $site_domain;
$page_content = [ 'faq' => $sys_conf['page_faq']??'', 'contact' => $sys_conf['page_contact']??'', 'privacy' => $sys_conf['page_privacy']??'', 'terms' => $sys_conf['page_terms']??'', 'dmca' => $sys_conf['page_dmca']??'', '2257' => $sys_conf['page_2257']??'' ];
$site_notice = $sys_conf['site_notice'] ?? '';

function clean_video_url($url, $domain) {
    $url = trim($url);
    if (empty($url)) return '';
    if (strpos($url, 'http') !== 0 && strpos($url, '//') !== 0) return rtrim($domain, '/') . '/' . ltrim($url, '/');
    if (strpos($url, '//') === 0) return 'http:' . $url;
    return $url;
}

if (isset($_GET['logout'])) { session_destroy(); header("Location: /"); exit; }

$tid = isset($_GET['t']) ? intval($_GET['t']) : 0;
$wd  = isset($_GET['wd']) ? trim($_GET['wd']) : '';
$pg  = isset($_GET['pg']) ? intval($_GET['pg']) : 1;
$limit = 24; $offset = ($pg - 1) * $limit;
$where = "WHERE 1=1";
if ($tid) $where .= " AND v.type_id = $tid";
if ($wd) { $safe_wd = $db->real_escape_string($wd); $where .= " AND v.vod_name LIKE '%$safe_wd%'"; }

// Query
$list = $db->query("SELECT v.id, v.vod_name, v.vod_pic, v.vod_time, v.vod_hits, v.vod_play_url, t.type_name FROM videos v LEFT JOIN my_types t ON v.type_id = t.type_id $where ORDER BY v.vod_time DESC LIMIT $offset, $limit");
$types = $db->query("SELECT * FROM my_types");
$total = $db->query("SELECT count(*) as c FROM videos v $where")->fetch_assoc()['c'];
$total_pages = ceil($total / $limit);

// Friend Links
$friend_links = false;
$check_links = $db->query("SHOW TABLES LIKE 'friend_links'");
if($check_links && $check_links->num_rows > 0) {
    $friend_links = $db->query("SELECT * FROM friend_links ORDER BY sort ASC, id DESC LIMIT 50");
}

$user_results = [];
if (!empty($wd)) { $safe_wd = $db->real_escape_string($wd); $u_res = $db->query("SELECT id, username, avatar FROM users WHERE username LIKE '%$safe_wd%' OR id = '$safe_wd' LIMIT 6"); if ($u_res) { while($u = $u_res->fetch_assoc()) { $user_results[] = $u; } } }

// SEO
$seo_site_name = $sys_conf['seo_title'] ?: '988资源';
$seo_max_len   = intval($sys_conf['seo_max_title_len'] ?? 60);
$seo_lazy_attr = ($sys_conf['seo_lazy_load'] ?? 0) == 1 ? 'loading="lazy" decoding="async"' : '';

if ($tid > 0) {
    $types_map = []; $t_res = $db->query("SELECT * FROM my_types"); while($t=$t_res->fetch_assoc()) $types_map[$t['type_id']]=$t['type_name'];
    $t_name = $types_map[$tid] ?? '资源列表';
    $rule = $sys_conf['seo_title_rule_list'] ?: '{type_name} - 第{page}页 - {site_name}';
    $seo_title = str_replace(['{type_name}', '{page}', '{site_name}'], [$t_name, $pg, $seo_site_name], $rule);
    $seo_desc = "{$seo_site_name}提供{$t_name}类目下的最新视频，当前为第{$pg}页。";
} elseif (!empty($wd)) {
    $seo_title = "{$wd} - 搜索结果 - 第{$pg}页 - {$seo_site_name}";
    $seo_desc = "关于“{$wd}”的视频搜索结果。";
} else {
    $rule = $sys_conf['seo_title_rule_index'] ?: '{site_name} - {site_desc}';
    $seo_title = str_replace(['{site_name}', '{site_desc}'], [$seo_site_name, $sys_conf['seo_description']], $rule);
    if($pg > 1) $seo_title .= " - 第{$pg}页"; 
    $seo_desc = $sys_conf['seo_description'];
}
if (mb_strlen($seo_title, 'utf-8') > $seo_max_len) { $seo_title = mb_substr($seo_title, 0, $seo_max_len, 'utf-8') . '...'; }
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($seo_title); ?></title>
    <meta name="keywords" content="<?php echo htmlspecialchars($sys_conf['seo_keywords']); ?>">
    <meta name="description" content="<?php echo htmlspecialchars($seo_desc); ?>">
    <?php if(!empty($wd)): ?><meta name="robots" content="noindex, follow"><?php endif; ?>
    
    <meta property="og:title" content="<?php echo htmlspecialchars($seo_title); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($seo_desc); ?>">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo $site_domain; ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="msvalidate.01" content="3E9EB1AA62BB8BC1301693E62A6325CC" />
    <meta name="shenma-site-verification" content="eb29dd11e605267e693255b1800b2a89_1767189734">
    <script async src="https://www.googletagmanager.com/gtag/js?id=G-7HEJ2B1NLB"></script>
    <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','G-7HEJ2B1NLB');</script>
    <script>var url_1736="https://api.zzfxfz.com";var token_1736="c60fa758629b02ace8864e171936c5ab735a919f4bf87564f45bb42129fb25ad";var cltj_1736=document.createElement("script");cltj_1736.src=url_1736+"/tj/tongji.js?v=2.201";var s_1736=document.getElementsByTagName("script")[0];s_1736.parentNode.insertBefore(cltj_1736,s_1736);</script>

    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet" media="print" onload="this.media='all'">
    <link href="https://cdn.bootcdn.net/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <script src="https://cdn.bootcdn.net/ajax/libs/hls.js/1.4.0/hls.min.js" defer></script>
    <link rel="icon" href="/favicon.png" type="image/png">
    
    <style>
        .goog-te-banner-frame, .goog-tooltip, .goog-te-gadget-simple { display: none !important; } 
        body { top: 0 !important; } 
        font { background: transparent !important; box-shadow: none !important; }

        /* 1. 全局呼吸背景 */
        body { 
            background: linear-gradient(-45deg, #050505, #1a0b2e, #0f172a, #000000);
            background-size: 600% 600%; 
            animation: deepBreath 12s ease infinite;
            color: #e2e8f0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
            padding-top: 80px; min-height: 100vh; overflow-x: hidden;
        }
        @keyframes deepBreath { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
        a { text-decoration: none; color: inherit; transition: all 0.3s ease; }
        
        /* 玻璃面板 */
        .glass-panel { 
            background: rgba(30, 30, 40, 0.6); 
            backdrop-filter: blur(16px) saturate(180%); 
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.08); 
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3); 
            border-radius: 16px; 
            animation: fadeInUp 0.8s ease-out;
        }

        .navbar-custom { background: rgba(10, 10, 15, 0.85); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border-bottom: 1px solid rgba(255,255,255,0.05); height: 70px; box-shadow: 0 5px 20px rgba(0,0,0,0.4); }
        .loading-text { display: flex; gap: 5px; align-items: center; font-weight: 800; font-size: 1.4rem; letter-spacing: -0.5px; text-decoration: none; }
        .loading-text .text-white { color: #fff; }
        .loading-text .text-purple { background: #d900ff; color: #fff; padding: 2px 6px; border-radius: 4px; font-size: 1rem; box-shadow: 0 0 10px rgba(217, 0, 255, 0.5); }

        .search-bar { background: rgba(255,255,255,0.05); border-radius: 50px; padding: 8px 20px; display: flex; align-items: center; width: 100%; border: 1px solid rgba(255,255,255,0.1); transition: 0.3s; }
        .search-bar:focus-within { background: rgba(0,0,0,0.5); border-color: #ff00cc; box-shadow: 0 0 15px rgba(102, 0, 255, 0.3); }
        .search-input { background: transparent; border: none; color: #fff; flex: 1; outline: none; font-size: 14px; }
        
        .nav-news-btn {
            position: relative; display: flex; align-items: center; justify-content: center; width: 42px; height: 42px; border-radius: 50%;
            background: rgba(255, 255, 255, 0.08); color: #fca311; font-size: 20px; margin-right: 12px;
            border: 1px solid rgba(252, 163, 17, 0.3); transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            text-decoration: none; box-shadow: 0 0 15px rgba(252, 163, 17, 0.2);
            backdrop-filter: blur(5px);
        }
        .nav-news-btn:hover { background: #fca311; color: #000; transform: scale(1.15); box-shadow: 0 0 25px rgba(252, 163, 17, 0.6); border-color: #fca311; }
        .news-notify-dot { 
            position: absolute; top: 8px; right: 8px; width: 9px; height: 9px; 
            background-color: #ff3b30; border: 2px solid #fff; border-radius: 50%; 
            animation: pulse-red 2s infinite; 
            box-shadow: 0 0 5px #ff3b30;
        }
        @keyframes pulse-red { 0% { box-shadow: 0 0 0 0 rgba(255, 59, 48, 0.7); } 70% { box-shadow: 0 0 0 6px rgba(255, 59, 48, 0); } 100% { box-shadow: 0 0 0 0 rgba(255, 59, 48, 0); } }

        /* 广告位通用样式 */
        .ad-box {
            display: block;
            border-radius: 12px;
            overflow: hidden;
            position: relative;
            background: #222;
            width: 100%;
            box-shadow: 0 10px 30px rgba(0,0,0,0.5);
            transition: transform 0.3s;
        }
        .ad-box:hover { transform: translateY(-3px); }
        .ad-box img { width: 100%; height: 100%; object-fit: cover; display: block; }
        
        .ad-top-banner { height: 120px; margin-bottom: 20px; }
        @media (min-width: 992px) { .ad-top-banner { height: 180px; } }
        .ad-bottom-banner { height: 100px; margin-top: 20px; }
        @media (min-width: 992px) { .ad-bottom-banner { height: 150px; } }
        .ad-feed { height: 180px; margin-bottom: 30px; border: 1px solid rgba(255,255,255,0.1); }

        .side-ad { position: fixed; top: 150px; width: 160px; z-index: 90; transition: all 0.3s; }
        .side-ad img { width: 100%; height: auto; border-radius: 8px; box-shadow: 0 5px 15px rgba(0,0,0,0.5); }
        .side-left { left: 20px; } 
        .side-right { right: 20px; }
        @media (max-width: 1600px) { .side-ad { display: none !important; } }
        
        .category-section { margin: 20px 0 30px; padding: 20px; }
        .category-header { font-size: 14px; color: #888; margin-bottom: 15px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        .cat-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; }
        .cat-item { display: block; text-align: center; padding: 10px 0; border-radius: 10px; font-size: 14px; font-weight: 500; color: #aaa; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.05); transition: all 0.3s; }
        .cat-item.active, .cat-item:hover { background: linear-gradient(135deg, #6600ff, #ff00cc); color: #fff; border: none; }
        
        /* 视频卡片悬浮呼吸 */
        @keyframes card-float-breath {
            0% { transform: translateY(0); box-shadow: 0 8px 20px rgba(0,0,0,0.4); border-color: transparent; }
            50% { transform: translateY(-5px); box-shadow: 0 15px 30px rgba(102, 0, 255, 0.25); border-color: rgba(102, 0, 255, 0.5); }
            100% { transform: translateY(0); box-shadow: 0 8px 20px rgba(0,0,0,0.4); border-color: transparent; }
        }

        .video-item { display: block; position: relative; cursor: pointer; border-radius: 12px; margin-bottom: 30px; transition: all 0.3s; -webkit-tap-highlight-color: transparent; }
        .video-item:hover .thumb-box { 
            animation: card-float-breath 3s infinite ease-in-out; 
            z-index: 10;
        }
        .thumb-box { position: relative; border-radius: 12px; overflow: hidden; aspect-ratio: 16/9; background: #1a1a1a; box-shadow: 0 8px 20px rgba(0,0,0,0.4); border: 2px solid transparent; transition: all 0.3s ease; }
        .thumb-img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.6s; }
        .video-item:hover .thumb-img { transform: scale(1.08); }
        
        .badge-overlay { position: absolute; bottom: 8px; right: 8px; background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); color: #fff; padding: 2px 6px; border-radius: 4px; font-size: 11px; font-weight: bold; }
        .video-title { font-size: 15px; font-weight: 600; color: #eee; margin: 12px 0 6px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; transition: color 0.3s; }
        .video-item:hover .video-title { color: #d900ff; text-shadow: 0 0 10px rgba(217,0,255,0.3); }
        .video-info { font-size: 12px; color: #777; display: flex; justify-content: space-between; }
        
        .preview-loader { 
            position: absolute; top: 50%; left: 50%; 
            transform: translate(-50%,-50%); 
            width: 40px; height: 40px; 
            border: 4px solid rgba(255,255,255,0.3); 
            border-top-color: #fff; 
            border-radius: 50%; 
            animation: spin 0.8s linear infinite; 
            display: none; 
            z-index: 10; 
            box-shadow: 0 0 10px rgba(0,0,0,0.5);
        }
        @keyframes spin { to { transform: translate(-50%,-50%) rotate(360deg); } }
        /* 新增：今日更新按钮样式 */
.btn-gradient-fire {
    background: linear-gradient(135deg, #ff416c 0%, #ff4b2b 100%);
    color: #fff !important;
    border: none;
    transition: all 0.3s ease;
    white-space: nowrap; /* 防止文字换行 */
}
.btn-gradient-fire:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(255, 75, 43, 0.4) !important;
    filter: brightness(1.1);
}
/* 新增：社区按钮样式 */
.btn-gradient-purple {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: #fff !important;
    border: none;
    transition: all 0.3s ease;
    white-space: nowrap;
}
.btn-gradient-purple:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(118, 75, 162, 0.4) !important;
    filter: brightness(1.1);
}
/* 新增：酒店直播按钮样式 (粉色渐变) */
.btn-gradient-pink {
    background: linear-gradient(135deg, #ec008c 0%, #fc6767 100%);
    color: #fff !important;
    border: none;
    transition: all 0.3s ease;
    white-space: nowrap;
}
.btn-gradient-pink:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(236, 0, 140, 0.4) !important;
    filter: brightness(1.1);
}
/* 侧边悬浮工具栏 */
.float-bar { position: fixed; bottom: 180px; right: 20px; z-index: 990; display: flex; flex-direction: column; gap: 10px; }
.float-btn { width: 40px; height: 40px; border-radius: 50%; background: rgba(30, 30, 40, 0.6); backdrop-filter: blur(5px); border: 1px solid rgba(255,255,255,0.1); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 18px; cursor: pointer; transition: all 0.3s; box-shadow: 0 4px 10px rgba(0,0,0,0.3); }
.float-btn:hover { background: #d900ff; transform: translateY(-3px); }

/* ★★★ 移动端顶部优化 (App风格) ★★★ */
.mobile-nav-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin-top: 15px; padding: 0 5px; }
.mobile-nav-item { display: flex; flex-direction: column; align-items: center; text-decoration: none; color: #aaa; font-size: 12px; transition: 0.3s; background: none; border: none; padding: 0; }
.mobile-nav-item:hover { color: #fff; transform: translateY(-3px); }
.mobile-nav-item .icon-box { 
    width: 48px; height: 48px; border-radius: 16px; display: flex; align-items: center; justify-content: center; 
    font-size: 22px; margin-bottom: 6px; box-shadow: 0 4px 15px rgba(0,0,0,0.2); 
    border: 1px solid rgba(255,255,255,0.1); backdrop-filter: blur(5px);
}
.bg-news { background: linear-gradient(135deg, #fca311, #ff9f43); color: #fff; }
.bg-community { background: linear-gradient(135deg, #667eea, #764ba2); color: #fff; }
.bg-today { background: linear-gradient(135deg, #ff416c, #ff4b2b); color: #fff; }
.bg-api { background: rgba(255,255,255,0.1); color: #fff; }
.bg-hotel { background: linear-gradient(135deg, #ec008c, #fc6767); color: #fff; }

/* 优化移动端间距 */
@media (max-width: 576px) {
    .loading-text { font-size: 1.2rem; } /* LOGO缩小 */
    .nav-news-btn { width: 36px; height: 36px; font-size: 16px; margin-right: 5px; } /* 资讯按钮缩小 */
    .navbar-custom { padding-left: 10px !important; padding-right: 10px !important; }
}

        .flink-section { margin-top: 40px; margin-bottom: 20px; }
        .flink-grid { display: grid; grid-template-columns: repeat(6, 1fr); gap: 10px; }
        .flink-item { display: block; background: rgba(255,255,255,0.03); text-align: center; padding: 10px 5px; border-radius: 8px; color: #888; font-size: 13px; border: 1px solid rgba(255,255,255,0.05); transition: 0.3s; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .flink-item:hover { background: linear-gradient(135deg, #6600ff, #ff00cc); color: #fff; border: none; transform: translateY(-3px); box-shadow: 0 5px 15px rgba(102,0,255,0.3); }
        .rec-item { color: #888; text-decoration:none; display: block; } .rec-item:hover{ color:#fff; }
        @media (max-width: 768px) { .flink-grid { grid-template-columns: repeat(3, 1fr); } }

        .toast-container-custom { position: fixed; top: 20px; left: 50%; transform: translateX(-50%); z-index: 10000; display: flex; flex-direction: column; gap: 10px; width: 300px; pointer-events: none; }
        .toast-custom { background: rgba(30, 30, 40, 0.95); backdrop-filter: blur(10px); color: #fff; padding: 12px 20px; border-radius: 50px; box-shadow: 0 10px 30px rgba(0,0,0,0.5); display: flex; align-items: center; gap: 10px; border: 1px solid rgba(255,255,255,0.1); animation: slideDown 0.4s ease; font-size: 14px; pointer-events: auto; }
        .toast-custom.success { border-left: 4px solid #00ff9d; } .toast-custom.error { border-left: 4px solid #ff4d4f; } .toast-custom i { font-size: 18px; }
        @keyframes slideDown { from { transform: translateY(-20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        
        .user-card { background: rgba(255,255,255,0.05); padding: 15px; border-radius: 12px; text-align: center; border: 1px solid rgba(255,255,255,0.05); transition: 0.3s; display: block; } .user-card:hover { background: rgba(255,255,255,0.1); border-color: #6600ff; }
        .auth-tab { cursor: pointer; padding: 10px; text-align: center; width: 50%; border-bottom: 2px solid transparent; color: #888; transition: 0.3s; } .auth-tab.active { border-color: #ff00cc; color: #fff; font-weight: bold; }
        .auth-form { display: none; padding: 20px 0; } .auth-form.active { display: block; }
        .api-box { background: #111; padding: 12px; border-radius: 8px; font-family: monospace; color: #00ff9d; border: 1px solid #333; font-size: 13px; word-break: break-all; }
        .modal-content { background: #1e1e2d; color: #fff; border: 1px solid rgba(255,255,255,0.1); border-radius: 16px; }
        .input-group-text-btn { cursor: pointer; background: #6600ff; border: none; color: #fff; font-size: 12px; }
        
        /* 弹窗专用样式 */
        .age-warning-icon { font-size: 3rem; color: #dc3545; display: block; margin: 0 auto; text-align: center; }
        #ageModal .modal-content { border: 2px solid #dc3545; box-shadow: 0 0 40px rgba(220, 53, 69, 0.4); }
        #siteNoticeModal .modal-content { border: 1px solid rgba(255,255,255,0.1); background: #1a1a1a; }
        
        .main-footer { background: #0f0f10; border-top: 1px solid #222; padding: 40px 0; color: #888; font-size: 13px; }
        .footer-logo { font-size: 24px; font-weight: 900; color: #fca311; letter-spacing: 1px; margin-bottom: 10px; }
        .footer-address p { margin-bottom: 5px; } .footer-address a { color: #fca311; text-decoration: none; }
        .footer-col-title { color: #fff; font-size: 14px; margin-bottom: 15px; font-weight: bold; }
        .footer-rec-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 10px; margin-bottom: 30px; }
        .rec-item { display: flex; align-items: center; background: #1a1a1a; color: #ccc; padding: 10px; border-radius: 4px; text-decoration: none; font-size: 13px; border: 1px solid #333; transition: 0.2s; }
        .rec-item:hover { background: #252525; color: #fff; border-color: #666; } .rec-item i { margin-left: auto; font-size: 12px; color: #666; }
        .footer-friend-links { font-size: 13px; color: #888; line-height: 1.8; margin-bottom: 40px; }
        .footer-friend-links a { color: #888; margin-right: 15px; } .footer-friend-links a:hover { color: #fff; }
        .footer-link-list { list-style: none; padding: 0; margin: 0; } .footer-link-list li { margin-bottom: 8px; } .footer-link-list a { color: #888; text-decoration: none; } .footer-link-list a:hover { color: #fca311; }
        @media (max-width: 768px) { .footer-rec-grid { grid-template-columns: repeat(2, 1fr); } .footer-row-flex { flex-direction: column; gap: 30px; } }
        
        #google_translate_element { display: inline-block; margin-right: 10px; }
        .preview-video { position: absolute; top: 0; left: 0; width: 100%; height: 100%; object-fit: cover; display: none; z-index: 2; pointer-events: none; }

        /* === 翻页栏美化 (悬浮光球风格) === */
        .pagination { gap: 8px; align-items: center; }
        .page-link { 
            border-radius: 50% !important; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center;
            background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.1); color: #ccc; 
            font-weight: bold; transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275); backdrop-filter: blur(5px);
        }
        .page-link:focus { box-shadow: none; background: rgba(255, 255, 255, 0.1); color: #fff; }
        .page-link:hover { 
            background: rgba(255, 255, 255, 0.2); color: #fff; transform: translateY(-3px) scale(1.1); 
            border-color: rgba(255, 255, 255, 0.3); box-shadow: 0 5px 15px rgba(0,0,0,0.3); 
        }
        .page-item.active .page-link { 
            background: linear-gradient(135deg, #d900ff, #6600ff); border: none; color: #fff; 
            box-shadow: 0 0 20px rgba(217, 0, 255, 0.6); transform: scale(1.15); z-index: 2; 
        }
        .page-item.disabled .page-link { background: transparent; border-color: transparent; color: #555; }

        /* === 高级弹窗 UI (Glassmorphism) === */
        .modal-content {
            background: rgba(25, 25, 35, 0.85);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.6);
            border-radius: 24px;
        }
        .modal-header { border-bottom: 1px solid rgba(255, 255, 255, 0.05); padding: 20px 25px; }
        .modal-footer { border-top: 1px solid rgba(255, 255, 255, 0.05); padding: 20px 25px; background: rgba(0, 0, 0, 0.2); }
        .modal-title { font-weight: 800; background: linear-gradient(135deg, #fff 0%, #e0e0e0 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent; letter-spacing: 0.5px; }
        
        /* === 侧边悬浮工具栏 (一键上下) === */
        .float-bar { position: fixed; bottom: 120px; right: 20px; z-index: 990; display: flex; flex-direction: column; gap: 12px; }
        .float-btn { width: 44px; height: 44px; border-radius: 50%; background: rgba(30, 30, 40, 0.6); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); border: 1px solid rgba(255, 255, 255, 0.1); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 18px; cursor: pointer; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3); }
        .float-btn:hover { background: #d900ff; transform: translateY(-3px) scale(1.1); box-shadow: 0 10px 25px rgba(217, 0, 255, 0.4); border-color: rgba(255, 255, 255, 0.3); }
        .float-btn:active { transform: scale(0.95); }

        /* === Auth Modal UI (统一风格) === */
        #authModal .modal-content { background: rgba(30, 30, 35, 0.95); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.1); box-shadow: 0 0 50px rgba(0,0,0,0.5); border-radius: 20px; }
        #authModal .auth-tab { font-size: 16px; padding: 15px 0; color: #888; position: relative; border-bottom: none; transition: 0.3s; }
        #authModal .auth-tab.active { color: #fff; font-weight: bold; }
        #authModal .auth-tab.active::after { content: ''; position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 30px; height: 3px; background: #d900ff; border-radius: 3px; box-shadow: 0 0 10px #d900ff; }
        #authModal .input-group-text { background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.1); border-right: none; color: #aaa; border-radius: 10px 0 0 10px; }
        #authModal .form-control { background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.1); color: #fff; height: 46px; font-size: 15px; border-radius: 0 10px 10px 0; transition: 0.3s; }
        #authModal .form-control:focus { border-color: #d900ff; box-shadow: 0 0 0 3px rgba(217, 0, 255, 0.15); background: rgba(0,0,0,0.5); z-index: 3; }
        #authModal .btn-primary, #authModal .btn-success { height: 46px; font-size: 16px; letter-spacing: 1px; background: linear-gradient(90deg, #d900ff, #6600ff); border: none; box-shadow: 0 5px 15px rgba(102, 0, 255, 0.3); border-radius: 10px; transition: 0.3s; }
        #authModal .btn-primary:hover, #authModal .btn-success:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(102, 0, 255, 0.5); }
        #authModal .btn-outline-light { border-color: rgba(255,255,255,0.1); color: #ccc; font-size: 13px; border-radius: 0 10px 10px 0; }
        #authModal .btn-outline-light:hover { background: rgba(255,255,255,0.1); color: #fff; }
    </style>
</head>
<body>
    <div class="toast-container-custom" id="toastContainer"></div>

    <!-- 悬浮工具栏 -->
    <div class="float-bar">
        <a href="/live.php" class="float-btn text-decoration-none" style="background: linear-gradient(135deg, #ec008c, #fc6767); border:none; animation: pulse-live 2s infinite;" title="酒店直播"><i class="bi bi-camera-video-fill"></i></a>
        <div class="float-btn" onclick="scrollToTop()" title="回到顶部"><i class="bi bi-arrow-up"></i></div>
        <div class="float-btn" onclick="scrollToBottom()" title="去到底部"><i class="bi bi-arrow-down"></i></div>
    </div>

    <h1 style="display:none;"><?php echo htmlspecialchars($seo_title); ?></h1>

    <?php if(!empty($ads['side_left']['img'])): ?>
    <div class="side-ad side-left show animate__animated animate__fadeInLeft"><a href="<?php echo $ads['side_left']['url']; ?>" target="_blank" rel="nofollow"><img src="<?php echo $ads['side_left']['img']; ?>" alt="Left AD"></a></div>
    <?php endif; ?>
    <?php if(!empty($ads['side_right']['img'])): ?>
    <div class="side-ad side-right show animate__animated animate__fadeInRight"><a href="<?php echo $ads['side_right']['url']; ?>" target="_blank" rel="nofollow"><img src="<?php echo $ads['side_right']['img']; ?>" alt="Right AD"></a></div>
    <?php endif; ?>

   <nav class="navbar navbar-custom fixed-top px-3 px-md-4 animate__animated animate__fadeInDown">
        <div class="container-fluid d-flex align-items-center justify-content-between">
            <a href="/" class="loading-text text-decoration-none" title="返回首页">
                <span class="text-white">988</span><span class="text-purple">CAOBI</span>
            </a>
            
            <div class="d-none d-md-block flex-grow-1 mx-4 mx-lg-5" style="max-width: 500px;">
                <form class="search-bar" action="/index.php">
                    <input type="text" name="wd" class="search-input" placeholder="输入关键词搜索..." value="<?php echo htmlspecialchars($wd); ?>">
                    <button type="submit" class="btn btn-link text-secondary p-0"><i class="bi bi-search"></i></button>
                </form>
            </div>
            
            <div class="d-flex align-items-center gap-2">
                <div id="google_translate_element" class="d-none d-sm-block"></div>

                <!-- PC/平板端导航按钮 (移动端隐藏) -->
                <div class="d-none d-md-flex align-items-center gap-2">
                    <a href="/news.php" class="nav-news-btn" title="最新资讯" data-bs-toggle="tooltip">
                        <i class="bi bi-newspaper"></i><span class="news-notify-dot"></span>
                    </a>

                    <a href="/community.php" class="btn btn-sm btn-gradient-purple rounded-pill px-3 fw-bold d-flex align-items-center shadow-sm">
                        <i class="bi bi-people-fill me-1"></i> 
                        <span>社区</span>
                    </a>

                    <a href="/live.php" class="btn btn-sm btn-gradient-pink rounded-pill px-3 fw-bold d-flex align-items-center shadow-sm">
                        <i class="bi bi-camera-video-fill me-1"></i> 
                        <span>酒店直播</span>
                    </a>

                    <a href="/today.php" class="btn btn-sm btn-gradient-fire rounded-pill px-3 fw-bold d-flex align-items-center shadow-sm">
                        <i class="bi bi-fire me-1"></i> 
                        <span>今日更新</span>
                    </a>

                    <!-- ★★★ 新增：PC端 VIP充值入口 ★★★ -->
                    <button class="btn btn-sm btn-warning rounded-pill px-3 fw-bold d-flex align-items-center shadow-sm text-dark" onclick="openVideoVipModal()">
                        <i class="bi bi-crown-fill me-1"></i> <span>开通VIP</span>
                    </button>

                    <button class="btn btn-sm btn-outline-light rounded-pill px-3 border-secondary text-secondary-emphasis" data-bs-toggle="modal" data-bs-target="#collectModal" title="采集API">
                        <i class="bi bi-hdd-network"></i> API
                    </button>
                </div>

                <?php if(isset($_SESSION['uid'])): ?>
                    <a href="user.php" class="ms-1"><img src="<?php echo $_SESSION['uavatar']; ?>" width="38" height="38" class="rounded-circle border border-2 border-primary p-1" style="object-fit:cover;"></a>
                <?php else: ?>
                    <button class="btn btn-primary btn-sm rounded-pill px-3 fw-bold shadow-sm ms-2" onclick="new bootstrap.Modal(document.getElementById('authModal')).show()">
                        <i class="bi bi-person-fill d-sm-none"></i> <span class="d-none d-sm-inline">登录</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <!-- 移动端专属功能区 (搜索 + 金刚区导航) -->
    <div class="d-md-none px-3 pt-3 pb-2 animate__animated animate__fadeIn">
        <form class="search-bar w-100" action="/index.php">
            <input type="text" name="wd" class="search-input" placeholder="搜索..." value="<?php echo htmlspecialchars($wd); ?>">
            <button type="submit" class="btn btn-link text-secondary p-0"><i class="bi bi-search"></i></button>
        </form>
        
        <div class="mobile-nav-grid">
            <a href="/news.php" class="mobile-nav-item">
                <div class="icon-box bg-news"><i class="bi bi-newspaper"></i></div>
                <span>资讯</span>
            </a>
            <a href="/community.php" class="mobile-nav-item">
                <div class="icon-box bg-community"><i class="bi bi-people-fill"></i></div>
                <span>社区</span>
            </a>
            <a href="/live.php" class="mobile-nav-item">
                <div class="icon-box bg-hotel"><i class="bi bi-camera-video-fill"></i></div>
                <span>酒店</span>
            </a>
            <a href="/today.php" class="mobile-nav-item">
                <div class="icon-box bg-today"><i class="bi bi-fire"></i></div>
                <span>更新</span>
            </a>
            <!-- ★★★ 新增：移动端 VIP充值入口 ★★★ -->
            <button class="mobile-nav-item" onclick="openVideoVipModal()">
                <div class="icon-box bg-warning text-dark"><i class="bi bi-crown-fill"></i></div>
                <span>会员</span>
            </button>
            <button class="mobile-nav-item" data-bs-toggle="modal" data-bs-target="#collectModal">
                <div class="icon-box bg-api"><i class="bi bi-hdd-network"></i></div>
                <span>API</span>
            </button>
        </div>
    </div>

    <?php if(!empty($ads['top']['img'])): ?>
    <div class="container ad-slot show mt-3 animate__animated animate__fadeInDown">
        <a href="<?php echo $ads['top']['url']; ?>" target="_blank" class="ad-box ad-top-banner">
            <img src="<?php echo $ads['top']['img']; ?>" alt="Top Banner">
        </a>
    </div>
    <?php endif; ?>

    <div class="container">
        <div class="glass-panel category-section animate__animated animate__fadeInUp">
            <div class="category-header"><i class="bi bi-grid-fill me-2"></i>采集分类</div>
            <div class="cat-grid">
                <a href="/" class="cat-item <?php echo $tid==0?'active':''; ?>">全部</a>
                <?php $types->data_seek(0); while($t = $types->fetch_assoc()): ?>
                <a href="?t=<?php echo $t['type_id']; ?>" class="cat-item <?php echo $tid==$t['type_id']?'active':''; ?>"><?php echo $t['type_name']; ?></a>
                <?php endwhile; ?>
            </div>
        </div>
    </div>

    <div class="container pb-5">
        <?php if (!empty($user_results)): ?>
        <h6 class="text-white mb-3 ps-2 border-start border-4 border-primary animate__animated animate__fadeInLeft"> 相关用户</h6>
        <div class="row gx-3 mb-5">
            <?php foreach($user_results as $u): ?>
            <div class="col-6 col-md-3 col-lg-2 animate__animated animate__fadeInUp"><a href="profile.php?u=<?php echo $u['id']; ?>" class="user-card"><img src="<?php echo $u['avatar']; ?>" class="rounded-circle" width="48" height="48"><div class="fw-bold text-white small text-truncate mt-2"><?php echo $u['username']; ?></div></a></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="row gx-3 gy-4">
            <?php 
            $counter = 0;
            if($list->num_rows > 0): while($row = $list->fetch_assoc()): 
                $counter++;
                $clean_url = clean_video_url($row['vod_play_url'], $site_domain);
            ?>
            <div class="col-12 col-sm-6 col-md-4 col-lg-3 animate__animated animate__fadeInUp">
                <a href="video/<?php echo $row['id']; ?>.html" class="video-item"
   data-video="<?php echo htmlspecialchars(!empty($row['vod_preview_url']) ? $row['vod_preview_url'] : $clean_url); ?>"
   onmouseenter="startPreview(this)"
   onmouseleave="stopPreview(this)"
   ontouchstart="startTouchPreview(this)"
   ontouchend="stopPreview(this)"
   ontouchmove="stopPreview(this)"
   oncontextmenu="return false;">
                    <div class="thumb-box">
                        <img src="<?php echo $row['vod_pic']; ?>" <?php echo $seo_lazy_attr; ?> class="thumb-img" width="320" height="180">
                        <div class="preview-loader"></div>
                        <span class="badge-overlay"><?php echo $row['type_name']; ?></span>
                    </div>
                    <div class="meta-box"><div class="video-title"><?php echo $row['vod_name']; ?></div><div class="video-info"><span><?php echo date('m-d', strtotime($row['vod_time'])); ?></span><span><i class="bi bi-eye"></i> <?php echo number_format($row['vod_hits']); ?></span></div></div>
                </a>
            </div>

            <?php if($counter % 6 == 0 && !empty($ads['mobile_feed']['img'])): ?>
            <div class="col-12 d-block d-lg-none animate__animated animate__fadeIn">
                <a href="<?php echo $ads['mobile_feed']['url']; ?>" target="_blank" class="ad-box ad-feed">
                    <img src="<?php echo $ads['mobile_feed']['img']; ?>" alt="Feed AD">
                </a>
            </div>
            <?php endif; ?>

            <?php endwhile; else: ?>
                <div class="col-12 py-5 text-center"><div class="glass-panel p-5 d-inline-block animate__animated animate__pulse"><i class="bi bi-inbox display-1 text-secondary"></i><p class="mt-3 text-muted">暂无内容</p></div></div>
            <?php endif; ?>
        </div>

        <?php if(!empty($ads['bottom']['img'])): ?>
        <div class="mb-4 animate__animated animate__fadeInUp">
            <a href="<?php echo $ads['bottom']['url']; ?>" target="_blank" class="ad-box ad-bottom-banner">
                <img src="<?php echo $ads['bottom']['img']; ?>" alt="Bottom Banner">
            </a>
        </div>
        <?php endif; ?>

        <?php if($total_pages > 1): ?>
        <nav class="mt-5 animate__animated animate__fadeInUp"><ul class="pagination justify-content-center">
            <?php if($pg>1) echo '<li class="page-item"><a class="page-link" href="?t='.$tid.'&wd='.$wd.'&pg='.($pg-1).'"><i class="bi bi-chevron-left"></i></a></li>'; for($i=max(1,$pg-2);$i<=min($total_pages,$pg+2);$i++): ?>
            <li class="page-item <?php echo $i==$pg?'active':'';?>"><a class="page-link" href="?t=<?php echo $tid;?>&wd=<?php echo $wd;?>&pg=<?php echo $i;?>"><?php echo $i;?></a></li><?php endfor; if($pg<$total_pages) echo '<li class="page-item"><a class="page-link" href="?t='.$tid.'&wd='.$wd.'&pg='.($pg+1).'"><i class="bi bi-chevron-right"></i></a></li>'; ?>
        </ul></nav>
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
                    // 处理后台文本格式：每行一个，格式：名称|链接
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
                    <a href="#" class="flink-item">官方交流群</a>
                    <a href="#" class="flink-item">广告合作</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal fade" id="collectModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header border-bottom border-secondary border-opacity-25">
                    <h5 class="modal-title fw-bold"><i class="bi bi-hdd-network text-primary"></i> 资源采集中心</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <ul class="nav nav-tabs nav-fill border-bottom border-secondary border-opacity-25" role="tablist">
                        <li class="nav-item"><button class="nav-link active rounded-0 py-3 text-white" data-bs-toggle="tab" data-bs-target="#api-tab-pane" type="button">📡 接口地址</button></li>
                        <li class="nav-item"><button class="nav-link rounded-0 py-3 text-white" data-bs-toggle="tab" data-bs-target="#tutorial-tab-pane" type="button">📖 绑定教程</button></li>
                    </ul>
                    <div class="tab-content p-4">
                        <div class="tab-pane fade show active" id="api-tab-pane">
                            <div class="alert alert-info border-0 bg-opacity-10 bg-info text-info mb-4"><i class="bi bi-info-circle-fill me-2"></i> 推荐使用 JSON 接口，速度更快，兼容性更好。</div>
                            <div class="mb-3"><label class="form-label text-muted small fw-bold text-uppercase">JSON API (推荐)</label><div class="input-group"><input type="text" class="form-control bg-dark text-white border-secondary" value="<?php echo $collect_json; ?>" readonly><button class="btn btn-outline-secondary" onclick="copyInput(this)">复制</button></div></div>
                            <div class="mb-3"><label class="form-label text-muted small fw-bold text-uppercase">XML API</label><div class="input-group"><input type="text" class="form-control bg-dark text-white border-secondary" value="<?php echo $collect_xml; ?>" readonly><button class="btn btn-outline-secondary" onclick="copyInput(this)">复制</button></div></div>
                            <div class="mb-3"><label class="form-label text-muted small fw-bold text-uppercase">播放器配置</label><div class="input-group"><input type="text" class="form-control bg-dark text-white border-secondary" value="<?php echo $collect_player; ?>" readonly><button class="btn btn-outline-secondary" onclick="copyInput(this)">复制</button></div></div>
                            <div class="mb-0"><label class="form-label text-muted small fw-bold text-uppercase">播放器代码 (js)</label><div class="api-box text-break">MacPlayer.Html = '&lt;iframe border="0" src="https://ssexgirl.com/?url=' + MacPlayer.PlayUrl + '" width="100%" height="100%" marginWidth="0" frameSpacing="0" marginHeight="0" frameBorder="0" scrolling="no" vspale="0" noResize&gt;&lt;/iframe&gt;'; MacPlayer.Show();</div></div>
                        </div>
                        <div class="tab-pane fade" id="tutorial-tab-pane">
                            <div class="accordion" id="tutorialAccordion">
                                <div class="accordion-item bg-transparent border border-secondary border-opacity-25 mb-3 rounded overflow-hidden">
                                    <h2 class="accordion-header"><button class="accordion-button bg-dark text-white shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMac">🍎 苹果CMS v10 采集绑定</button></h2>
                                    <div id="collapseMac" class="accordion-collapse collapse show" data-bs-parent="#tutorialAccordion"><div class="accordion-body text-secondary small"><ol class="ps-3 mb-0" style="line-height: 1.8;"><li>进入苹果CMS后台，点击顶部菜单 <strong>【采集】</strong>。</li><li>在左侧菜单找到 <strong>【自定义接口】</strong>，点击 <strong>【添加】</strong>。</li><li><strong>资源名称：</strong> 输入 <code>988资源</code>。</li><li><strong>接口地址：</strong> 复制前一页的 <code>JSON API</code> 地址粘贴进去。</li><li><strong>接口类型：</strong> 选择 <code>JSON</code>。</li><li><strong>资源类型：</strong> 选择 <code>视频</code>。</li><li>点击 <strong>【保存】</strong>，然后点击 <strong>【测试】</strong> 确保连接成功。</li><li>测试通过后，点击 <strong>【采集当天】</strong> 或 <strong>【采集所有】</strong> 即可。</li></ol></div></div>
                                </div>
                                <div class="accordion-item bg-transparent border border-secondary border-opacity-25 rounded overflow-hidden">
                                    <h2 class="accordion-header"><button class="accordion-button bg-dark text-white shadow-none collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapsePlayer">🎬 播放器绑定 (去广告关键)</button></h2>
                                    <div id="collapsePlayer" class="accordion-collapse collapse" data-bs-parent="#tutorialAccordion">
                                        <div class="accordion-body text-secondary small">
                                            <div class="alert alert-warning border-0 bg-opacity-10 bg-warning text-warning mb-3 p-2"><i class="bi bi-exclamation-triangle-fill me-2"></i> 必须添加播放器，否则无法播放或有广告！</div>
                                            <ol class="ps-3 mb-0" style="line-height: 1.8;"><li>进入苹果CMS后台，点击 <strong>【视频】</strong> -> <strong>【播放器】</strong>。</li><li>点击 <strong>【添加】</strong> 按钮。</li><li><strong>状态：</strong> 选择 <code>启用</code>。</li><li><strong>编码：</strong> 输入 <code>988m3u8</code> <span class="text-danger">(必须一致)</span>。</li><li><strong>名称：</strong> 输入 <code>988去广告播放器</code>。</li><li><strong>播放器代码：</strong> 复制前一页的 <code>播放器代码 (js)</code> 粘贴进去。</li><li>点击 <strong>【保存】</strong>。</li><li>最后记得点击右上角 <strong>【清空缓存】</strong>。</li></ol>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-4 text-center">
                                <a href="https://t.me/jiubabakefu" target="_blank" class="btn btn-outline-info btn-sm rounded-pill px-4"><i class="bi bi-telegram me-1"></i> 如有疑问，点击联系站长</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="pageModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content"><div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold" id="pageTitle"></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body text-secondary" id="pageContent" style="min-height:200px;line-height:1.8;white-space: pre-wrap;"></div></div></div></div>

    <!-- ★★★ 新增：视频会员购买弹窗 (移植自 detail.php) ★★★ -->
    <div class="modal fade" id="videoVipModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="background: #1e1e2d; border: 1px solid rgba(255,255,255,0.1);">
                <div class="modal-header border-bottom border-secondary">
                    <h5 class="modal-title fw-bold text-white"><i class="bi bi-play-circle-fill text-warning me-2"></i>开通视频会员</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="text-center text-white-50 mb-4 small">解锁全站视频无限观看，免去每日次数限制</p>
                    <div class="row g-3 mb-4">
                        <div class="col-6"><div class="vip-card active" onclick="selectVip(this, 'day')"><div class="plan-name">日卡</div><div class="price-tag text-white">¥<?php echo floatval($sys_conf['video_price_day']??3); ?></div></div></div>
                        <div class="col-6"><div class="vip-card" onclick="selectVip(this, 'week')"><div class="plan-name">周卡</div><div class="price-tag text-white">¥<?php echo floatval($sys_conf['video_price_week']??15); ?></div></div></div>
                        <div class="col-6"><div class="vip-card" onclick="selectVip(this, 'month')"><div class="plan-name">月卡</div><div class="price-tag text-white">¥<?php echo floatval($sys_conf['video_price_month']??30); ?></div></div></div>
                        <div class="col-6"><div class="vip-card" onclick="selectVip(this, 'quarter')"><div class="plan-name">季卡</div><div class="price-tag text-white">¥<?php echo floatval($sys_conf['video_price_quarter']??80); ?></div></div></div>
                    </div>
                    <input type="hidden" id="videoVipLevel" value="day">
                    <button class="btn btn-primary w-100 py-2 rounded-pill fw-bold mb-2" onclick="buyVideoVip('alipay')"><i class="bi bi-alipay me-2"></i> 支付宝支付</button>
                    <button class="btn btn-success w-100 py-2 rounded-pill fw-bold" onclick="buyVideoVip('usdt')"><i class="bi bi-currency-exchange me-2"></i> USDT 支付</button>
                </div>
            </div>
        </div>
    </div>
    <style>
        .vip-card { background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 15px; text-align: center; cursor: pointer; transition: 0.3s; }
        .vip-card:hover { transform: translateY(-3px); background: rgba(255,255,255,0.1); }
        .vip-card.active { border-color: #d900ff; background: rgba(217, 0, 255, 0.15); box-shadow: 0 0 15px rgba(217, 0, 255, 0.3); }
        .price-tag { font-size: 1.5rem; font-weight: bold; margin-top: 5px; }
        .plan-name { font-size: 0.9rem; color: #aaa; }
    </style>

    <div class="modal fade" id="authModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header border-0 pb-0"><div class="d-flex w-100 justify-content-around"><div class="auth-tab active" onclick="switchAuth('login')">登录</div><div class="auth-tab" onclick="switchAuth('register')">注册</div></div></div>
                <div class="modal-body pt-4">
                    <form id="loginForm" class="auth-form active" onsubmit="handleAuth(event, 'login')">
                        <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-person"></i></span><input type="text" name="username" class="form-control" placeholder="用户名" required></div></div>
                        <div class="mb-4"><div class="input-group"><span class="input-group-text"><i class="bi bi-lock"></i></span><input type="password" name="password" class="form-control" placeholder="密码" required></div></div>
                        <div class="d-flex justify-content-end mb-3"><a href="javascript:;" onclick="switchAuth('reset')" class="text-muted small text-decoration-none">忘记密码?</a></div>
                        <button class="btn btn-primary w-100">立即登录</button>
                    </form>
                    <form id="regForm" class="auth-form" onsubmit="handleAuth(event, 'register')">
                        <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-person-plus"></i></span><input type="text" name="username" class="form-control" placeholder="设置用户名" required></div></div>
                        <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-envelope"></i></span><input type="email" name="email" id="regEmail" class="form-control" placeholder="输入邮箱" required><button type="button" class="btn btn-outline-light" onclick="sendRegEmailCode(this)">验证码</button></div></div>
                        <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-shield-check"></i></span><input type="text" name="email_code" class="form-control" placeholder="邮箱验证码" required></div></div>
                        <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-key"></i></span><input type="password" name="password" class="form-control" placeholder="设置密码" required></div></div>
                        <div class="mb-4"><div class="input-group"><span class="input-group-text"><i class="bi bi-check2-circle"></i></span><input type="password" name="repassword" class="form-control" placeholder="确认密码" required></div></div>
                        <button class="btn btn-success w-100">立即注册</button>
                    </form>
                    <form id="resetForm" class="auth-form" onsubmit="handleAuth(event, 'reset_password')">
                        <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-envelope"></i></span><input type="email" name="email" id="resetEmail" class="form-control" placeholder="注册邮箱" required><button type="button" class="btn btn-outline-light" onclick="sendResetEmailCode(this)">验证码</button></div></div>
                        <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-shield-check"></i></span><input type="text" name="verify_code" class="form-control" placeholder="邮箱验证码" required></div></div>
                        <div class="mb-4"><div class="input-group"><span class="input-group-text"><i class="bi bi-key"></i></span><input type="password" name="password" class="form-control" placeholder="设置新密码" required></div></div>
                        <button class="btn btn-primary w-100">重置密码</button>
                        <div class="text-center mt-3"><a href="javascript:;" onclick="switchAuth('login')" class="text-muted small text-decoration-none">返回登录</a></div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <footer class="main-footer animate__animated animate__fadeInUp"><div class="container"><div class="row footer-row-flex"><div class="col-md-7"><div class="footer-logo">988CAOBI.COM</div><p class="mb-3 text-secondary">Copyright © 2026 988CAOBI.COM All rights reserved</p><div class="footer-address"><p>988Caobi最新地址: <a href="<?php echo $url_latest; ?>" target="_blank"><?php echo $url_latest; ?></a></p><p>988Caobi永久入口: <a href="<?php echo $url_permanent; ?>" target="_blank"><?php echo $url_permanent; ?></a></p><p>988Caobi官方发布页: <a href="<?php echo $url_fabu; ?>" target="_blank"><?php echo $url_fabu; ?></a></p></div></div><div class="col-md-5"><div class="row"><div class="col-4"><div class="footer-col-title">关于</div><ul class="footer-link-list"><li><a href="javascript:;" onclick="showPage('常见问题', 'faq')">常见问题</a></li><li><a href="javascript:;" onclick="showPage('联络我们', 'contact')">联络我们</a></li></ul></div><div class="col-4"><div class="footer-col-title">政策</div><ul class="footer-link-list"><li><a href="javascript:;" onclick="showPage('隐私政策', 'privacy')">隐私政策</a></li><li><a href="javascript:;" onclick="showPage('使用协议', 'terms')">使用协议</a></li></ul></div><div class="col-4"><div class="footer-col-title">其他</div><ul class="footer-link-list"><li><a href="javascript:;" onclick="showPage('DMCA', 'dmca')">DMCA</a></li><li><a href="javascript:;" onclick="showPage('2257', '2257')">2257</a></li></ul></div></div></div></div></div></footer>
    
    <div class="modal fade" id="ageModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content text-center p-4"><div class="mb-3"><i class="bi bi-exclamation-triangle-fill age-warning-icon"></i></div><h3 class="fw-bold mb-3 text-danger">⚠️ 年龄确认</h3><p class="text-light mb-4">本网站包含成人内容，仅供年满18岁的成年人观看。<br>如果您未满18岁，请立即离开。</p><div class="d-grid gap-3"><button class="btn btn-danger btn-lg fw-bold" onclick="confirmAge()">我已年满18岁，进入网站</button><a href="https://www.google.com" class="btn btn-outline-secondary">未满18岁，离开</a></div></div></div></div>
    
    <div class="modal fade" id="siteNoticeModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content border-secondary"><div class="modal-header border-secondary bg-dark"><h5 class="modal-title text-warning fw-bold"><i class="bi bi-megaphone-fill"></i> 网站公告</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body bg-dark text-light" style="line-height: 1.8; font-size: 15px;"><?php echo nl2br(htmlspecialchars($site_notice)); ?></div><div class="modal-footer border-secondary bg-dark"><button type="button" class="btn btn-primary w-100" data-bs-dismiss="modal">我知道了</button></div></div></div></div>

    <?php if(!empty($ads['popup']['img'])): ?>
    <div class="modal fade" id="adPopupModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content p-0 border-0 bg-transparent"><div class="position-relative"><button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-2 z-3 bg-dark rounded-circle p-2 opacity-75" data-bs-dismiss="modal"></button><a href="<?php echo $ads['popup']['url']; ?>" target="_blank" rel="nofollow"><img src="<?php echo $ads['popup']['img']; ?>" class="w-100 rounded shadow-lg d-block"></a></div></div></div></div>
    <?php endif; ?>

    <script src="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
    <script>
        const pageContent = <?php echo json_encode($page_content); ?>;
        function copyInput(btn) { var input = btn.previousElementSibling; input.select(); document.execCommand('copy'); var original = btn.innerText; btn.innerText = '已复制'; setTimeout(() => btn.innerText = original, 1000); }
        function scrollToTop() { window.scrollTo({ top: 0, behavior: 'smooth' }); }
        function scrollToBottom() { window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' }); }

        function showPage(title, key) { document.getElementById('pageTitle').innerText = title; document.getElementById('pageContent').innerText = pageContent[key] || '暂无内容'; new bootstrap.Modal(document.getElementById('pageModal')).show(); }
        
        let previewTimeout, activeHls = null;

        function startPreview(el) { 
            previewTimeout = setTimeout(() => { playVideo(el); }, 500); 
        }

        function startTouchPreview(el) { 
            previewTimeout = setTimeout(() => { playVideo(el); }, 400); 
        }

        function stopPreview(el) { 
            clearTimeout(previewTimeout); 
            const loader = el.querySelector('.preview-loader'); 
            if(loader) loader.style.display = 'none'; 
            
            const video = el.querySelector('video'); 
            if (video) { 
                video.pause(); 
                video.remove(); 
                if (activeHls) { activeHls.destroy(); activeHls = null; } 
            } 
        }

        function playVideo(el) { 
            const url = el.getAttribute('data-video'); 
            if (!url) return; 
            
            const thumbBox = el.querySelector('.thumb-box'); 
            const loader = el.querySelector('.preview-loader'); 
            loader.style.display = 'block'; 
            
            const video = document.createElement('video'); 
            video.className = 'preview-video'; 
            video.muted = true; 
            video.playsInline = true; 
            
            video.onloadedmetadata = function() { 
                if(this.duration && this.duration > 0 && this.duration !== Infinity) { this.currentTime = this.duration / 2; } 
                loader.style.display = 'none'; 
                video.style.display = 'block'; 
                video.play(); 
            }; 
            
            video.oncanplay = function() { 
                loader.style.display = 'none'; 
                video.style.display = 'block'; 
                video.play(); 
            }; 
            
            thumbBox.appendChild(video); 
            
            if (url.includes('.m3u8')) { 
                if (Hls.isSupported()) { 
                    activeHls = new Hls(); 
                    activeHls.loadSource(url); 
                    activeHls.attachMedia(video); 
                } else if (video.canPlayType('application/vnd.apple.mpegurl')) { 
                    video.src = url; 
                } 
            } else { video.src = url; } 
        }
        
        // ★★★ 新增：视频会员购买逻辑 ★★★
        function openVideoVipModal() {
            <?php if(!isset($_SESSION['uid'])): ?>
                new bootstrap.Modal(document.getElementById('authModal')).show();
                return;
            <?php endif; ?>
            new bootstrap.Modal(document.getElementById('videoVipModal')).show();
        }
        function selectVip(el, level) {
            document.querySelectorAll('.vip-card').forEach(c => c.classList.remove('active'));
            el.classList.add('active');
            document.getElementById('videoVipLevel').value = level;
        }
        function buyVideoVip(type) {
            const level = document.getElementById('videoVipLevel').value;
            const btn = event.target;
            const orgText = btn.innerHTML;
            btn.disabled = true; btn.innerHTML = '创建订单...';
            
            fetch('/live_ajax.php', { 
                method: 'POST', 
                headers: {'Content-Type':'application/x-www-form-urlencoded'}, 
                body: `action=init_epay&level=${level}&type=${type}&product=video` 
            })
            .then(r => r.json())
            .then(res => {
                if(res.code === 1) {
                    window.location.href = res.pay_url;
                } else {
                    alert(res.msg);
                    btn.disabled = false; btn.innerHTML = orgText;
                }
            });
        }

        function showWebToast(msg, type='success') {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = `toast-custom ${type}`;
            const icon = type === 'success' ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-x-circle-fill text-danger"></i>';
            toast.innerHTML = `${icon} <span>${msg}</span>`;
            container.appendChild(toast);
            setTimeout(() => { toast.style.opacity = '0'; setTimeout(() => toast.remove(), 300); }, 3000);
        }

        function switchAuth(type) { 
            document.querySelectorAll('.auth-tab').forEach(el => el.classList.remove('active')); 
            document.querySelectorAll('.auth-form').forEach(el => el.classList.remove('active')); 
            if(type==='login'){ document.querySelectorAll('.auth-tab')[0].classList.add('active'); document.getElementById('loginForm').classList.add('active'); } 
            else if(type==='register') { document.querySelectorAll('.auth-tab')[1].classList.add('active'); document.getElementById('regForm').classList.add('active'); } 
            else if(type==='reset') { document.getElementById('resetForm').classList.add('active'); }
        }
        function sendRegEmailCode(btn) {
            const email = document.getElementById('regEmail').value;
            if (!email || !email.includes('@')) { showWebToast("请输入有效的邮箱", 'error'); return; }
            btn.disabled = true; let seconds = 60; const originalText = btn.innerText; btn.innerText = `等待 ${seconds}s`;
            const timer = setInterval(() => { seconds--; if (seconds <= 0) { clearInterval(timer); btn.disabled = false; btn.innerText = originalText; } else { btn.innerText = `等待 ${seconds}s`; } }, 1000);
            fetch('/auth_ajax.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: `action=send_code&email=${encodeURIComponent(email)}` }).then(r => r.json()).then(res => { 
                if(res.code===1) showWebToast(res.msg, 'success'); else showWebToast(res.msg, 'error'); 
            }).catch(err => { showWebToast("网络错误", 'error'); clearInterval(timer); btn.disabled = false; btn.innerText = originalText; });
        }
        function sendResetEmailCode(btn) {
            const email = document.getElementById('resetEmail').value;
            if (!email || !email.includes('@')) { showWebToast("请输入有效的邮箱", 'error'); return; }
            btn.disabled = true; let seconds = 60; const originalText = btn.innerText; btn.innerText = `等待 ${seconds}s`;
            const timer = setInterval(() => { seconds--; if (seconds <= 0) { clearInterval(timer); btn.disabled = false; btn.innerText = originalText; } else { btn.innerText = `等待 ${seconds}s`; } }, 1000);
            fetch('/auth_ajax.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: `action=send_reset_code&email=${encodeURIComponent(email)}` }).then(r => r.json()).then(res => { 
                if(res.code===1) showWebToast(res.msg, 'success'); else showWebToast(res.msg, 'error'); 
            }).catch(err => { showWebToast("网络错误", 'error'); clearInterval(timer); btn.disabled = false; btn.innerText = originalText; });
        }

        function handleAuth(e, action) { 
            e.preventDefault(); 
            var formData = new FormData(e.target); 
            if (action === 'register') {
                const username = formData.get('username'); const password = formData.get('password'); const repassword = formData.get('repassword');
                if (!/^[a-zA-Z0-9]+$/.test(username)) { showWebToast("用户名只能使用英文和数字", 'error'); return; }
                if (username.toLowerCase() === 'admin') { showWebToast("用户名不能为admin", 'error'); return; }
                if (password !== repassword) { showWebToast("两次输入的密码不一致", 'error'); return; }
            }
            formData.append('action', action); 
            fetch('/auth_ajax.php', { method: 'POST', body: formData }).then(r => r.json()).then(res => { 
                if(res.code === 1) {
                    if (action === 'reset_password') {
                        showWebToast(res.msg, 'success');
                        switchAuth('login');
                    } else {
                        if (action === 'register') { showWebToast(res.msg, 'success'); setTimeout(() => switchAuth('login'), 1000); } 
                        else { showWebToast(`🎉 登录成功！欢迎回来 ${res.username}`, 'success'); setTimeout(() => location.reload(), 1500); }
                    }
                } else { showWebToast(res.msg, 'error'); } 
            }).catch(e => { showWebToast("请求失败: " + e, 'error'); }); 
        }
        
        document.addEventListener("DOMContentLoaded", function() {
            // Mobile Auto Play
            if (window.innerWidth < 768) {
                initMobileAutoPlay();
            }

            // === [强制重置] 弹窗检测链 (版本号升级到 v3) ===
            // 1. 先检查是否成年 (v3)
            if (!localStorage.getItem('is_adult_v3')) {
                var am = document.getElementById('ageModal');
                if(am) new bootstrap.Modal(am).show();
            } else {
                // 2. 如果已成年，直接检查公告
                checkNoticeFlow();
            }
            
            // 监听公告关闭事件 -> 触发广告
            var noticeEl = document.getElementById('siteNoticeModal');
            if (noticeEl) {
                noticeEl.addEventListener('hidden.bs.modal', function () {
                    checkAdFlow();
                });
            }
        });

        // 确认年龄的回调
        function confirmAge() {
            localStorage.setItem('is_adult_v3', 'true'); // 写入 v3
            var ageModalEl = document.getElementById('ageModal');
            var modalInstance = bootstrap.Modal.getInstance(ageModalEl);
            if(modalInstance) modalInstance.hide();
            
            // 确认后立即尝试弹公告
            checkNoticeFlow();
        }

        // 逻辑链第2步：检查公告
        function checkNoticeFlow() {
            // 安全输出 PHP 变量
            var noticeContent = <?php echo json_encode($site_notice); ?>;
            // 如果有公告且未读过
            if(noticeContent && noticeContent.trim() !== "" && !sessionStorage.getItem('notice_seen')) {
                var nm = document.getElementById('siteNoticeModal');
                if(nm) {
                    new bootstrap.Modal(nm).show();
                    sessionStorage.setItem('notice_seen', 'true');
                } else {
                    checkAdFlow(); // 没公告元素，跳下一步
                }
            } else {
                checkAdFlow(); // 没公告或已读，跳下一步
            }
        }

        // 逻辑链第3步：检查广告
        function checkAdFlow() {
            var hasAd = <?php echo !empty($ads['popup']['img']) ? 'true' : 'false'; ?>;
            // 如果有广告且未看过
            if(hasAd && !sessionStorage.getItem('ad_seen')) {
                var am = document.getElementById('adPopupModal');
                if(am) {
                    new bootstrap.Modal(am).show();
                    sessionStorage.setItem('ad_seen', 'true');
                }
            }
        }

    function initMobileAutoPlay() {
        if ('IntersectionObserver' in window) {
            
            const options = {
                root: null,
                rootMargin: '0px',
                threshold: 0.75 
            };

            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    const el = entry.target;
                    
                    if (entry.isIntersecting) {
                        let timer = setTimeout(() => {
                            if (el.getAttribute('data-hover-timer')) { 
                                stopAllOtherVideos(el);
                                
                                el.setAttribute('data-loading', 'true');
                                playVideo(el); 
                            }
                        }, 800); 

                        el.setAttribute('data-hover-timer', timer);

                    } else {
                        const timer = el.getAttribute('data-hover-timer');
                        if (timer) {
                            clearTimeout(parseInt(timer));
                            el.removeAttribute('data-hover-timer');
                        }

                        if (el.getAttribute('data-loading')) {
                            el.removeAttribute('data-loading');
                            stopPreview(el);
                        }
                    }
                });
            }, options);

            const videoItems = document.querySelectorAll('.video-item');
            videoItems.forEach(item => {
                observer.observe(item);
            });
        }
    }

    function stopAllOtherVideos(currentEl) {
        document.querySelectorAll('.video-item[data-loading="true"]').forEach(item => {
            if (item !== currentEl) {
                item.removeAttribute('data-loading');
                item.removeAttribute('data-hover-timer'); 
                stopPreview(item);
            }
        });
    }
    </script>
    <script type="text/javascript" src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit" defer></script>
</body>
</html>