<?php
// detail.php - V360.22 (Fixed: Like Toggle Logic + Breathing UI + XSS Protection)
// ★★★ 修复：开启输出缓冲，确保 setcookie 能成功写入 (解决游客限次失效问题) ★★★
ob_start();
// ★★★ 修复登录状态丢失：保持与 auth_ajax.php 一致的 Session 配置 ★★★
ini_set('session.cookie_path', '/');
ini_set('session.cookie_domain', ''); 
ini_set('session.gc_maxlifetime', 86400 * 7); 
session_set_cookie_params(86400 * 7, '/');
session_start();
// ★★★ 修复：强制禁止浏览器缓存，解决支付后状态不更新的问题 ★★★
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

// ================= 1. Basic Data Fetching =================
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id == 0) { header("Location: /404.php"); exit; }

$visitor_id = isset($_SESSION['uid']) ? $_SESSION['uid'] : 0;
$is_community = (isset($_GET['type']) && $_GET['type'] === 'community');

// --- [优化] 广告配置 ---
// ★★★ 修复：自动补全路径斜杠，防止详情页图片404 ★★★
$fix_path = function($url) {
    if (empty($url)) return '';
    if (strpos($url, 'http') === 0 || strpos($url, '//') === 0) return $url;
    return '/' . ltrim($url, '/');
};
$ads = [
    'popup'         => [ 'image' => $fix_path($sys_conf['ad_popup_img'] ?? ''), 'link' => $sys_conf['ad_popup_link'] ?? '' ],
    'top_banner'    => [ 'image' => $fix_path($sys_conf['ad_top_img'] ?? ''), 'link' => $sys_conf['ad_top_link'] ?? '#' ],
    'bottom_banner' => [ 'image' => $fix_path($sys_conf['ad_bottom_img'] ?? ''), 'link' => $sys_conf['ad_bottom_link'] ?? '#' ],
    'side_left'     => [ 'image' => $fix_path($sys_conf['ad_left_img'] ?? ''), 'link' => $sys_conf['ad_left_link'] ?? '#' ], 
    'side_right'    => [ 'image' => $fix_path($sys_conf['ad_right_img'] ?? ''), 'link' => $sys_conf['ad_right_link'] ?? '#' ] 
];

// URLs
$site_domain = $sys_conf['site_domain'] ?? 'https://' . $_SERVER['HTTP_HOST'];
$url_latest = $sys_conf['site_url_latest'] ?: $site_domain;
$url_permanent = $sys_conf['site_url_permanent'] ?: $site_domain;
$url_fabu = $sys_conf['site_url_fabu'] ?: $site_domain;
$collect_json = $sys_conf['collect_json_url'] ?? '暂未配置';
$api_base = rtrim($site_domain, '/'); // ★★★ 定义 API 基础路径 ★★★
$collect_xml = $sys_conf['collect_xml_url'] ?? '暂未配置';
$collect_player = $sys_conf['collect_player_url'] ?? '暂未配置';

// Page Content
$page_content = [ 'faq' => $sys_conf['page_faq']?:'', 'contact' => $sys_conf['page_contact']?:'', 'privacy' => $sys_conf['page_privacy']?:'', 'terms' => $sys_conf['page_terms']?:'', 'dmca' => $sys_conf['page_dmca']?:'', '2257' => $sys_conf['page_2257']?:'' ];
$site_notice = $sys_conf['site_notice'] ?? ''; 

// Video Query
$video = []; 
if ($is_community) {
    $sql = "SELECT p.*, u.username, u.avatar FROM user_posts p LEFT JOIN users u ON p.user_id = u.id WHERE p.id = $id";
    $res = $db->query($sql);
    if ($res && $res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $video['id'] = $row['id'];
        $video['vod_name'] = $row['content'] ? mb_substr($row['content'], 0, 50) : '用户视频 - 国产自拍福利';
        $video['vod_pic'] = $row['cover_url'];
        $video['vod_play_url'] = $row['video_url'];
        $video['vod_time'] = $row['created_at'];
        $video['type_name'] = '社区投稿';
        $video['type_id'] = 0; 
        $video['user_id'] = $row['user_id'];
        $video['vod_content'] = $row['content'];
        $video['vod_tag'] = '自拍,原创,国产精品';
        $video['vod_hits'] = $row['views'];
        $video['vod_up'] = $row['likes'];
        $db->query("UPDATE user_posts SET views = views + 1 WHERE id = $id");
    } else { die("Video not found"); }
} else {
    $video = $db->query("SELECT v.*, t.type_name FROM videos v LEFT JOIN my_types t ON v.type_id=t.type_id WHERE v.id = $id")->fetch_assoc();
    if (!$video) { header("Location: /404.php"); exit; }
    $db->query("UPDATE videos SET vod_hits = vod_hits + 1 WHERE id = $id");
}

// ★★★ 新增：检测用户是否已点赞 (初始化状态) ★★★
$has_liked = false;
if ($visitor_id > 0) {
    // 假设你的点赞表叫 video_likes，字段有 user_id 和 video_id
    // 如果没有这张表，请确保 action_ajax.php 里有建表逻辑，或者忽略此处的初始化显示
    $check_like = $db->query("SELECT id FROM video_likes WHERE user_id = $visitor_id AND video_id = $id LIMIT 1");
    if ($check_like && $check_like->num_rows > 0) {
        $has_liked = true;
    }
}

// SEO Engine
$seo_site_name = $sys_conf['seo_title'] ?: '988资源';
$seo_max_len   = intval($sys_conf['seo_max_title_len'] ?? 60);
$seo_rule      = $sys_conf['seo_title_rule_detail'] ?: '{video_name} - {site_name}';
$seo_desc_tpl  = $sys_conf['seo_desc_template'] ?: '欢迎观看{video_name}，发布于{time}，属于{type_name}分类...';
$seo_title = str_replace(['{video_name}', '{type_name}', '{site_name}'], [$video['vod_name'], $video['type_name'], $seo_site_name], $seo_rule);
if (mb_strlen($seo_title, 'utf-8') > $seo_max_len) { $seo_title = mb_substr($seo_title, 0, $seo_max_len, 'utf-8') . '...'; }
$content_filler = str_replace(['{video_name}', '{type_name}', '{time}', '{site_name}'], [$video['vod_name'], $video['type_name'], $video['vod_time'], $seo_site_name], $seo_desc_tpl);
$final_desc_content = !empty($video['vod_content']) ? $video['vod_content'] : $content_filler;
$raw_desc = strip_tags($final_desc_content);
$seo_desc = mb_substr($raw_desc, 0, 150) . '...';
$seo_keywords = $sys_conf['seo_keywords'] . ',' . str_replace(' ', ',', $video['vod_tag']);

// URLs
$canonical_path = $is_community ? "/community/{$id}.html" : "/video/{$id}.html";
$canonical_full_url = rtrim($site_domain, '/') . $canonical_path;
$raw_url = $video['vod_play_url'];
// 1. 处理本地文件路径 (保持您原有的逻辑)
if (strpos($raw_url, 'http') === false && strpos($raw_url, 'proxy.php') === false) {
    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https://" : "http://";
    $current_domain = $protocol . $_SERVER['HTTP_HOST'] . '/';
    $raw_url = $current_domain . ltrim($raw_url, '/');
}

// ★★★ 2. 核心修正：动态构建播放器地址 (修复硬编码问题) ★★★
// 使用后台配置的播放器域名，而不是写死的地址
// 逻辑优化：优先使用后台配置，如果后台为空，则使用默认值
$db_player = $sys_conf['player_domain'] ?? '';
$default_player = 'https://www.iwatch.vip/index.php?url=';
$player_domain = !empty($db_player) ? $db_player : $default_player;
$player_domain = rtrim($player_domain, '=') . '=';
$play_url = $player_domain . urlencode($raw_url) . "&id=" . intval($video['id']);

// ★★★ 付费/限次逻辑 (Paywall Logic) ★★★
$preview_time = intval($sys_conf['free_preview_time'] ?? 0); // 获取试看时长
$allow_watch = true;

// ★★★ 新增：视频充值/限制总开关 ★★★
$video_pay_open = ($sys_conf['video_pay_status'] ?? '1') === '1'; // 默认为1(开启)

// ★★★ 修改：检查视频会员状态 (独立字段) ★★★
$is_video_vip = false;
if (isset($_SESSION['uid'])) {
    $uid = $_SESSION['uid'];
    $u_vip = $db->query("SELECT video_vip_expire FROM users WHERE id=$uid")->fetch_assoc();
    // ★★★ 调试：如果字段不存在，尝试自动修复 ★★★
    if (!$u_vip) { $db->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS video_vip_expire DATETIME DEFAULT NULL"); }
    
    if ($u_vip && !empty($u_vip['video_vip_expire']) && strtotime($u_vip['video_vip_expire']) > time()) {
        $is_video_vip = true;
    }
}

$is_vip = $is_video_vip; // 兼容下方逻辑变量名

// UP Info
$up_id = 0; $is_real_user = false; $up_name = "管理员"; $up_avatar = "https://api.dicebear.com/7.x/avataaars/svg?seed=Admin"; $up_fans = "官方认证"; $is_following = false;
if (isset($video['user_id']) && $video['user_id'] > 0) {
    $u_res = $db->query("SELECT id, username, avatar FROM users WHERE id = " . intval($video['user_id']));
    if ($u_res && $u_row = $u_res->fetch_assoc()) {
        $up_id = $u_row['id']; $up_name = $u_row['username']; $up_avatar = $u_row['avatar'];
        $fans_res = $db->query("SELECT COUNT(*) as c FROM user_follows WHERE following_id=$up_id");
        $real_fans = $fans_res ? $fans_res->fetch_assoc()['c'] : 0;
        $up_fans = "$real_fans 粉丝"; $is_real_user = true;
        if ($visitor_id > 0 && $visitor_id != $up_id) {
            $check_follow = $db->query("SELECT id FROM user_follows WHERE follower_id=$visitor_id AND following_id=$up_id");
            if ($check_follow->num_rows > 0) $is_following = true;
        }
    }
}

// Comments
$comments = []; $real_comment_count = 0;
$count_res = $db->query("SELECT COUNT(*) as c FROM comments WHERE video_id = $id");
if ($count_res) $real_comment_count = $count_res->fetch_assoc()['c'];
$c_res = $db->query("SELECT c.*, u.username, u.avatar FROM comments c LEFT JOIN users u ON c.user_id = u.id WHERE c.video_id = $id AND c.parent_id = 0 ORDER BY c.id DESC LIMIT 20");
if ($c_res) { while($row = $c_res->fetch_assoc()) { $row['children'] = []; $child_res = $db->query("SELECT c.*, u.username, u.avatar, r.username as reply_name FROM comments c LEFT JOIN users u ON c.user_id = u.id LEFT JOIN users r ON c.reply_to_uid = r.id WHERE c.parent_id = {$row['id']} ORDER BY c.id ASC"); if($child_res) { while($sub = $child_res->fetch_assoc()) $row['children'][] = $sub; } $comments[] = $row; } }

// Related
$rel_list = null;
if ($is_community) {
    $rel_list = $db->query("SELECT id, content as vod_name, cover_url as vod_pic, '社区' as type_name, 'UP主' as vod_area, views as vod_hits FROM user_posts WHERE status=1 AND id != $id ORDER BY RAND() LIMIT 15");
    if ($rel_list->num_rows < 1) {
        $rel_list = $db->query("SELECT v.id, v.vod_name, v.vod_pic, t.type_name, '官方' as vod_area, v.vod_hits, 0 as is_community FROM videos v LEFT JOIN my_types t ON v.type_id=t.type_id ORDER BY RAND() LIMIT 15");
    }
} else {
    $rel_list = $db->query("SELECT v.*, t.type_name, 0 as is_community FROM videos v LEFT JOIN my_types t ON v.type_id=t.type_id WHERE v.type_id={$video['type_id']} AND v.id != $id ORDER BY RAND() LIMIT 15");
}

// Friend Links
$friend_links = false;
$check_links = $db->query("SHOW TABLES LIKE 'friend_links'");
if($check_links && $check_links->num_rows > 0) $friend_links = $db->query("SELECT * FROM friend_links ORDER BY sort ASC, id DESC LIMIT 50");
$tags = array_filter(explode(',', $video['vod_tag']));
$wd = ''; 
?>
<?php
// --- 生成 Schema.org VideoObject 数据 ---
$schema_date = date('c', strtotime($video['vod_time'])); // ISO 8601 格式
$schema_thumb = strpos($video['vod_pic'], 'http') === 0 ? $video['vod_pic'] : $site_domain . $video['vod_pic'];
$schema_json = [
    "@context" => "https://schema.org",
    "@type" => "VideoObject",
    "name" => $video['vod_name'],
    "description" => $seo_desc,
    "thumbnailUrl" => [$schema_thumb],
    "uploadDate" => $schema_date,
    "contentUrl" => $raw_url, 
    "embedUrl" => $play_url,
    "interactionStatistic" => ["@type" => "InteractionCounter", "interactionType" => ["@type" => "WatchAction"], "userInteractionCount" => intval($video['vod_hits'])]
];
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($seo_title); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($seo_desc); ?>">
    <meta name="keywords" content="<?php echo htmlspecialchars($seo_keywords); ?>">
    <link rel="canonical" href="<?php echo $canonical_full_url; ?>" />
    <meta property="og:title" content="<?php echo htmlspecialchars($video['vod_name']); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($seo_desc); ?>">
    <meta property="og:type" content="video.movie">
    <script type="application/ld+json"><?php echo json_encode($schema_json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
    <link rel="icon" href="/favicon.png" type="image/png">
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <script async src="https://www.googletagmanager.com/gtag/js?id=G-7HEJ2B1NLB"></script>
    <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','G-7HEJ2B1NLB');</script>
    <script>var url_1736="https://api.zzfxfz.com";var token_1736="c60fa758629b02ace8864e171936c5ab735a919f4bf87564f45bb42129fb25ad";var cltj_1736=document.createElement("script");cltj_1736.src=url_1736+"/tj/tongji.js?v=2.201";var s_1736=document.getElementsByTagName("script")[0];s_1736.parentNode.insertBefore(cltj_1736,s_1736);</script>
    
    <style>
        /* === 动态背景 === */
        body { 
            background: linear-gradient(-45deg, #050505, #1a0b2e, #0f172a, #000000);
            background-size: 600% 600%; 
            animation: deepBreath 12s ease infinite;
            color: #f1f1f1; font-family: "Roboto", sans-serif; padding-top: 60px; overflow-x: hidden;
        }
        @keyframes deepBreath { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
        a { text-decoration: none; color: inherit; transition: 0.2s; }
        .navbar-custom { background: rgba(20, 20, 30, 0.95); backdrop-filter: blur(15px); border-bottom: 1px solid rgba(255,255,255,0.05); height: 60px; box-shadow: 0 4px 30px rgba(0, 0, 0, 0.3); }
        .loading-text { display: flex; gap: 5px; align-items: center; font-weight: 800; font-size: 1.4rem; letter-spacing: -0.5px; text-decoration: none; }
        .loading-text .text-white { color: #fff; }
        .loading-text .text-purple { background: #d900ff; color: #fff; padding: 2px 6px; border-radius: 4px; font-size: 1rem; box-shadow: 0 0 10px rgba(217, 0, 255, 0.5); }
        .search-bar { background: rgba(255,255,255,0.1); border-radius: 50px; padding: 5px 20px; display: flex; align-items: center; width: 100%; border: 1px solid rgba(255,255,255,0.1); transition: 0.3s; }
        .search-bar:focus-within { background: rgba(0,0,0,0.5); border-color: #ff00cc; box-shadow: 0 0 10px rgba(255,0,204,0.2); }
        .search-input { background: transparent; border: none; color: #fff; flex: 1; outline: none; font-size: 14px; }
        .nav-news-btn { position: relative; display: flex; align-items: center; justify-content: center; width: 42px; height: 42px; border-radius: 50%; background: rgba(255, 255, 255, 0.08); color: #fca311; font-size: 20px; border: 1px solid rgba(252, 163, 17, 0.3); transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275); text-decoration: none; box-shadow: 0 0 10px rgba(252, 163, 17, 0.1); margin-right: 12px; }
        .nav-news-btn:hover { background: #fca311; color: #000; transform: scale(1.15); box-shadow: 0 0 20px rgba(252, 163, 17, 0.6); border-color: #fca311; }
        .news-notify-dot { position: absolute; top: 8px; right: 8px; width: 9px; height: 9px; background-color: #ff3b30; border: 2px solid #fff; border-radius: 50%; animation: pulse-red 2s infinite; }
        @keyframes pulse-red { 0% { box-shadow: 0 0 0 0 rgba(255, 59, 48, 0.7); } 70% { box-shadow: 0 0 0 6px rgba(255, 59, 48, 0); } 100% { box-shadow: 0 0 0 0 rgba(255, 59, 48, 0); } }
        .banner-box { display: block; border-radius: 12px; overflow: hidden; position: relative; background: #222; width: 100%; box-shadow: 0 10px 30px rgba(0,0,0,0.5); transition: transform 0.3s; }
        .banner-box:hover { transform: translateY(-3px); }
        .banner-box img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .banner-label { position: absolute; bottom: 0; right: 0; background: rgba(0,0,0,0.6); color: #fff; font-size: 10px; padding: 2px 6px; border-top-left-radius: 4px; }
        .banner-top-full { height: 120px; margin-top: 20px; margin-bottom: 20px; }
        @media (min-width: 992px) { .banner-top-full { height: 160px; } }
        .banner-bottom-full { height: 100px; margin-top: 30px; }
        @media (min-width: 992px) { .banner-bottom-full { height: 150px; } }
        .main-container { max-width: 1700px; margin: 0 auto; padding: 20px; display: flex; gap: 24px; align-items: flex-start; width: 100%; }
        .left-col { flex: 1; min-width: 0; width: 100%; } 
        .right-col { width: 400px; flex-shrink: 0; height: calc(100vh - 80px); position: sticky; top: 70px; overflow-y: auto; padding-right: 5px; }
        @media (max-width: 1000px) { .main-container { flex-direction: column; padding: 0; gap: 0; } .right-col { width: 100%; height: auto; position: static; overflow: visible; padding: 15px; } .left-col { padding-bottom: 20px; } .player-wrapper { border-radius: 0 !important; } .navbar-custom .container-fluid { padding-left: 15px; padding-right: 15px; } }
        .player-wrapper { position: relative; padding-top: 56.25%; background: #000; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 40px rgba(0,0,0,0.5); }
        .player-iframe { position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: none; }
        .video-info { padding: 0 15px; } 
        .video-title { font-size: 20px; font-weight: 600; line-height: 1.4; margin-bottom: 10px; color: #fff; margin-top: 15px; }
        .video-stats { color: #aaa; font-size: 14px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 15px; margin-bottom: 15px; }
        #google_translate_element { display: inline-block; margin-right: 10px; }
        .goog-te-banner-frame { display: none !important; } body { top: 0 !important; }
        .goog-te-gadget-simple { background-color: rgba(255,255,255,0.1) !important; border: 1px solid rgba(255,255,255,0.2) !important; padding: 4px 8px !important; border-radius: 20px; color: #fff !important; display: inline-flex; align-items: center; }
        .goog-te-gadget-simple a { color: #fff !important; font-weight: bold; text-decoration: none; }
        .goog-te-gadget-simple img, .goog-te-gadget-icon, .goog-te-menu-value span:last-child { display: none !important; }
        .goog-te-menu-value span { color: #fff !important; border-left: none !important; font-size: 13px; }

        /* ★★★ 呼吸感按钮样式优化 ★★★ */
        .action-btn { 
            background: rgba(255,255,255,0.08); 
            color: #ddd; border: 1px solid rgba(255,255,255,0.1); 
            padding: 8px 20px; border-radius: 30px; font-size: 14px; margin-left: 10px; 
            display: inline-flex; align-items: center; gap: 8px; 
            transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1); 
            cursor: pointer; 
            box-shadow: 0 4px 6px rgba(0,0,0,0.2);
        }
        .action-btn:hover { 
            background: rgba(255,255,255,0.15); color: #fff; 
            transform: translateY(-2px); 
            box-shadow: 0 6px 12px rgba(255, 0, 204, 0.2); 
            border-color: rgba(255, 0, 204, 0.3);
        }
        .action-btn:active { transform: scale(0.95); }
        .action-btn.liked { 
            color: #fff; 
            background: linear-gradient(45deg, #d900ff, #ff00cc); 
            border: none;
            box-shadow: 0 0 15px rgba(255, 0, 204, 0.5); 
            animation: pulse-like 2s infinite;
        }
        @keyframes pulse-like { 0% { box-shadow: 0 0 0 0 rgba(255, 0, 204, 0.7); } 70% { box-shadow: 0 0 0 10px rgba(255, 0, 204, 0); } 100% { box-shadow: 0 0 0 0 rgba(255, 0, 204, 0); } }

        .uploader-bar { display: flex; align-items: center; justify-content: space-between; padding: 15px; background: rgba(30,30,40,0.6); backdrop-filter: blur(10px); border-radius: 12px; margin-bottom: 20px; border: 1px solid rgba(255,255,255,0.1); transition: 0.3s; }
        .uploader-bar.can-click:hover { border-color: #ff00cc; background: rgba(40,40,50,0.8); cursor: pointer; }
        .avatar { width: 48px; height: 48px; border-radius: 50%; object-fit: cover; }
        
        .btn-follow { 
            background: #fff; color: #000; border: none; font-weight: 600; padding: 6px 18px; border-radius: 20px; font-size: 14px; 
            transition: 0.3s; box-shadow: 0 0 10px rgba(255,255,255,0.3);
        }
        .btn-follow:hover { transform: scale(1.05); box-shadow: 0 0 15px rgba(255,255,255,0.5); }
        .btn-follow.following { background: #333; color: #aaa; border: 1px solid #555; box-shadow: none; }

        .desc-box { background: rgba(30,30,40,0.4); padding: 15px; border-radius: 12px; color: #ccc; font-size: 14px; line-height: 1.6; margin-bottom: 20px; }
        .tag-chip { display: inline-block; background: rgba(255,255,255,0.1); color: #aaa; padding: 4px 10px; border-radius: 6px; font-size: 12px; margin: 0 5px 5px 0; }
        
        .rec-card { display: flex; gap: 10px; margin-bottom: 12px; padding: 8px; border-radius: 8px; transition: all 0.3s; border: 1px solid transparent; }
        .rec-card:hover { background: rgba(255,255,255,0.05); transform: translateX(-5px); border-color: rgba(102, 0, 255, 0.3); }
        .rec-thumb { width: 168px; height: 94px; border-radius: 8px; overflow: hidden; flex-shrink: 0; position: relative; background: #222; }
        .rec-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .rec-duration { position: absolute; bottom: 4px; right: 4px; background: rgba(0,0,0,0.8); color: #fff; font-size: 10px; padding: 1px 4px; border-radius: 2px; }
        .rec-info { flex: 1; padding-top: 2px; }
        .rec-title { font-size: 14px; font-weight: 500; line-height: 1.4; margin-bottom: 4px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; color: #ddd; }
        .rec-meta { font-size: 12px; color: #888; }
        .loading-spinner { text-align: center; padding: 20px; display: none; color: #888; font-size: 13px; }
        
        .float-side { position: fixed; top: 120px; width: 140px; z-index: 90; transition: 0.3s; display: none; }
        .float-side img { width: 100%; border-radius: 8px; box-shadow: 0 5px 15px rgba(0,0,0,0.5); }
        .float-side.show { display: block; }
        .side-left { left: 10px; } .side-right { right: 10px; }
        @media (max-width: 1400px) { .float-side.show { display: none !important; } }
        
        .main-footer { background: #0f0f10; border-top: 1px solid #222; padding: 40px 0; color: #888; font-size: 13px; margin-top: 50px; }
        .footer-logo { font-size: 24px; font-weight: 900; color: #fca311; letter-spacing: 1px; margin-bottom: 10px; }
        .footer-col-title { color: #fff; font-size: 14px; margin-bottom: 15px; font-weight: bold; }
        .footer-link-list { list-style: none; padding: 0; margin: 0; }
        .footer-link-list li { margin-bottom: 8px; }
        .footer-link-list a { color: #888; text-decoration: none; }
        .footer-link-list a:hover { color: #fca311; }
        .footer-address p { margin-bottom: 5px; }
        .footer-address a { color: #fca311; text-decoration: none; }
        @media (max-width: 768px) { .footer-row-flex { flex-direction: column; gap: 30px; } }

        .modal-content { background: #1e1e2d; border: 1px solid rgba(255,255,255,0.1); color: #eee; border-radius: 16px; }
        .auth-tab { cursor: pointer; padding: 10px; text-align: center; width: 50%; border-bottom: 2px solid transparent; color: #888; transition: 0.3s; }
        .auth-tab.active { border-color: #ff00cc; color: #fff; font-weight: bold; }
        .auth-form { display: none; padding: 20px 0; }
        .auth-form.active { display: block; }
        .input-group-text-btn { cursor: pointer; background: #6600ff; border: none; color: #fff; font-size: 12px; }
        .input-group-text-btn:hover { background: #7a1aff; }

        .toast-container-custom { position: fixed; top: 20px; left: 50%; transform: translateX(-50%); z-index: 10000; display: flex; flex-direction: column; gap: 10px; width: 300px; pointer-events: none; }
        .toast-custom { background: rgba(30, 30, 40, 0.95); backdrop-filter: blur(10px); color: #fff; padding: 12px 20px; border-radius: 50px; box-shadow: 0 10px 30px rgba(0,0,0,0.5); display: flex; align-items: center; gap: 10px; border: 1px solid rgba(255,255,255,0.1); animation: slideDown 0.4s ease; font-size: 14px; pointer-events: auto; }
        .toast-custom.success { border-left: 4px solid #00ff9d; } .toast-custom.error { border-left: 4px solid #ff4d4f; } .toast-custom i { font-size: 18px; }
        .toast-custom.secondary { border-left: 4px solid #aaa; }
        @keyframes slideDown { from { transform: translateY(-20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        
        .comment-user-link { text-decoration: none; }
        .comment-user-link:hover img { border: 2px solid #ff00cc; }
        .comment-section { margin-top: 30px; }
        .comment-input-wrapper { border-bottom: 1px solid rgba(255,255,255,0.2); padding-bottom: 5px; transition: 0.3s; }
        .comment-input-wrapper:focus-within { border-bottom-color: #ff00cc; }
        .comment-input { background: transparent; border: none; color: #fff; width: 100%; padding: 10px 0; outline: none; font-size: 14px; }
        .comment-item { display: flex; gap: 15px; margin-bottom: 20px; animation: slideIn 0.3s ease-out; }
        .comment-content { flex: 1; }
        .comment-user { font-weight: bold; font-size: 13px; color: #fff; margin-bottom: 4px; }
        .comment-text { color: #ddd; font-size: 14px; line-height: 1.4; margin-bottom: 4px; }
        .comment-time { font-size: 12px; color: #aaa; margin-right: 15px; }
        .reply-box { display: none; margin-top: 15px; margin-left: 0; background: rgba(255,255,255,0.03); padding: 15px; border-radius: 8px; animation: slideDown 0.2s ease-out; }
        .reply-input { background: transparent; border: none; border-bottom: 1px solid #555; color: #eee; width: 100%; padding: 5px; outline: none; transition: 0.3s; }
        .reply-input:focus { border-bottom-color: #ff00cc; }
        .reply-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 10px; }
        .btn-cancel { background: transparent; color: #aaa; border: none; font-size: 13px; }
        .btn-send { background: #ff00cc; color: #fff; border: none; padding: 5px 15px; border-radius: 20px; font-size: 13px; transition:0.3s; }
        .btn-send:hover { transform: scale(1.05); box-shadow: 0 0 10px rgba(255,0,204,0.3); }
        .sub-comments { margin-left: 50px; margin-top: 10px; }
        .sub-item { display: flex; gap: 10px; margin-bottom: 10px; }
        .sub-avatar { width: 24px; height: 24px; border-radius: 50%; }
        
        .speed-badge { font-size: 12px; padding: 3px 8px; border-radius: 4px; background: #eee; color: #333; margin-left: 10px; }
        .speed-fast { background: #d1e7dd; color: #0f5132; }
        .speed-slow { background: #f8d7da; color: #842029; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        
        /* 弹窗样式 */
        .age-warning-icon { font-size: 3rem; color: #dc3545; display: block; margin: 0 auto; text-align: center; }
        #ageModal .modal-content { border: 2px solid #dc3545; box-shadow: 0 0 40px rgba(220, 53, 69, 0.4); }
        #siteNoticeModal .modal-content { border: 1px solid rgba(255,255,255,0.1); background: #1a1a1a; }

        .flink-section { margin-top: 40px; margin-bottom: 20px; }
        .flink-grid { display: grid; grid-template-columns: repeat(6, 1fr); gap: 10px; }
        .flink-item { display: block; background: rgba(255,255,255,0.03); text-align: center; padding: 10px 5px; border-radius: 8px; color: #888; font-size: 13px; border: 1px solid rgba(255,255,255,0.05); transition: 0.3s; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .flink-item:hover { background: linear-gradient(135deg, #6600ff, #ff00cc); color: #fff; border: none; transform: translateY(-3px); box-shadow: 0 5px 15px rgba(102,0,255,0.3); }
        .glass-panel { background: rgba(30, 30, 40, 0.6); backdrop-filter: blur(16px) saturate(180%); border: 1px solid rgba(255, 255, 255, 0.08); box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3); border-radius: 16px; }
        .category-header { font-size: 14px; color: #888; margin-bottom: 15px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        @media (max-width: 768px) { .flink-grid { grid-template-columns: repeat(3, 1fr); } }

        /* 新增：今日更新按钮样式 */
        .btn-gradient-fire {
            background: linear-gradient(135deg, #ff416c 0%, #ff4b2b 100%);
            color: #fff !important;
            border: none;
            transition: all 0.3s ease;
            white-space: nowrap;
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

         /* === 侧边悬浮工具栏 (一键上下 - 优化版) === */
        .float-bar { position: fixed; bottom: 120px; right: 20px; z-index: 990; display: flex; flex-direction: column; gap: 12px; }
        .float-btn { width: 44px; height: 44px; border-radius: 50%; background: rgba(30, 30, 40, 0.6); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); border: 1px solid rgba(255, 255, 255, 0.1); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 18px; cursor: pointer; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3); }
        .float-btn:hover { background: #d900ff; transform: translateY(-3px) scale(1.1); box-shadow: 0 10px 25px rgba(217, 0, 255, 0.4); border-color: rgba(255, 255, 255, 0.3); }
        .float-btn:active { transform: scale(0.95); }
        @keyframes pulse-live {
            0% { box-shadow: 0 0 0 0 rgba(236, 0, 140, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(236, 0, 140, 0); }
            100% { box-shadow: 0 0 0 0 rgba(236, 0, 140, 0); }
        }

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
    
    <div class="float-bar">
        <a href="/live.php" class="float-btn text-decoration-none" style="background: linear-gradient(135deg, #ec008c, #fc6767); border:none; animation: pulse-live 2s infinite;" title="酒店直播"><i class="bi bi-camera-video-fill"></i></a>
        <div class="float-btn" onclick="scrollToTop()" title="回到顶部"><i class="bi bi-arrow-up"></i></div>
        <div class="float-btn" onclick="scrollToBottom()" title="去到底部"><i class="bi bi-arrow-down"></i></div>
    </div>

    <?php if(!empty($ads['side_left']['image'])): ?>
    <div class="float-side side-left show animate__animated animate__fadeInLeft"><a href="<?php echo $ads['side_left']['link']; ?>" target="_blank"><img src="<?php echo $ads['side_left']['image']; ?>"></a></div>
    <?php endif; ?>
    <?php if(!empty($ads['side_right']['image'])): ?>
    <div class="float-side side-right show animate__animated animate__fadeInRight"><a href="<?php echo $ads['side_right']['link']; ?>" target="_blank"><img src="<?php echo $ads['side_right']['image']; ?>"></a></div>
    <?php endif; ?>

    <nav class="navbar navbar-custom fixed-top px-3 px-md-4 animate__animated animate__fadeInDown">
        <div class="container-fluid d-flex align-items-center justify-content-between">
            <a href="/" class="loading-text" title="返回首页">
                <span class="text-white">988</span><span class="text-purple">CAOBI</span>
            </a>
            
            <div class="d-none d-md-block flex-grow-1 mx-4 mx-lg-5" style="max-width: 500px;">
                <form class="search-bar" action="/index.php">
                    <input type="text" name="wd" class="search-input" placeholder="输入关键词搜索..." value="<?php echo htmlspecialchars($wd); ?>">
                    <button type="submit" class="btn btn-link text-secondary p-0"><i class="bi bi-search"></i></button>
                </form>
            </div>
            
            <div class="d-flex align-items-center gap-3">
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

                    <button class="btn btn-sm btn-outline-light rounded-pill px-3 border-secondary text-secondary-emphasis" data-bs-toggle="modal" data-bs-target="#collectModal" title="采集API">
                        <i class="bi bi-hdd-network"></i> API
                    </button>
                </div>

                <?php if(isset($_SESSION['uid'])): ?>
                    <a href="/user.php"><img src="<?php echo $_SESSION['uavatar']; ?>" width="38" height="38" class="rounded-circle border border-2 border-secondary p-1"></a>
                <?php else: ?>
                    <button class="btn btn-primary btn-sm rounded-pill px-3 fw-bold shadow-sm ms-2" onclick="showAuthModal()">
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
            <button class="mobile-nav-item" data-bs-toggle="modal" data-bs-target="#collectModal">
                <div class="icon-box bg-api"><i class="bi bi-hdd-network"></i></div>
                <span>API</span>
            </button>
        </div>
    </div>

    <?php if(!empty($ads['top_banner']['image'])): ?>
    <div class="container banner-slot show mt-4 animate__animated animate__fadeInDown">
        <a href="<?php echo $ads['top_banner']['link']; ?>" target="_blank" class="banner-box banner-top-full">
            <img src="<?php echo $ads['top_banner']['image']; ?>" alt="Top AD">
            <span class="banner-label">推荐</span>
        </a>
    </div>
    <?php endif; ?>

    <div class="main-container animate__animated animate__fadeInUp">
        <div class="left-col">
            <div class="player-wrapper">
                <iframe src="<?php echo $play_url; ?>" class="player-iframe" allowfullscreen allow="autoplay"></iframe>
                
                <!-- ★★★ 新增：试看结束遮罩 (默认隐藏) ★★★ -->
                <div id="previewPaywall" class="paywall-overlay flex-column align-items-center justify-content-center text-center h-100" style="background:#000;color:#fff;position:absolute;top:0;left:0;width:100%;display:none;z-index:99;">
                    <i class="bi bi-stop-circle display-1 text-warning mb-3"></i>
                    <h4 class="fw-bold">试看已结束</h4>
                    <p class="text-muted mb-4">开通视频VIP，解锁完整版无限观看</p>
                    <div class="d-flex gap-3">
                        <?php if(!isset($_SESSION['uid'])): ?>
                            <button class="btn btn-primary rounded-pill px-4" onclick="showAuthModal()">登录 / 注册</button>
                        <?php else: ?>
                            <button onclick="openVideoVipModal()" class="btn btn-gradient-pink rounded-pill px-4 fw-bold">🚀 开通视频 VIP</button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="video-info">
                <?php if ($is_video_vip): ?>
                <div class="mt-3 animate__animated animate__fadeInLeft">
                    <span class="badge bg-warning text-dark border border-light shadow-sm py-2 px-3 rounded-pill">
                        <i class="bi bi-crown-fill me-1"></i> 尊贵VIP (有效期: <?php echo date('Y-m-d', strtotime($u_vip['video_vip_expire'])); ?>)
                    </span>
                </div>
                <?php endif; ?>
                <h1 class="video-title"><?php echo htmlspecialchars($seo_title); ?></h1>
                
                <div class="video-stats">
                    <div><span class="me-3"><?php echo number_format($video['vod_hits']); ?> Views</span><span><?php echo date('Y-m-d', strtotime($video['vod_time'])); ?></span></div>
                    <div class="d-none d-md-flex">
                        <button class="action-btn <?php echo $has_liked ? 'liked' : ''; ?>" id="btnLike" onclick="doLike(<?php echo $id; ?>)">
                            <i class="bi bi-hand-thumbs-up-fill"></i> <span id="likeCount"><?php echo $video['vod_up'] ?? 0; ?></span>
                        </button>
                        <button class="action-btn" onclick="shareMenu()"><i class="bi bi-share-fill"></i> Share</button>
                    </div>
                </div>
                
                <div class="uploader-bar <?php echo $is_real_user ? 'can-click' : ''; ?>" <?php echo $is_real_user ? "onclick=\"window.location.href='/profile.php?u=$up_id'\"" : ""; ?>>
                    <div class="d-flex align-items-center gap-3">
                        <?php if($is_real_user): ?><a href="/profile.php?u=<?php echo $up_id; ?>" onclick="event.stopPropagation()"><?php endif; ?>
                            <img src="<?php echo $up_avatar; ?>" class="avatar">
                        <?php if($is_real_user): ?></a><?php endif; ?>
                        <div><span class="d-block fw-bold"><?php echo $up_name; ?></span><span class="small text-muted"><?php echo $up_fans; ?></span></div>
                    </div>
                    <?php if($is_real_user): ?>
                    <div class="d-flex gap-2">
                        <button class="btn btn-outline-secondary rounded-pill btn-sm px-3" onclick="event.stopPropagation(); showMsgModal(<?php echo $up_id; ?>, '<?php echo $up_name; ?>')">Chat</button>
                        <button class="btn-follow <?php echo $is_following?'following':''; ?>" id="btnFollow" onclick="event.stopPropagation(); doFollow(<?php echo $up_id; ?>)">
                            <?php echo $is_following ? '已关注' : '关注'; ?>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="desc-box">
                    <div class="mb-3"><?php foreach($tags as $tag): if(trim($tag)): ?><a href="/index.php?wd=<?php echo urlencode(trim($tag)); ?>" class="tag-chip">#<?php echo trim($tag); ?></a><?php endif; endforeach; ?></div>
                    <div style="white-space: pre-wrap; color:#bbb;"><?php echo $final_desc_content; ?></div>
                </div>
                
                <div class="comment-section">
                    <h2 class="h5 mb-4 text-light">精彩评论 (<span id="commentCountDisplay"><?php echo $real_comment_count; ?></span>)</h2>
                    
                    <?php if(isset($_SESSION['uid'])): ?>
                    <div class="d-flex gap-3 mb-4">
                        <img src="<?php echo $_SESSION['uavatar']; ?>" class="rounded-circle" style="width:40px;height:40px;object-fit:cover;">
                        <div class="flex-grow-1">
                            <div class="comment-input-wrapper">
                                <input type="text" id="commentInput" class="comment-input" placeholder="添加评论...">
                            </div>
                            <div class="text-end mt-2">
                                <button class="btn-send" onclick="postComment(<?php echo $id; ?>, 0, 0, <?php echo $is_community ? 'true' : 'false'; ?>)">评论</button>
                            </div>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="alert alert-dark text-center border-secondary py-2 small"><a href="javascript:;" onclick="showAuthModal()" class="text-primary text-decoration-none">登录</a> 后发表评论</div>
                    <?php endif; ?>
                    
                    <div id="commentList">
                        <?php foreach($comments as $c): ?>
                        <div class="comment-item" id="comment-<?php echo $c['id']; ?>">
                            <div class="d-flex gap-3 w-100">
                                <a href="profile.php?u=<?php echo $c['user_id']; ?>" class="comment-user-link">
                                    <img src="<?php echo $c['avatar']; ?>" class="rounded-circle" style="width:40px;height:40px;object-fit:cover;">
                                </a>
                                <div class="comment-content">
                                    <div class="comment-user"><?php echo $c['username']; ?></div>
                                    <div class="comment-text"><?php echo htmlspecialchars($c['content']); ?></div>
                                    <div class="d-flex gap-3 align-items-center mt-1">
                                        <span class="comment-time"><?php echo date('m-d H:i', strtotime($c['created_at'])); ?></span>
                                        <a href="javascript:;" class="text-muted small text-decoration-none" onclick="toggleReply(<?php echo $c['id']; ?>)">回复</a>
                                    </div>
                                    
                                    <div class="reply-box" id="reply-box-<?php echo $c['id']; ?>">
                                        <input type="text" id="reply-input-<?php echo $c['id']; ?>" class="reply-input" placeholder="回复 @<?php echo $c['username']; ?>...">
                                        <div class="reply-actions">
                                            <button class="btn-cancel" onclick="toggleReply(<?php echo $c['id']; ?>)">取消</button>
                                            <button class="btn-send" onclick="postComment(<?php echo $id; ?>, <?php echo $c['id']; ?>, <?php echo $c['user_id']; ?>, <?php echo $is_community ? 'true' : 'false'; ?>)">回复</button>
                                        </div>
                                    </div>

                                    <div class="sub-comments" id="sub-comments-<?php echo $c['id']; ?>">
                                    <?php if(!empty($c['children'])): foreach($c['children'] as $sub): ?>
                                        <div class="sub-item">
                                            <a href="profile.php?u=<?php echo $sub['user_id']; ?>" class="comment-user-link">
                                                <img src="<?php echo $sub['avatar']; ?>" class="sub-avatar">
                                            </a>
                                            <div>
                                                <div class="comment-user" style="font-size:12px"><?php echo $sub['username']; ?> <span class="text-muted fw-normal">回复</span> <?php echo $sub['reply_name']??''; ?></div>
                                                <div class="comment-text text-white-50" style="font-size:13px"><?php echo htmlspecialchars($sub['content']); ?></div>
                                            </div>
                                        </div>
                                    <?php endforeach; endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if(!empty($ads['bottom_banner']['image'])): ?>
                <div class="mt-4 animate__animated animate__fadeInUp">
                    <a href="<?php echo $ads['bottom_banner']['link']; ?>" target="_blank" class="banner-box banner-bottom-full">
                        <img src="<?php echo $ads['bottom_banner']['image']; ?>" alt="Bottom AD">
                        <span class="banner-label">推荐</span>
                    </a>
                </div>
                <?php endif; ?>
                </div>
        </div>

        <div class="right-col" id="rightCol">
            <div class="d-flex justify-content-between align-items-center mb-3 px-2"><h2 class="h6 m-0 fw-bold text-white">热门推荐</h2></div>
            <div id="recContainer">
                <?php while($row = $rel_list->fetch_assoc()): 
                    $is_row_community = (isset($row['vod_area']) && $row['vod_area'] === 'UP主');
                    if (isset($row['is_community']) && $row['is_community'] == 0) $is_row_community = false;
                    $link_url = ($is_row_community ? "community/" : "video/") . $row['id'] . ".html";
                ?>
                <a href="/<?php echo $link_url; ?>" class="rec-card animate__animated animate__fadeInRight">
                    <div class="rec-thumb"><img src="<?php echo $row['vod_pic']; ?>" loading="lazy"><span class="rec-duration"><?php echo $row['type_name'] ?? 'HD'; ?></span></div>
                    <div class="rec-info"><div class="rec-title"><?php echo $row['vod_name']; ?></div><div class="rec-meta text-muted mt-1"><?php echo $row['vod_area'] ?: 'UP主'; ?></div><div class="rec-meta"><?php echo number_format($row['vod_hits'] ?? rand(100,9999)); ?> views</div></div>
                </a>
                <?php endwhile; ?>
            </div>
            <div id="loadSpinner" class="loading-spinner"><i class="bi bi-arrow-repeat spinner-border spinner-border-sm"></i> Loading...</div>
        </div>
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

    <div class="modal fade" id="feedbackModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="background: #1e1e2d; color: #fff; border: 1px solid #333;">
                <div class="modal-header border-secondary">
                    <h5 class="modal-title">🚀 访问体验反馈</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="feedbackForm">
                        <div class="mb-3 p-2 border border-secondary rounded bg-dark d-flex justify-content-between align-items-center">
                            <span class="text-secondary small">网页打开速度:</span>
                            <span id="pageSpeedDisplay" class="fw-bold">检测中...</span>
                            <input type="hidden" name="speed" id="pageSpeedInput" value="0">
                            <input type="hidden" name="url" value="<?php echo 'https://'.$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI']; ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">视频播放流畅度</label>
                            <div class="d-flex gap-2">
                                <input type="radio" class="btn-check" name="video_status" id="vs1" value="秒开/流畅" checked>
                                <label class="btn btn-outline-success btn-sm flex-fill" for="vs1">🚀 秒开流畅</label>
                                <input type="radio" class="btn-check" name="video_status" id="vs2" value="偶尔卡顿">
                                <label class="btn btn-outline-warning btn-sm flex-fill" for="vs2">😐 偶尔卡顿</label>
                                <input type="radio" class="btn-check" name="video_status" id="vs3" value="无法播放">
                                <label class="btn btn-outline-danger btn-sm flex-fill" for="vs3">😡 无法播放</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">其他问题 / 建议</label>
                            <textarea name="content" id="feedbackContent" class="form-control bg-dark text-light border-secondary" rows="3" placeholder="例如：对本站的优化需求."></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">提交反馈</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <footer class="main-footer animate__animated animate__fadeInUp">
        <div class="container">
            <div class="row footer-row-flex">
                <div class="col-md-7">
                    <div class="footer-logo"><span class="text-white">988</span><span class="text-purple">CAOBI</span></div>
                    <p class="mb-3 text-secondary">Copyright © 2026 988CAOBI.COM All rights reserved</p>
                    <div class="footer-address">
                        <p>最新地址: <a href="<?php echo $url_latest; ?>" target="_blank" class="text-warning"><?php echo $url_latest; ?></a></p>
                        <p>永久入口: <a href="<?php echo $url_permanent; ?>" target="_blank" class="text-warning"><?php echo $url_permanent; ?></a></p>
                        <p>官方发布页: <a href="<?php echo $url_fabu; ?>" target="_blank" class="text-warning"><?php echo $url_fabu; ?></a></p>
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
                            <div class="mb-3"><label class="form-label text-muted small fw-bold text-uppercase">JSON 接口 (推荐)</label><div class="input-group"><input type="text" class="form-control form-control-sm bg-dark text-white border-secondary" value="<?php echo htmlspecialchars($collect_json ?? ''); ?>" readonly><button class="btn btn-outline-secondary btn-sm" onclick="copyInput(this)">复制</button></div></div>
                            <div class="mb-3"><label class="form-label text-muted small fw-bold text-uppercase">XML 接口</label><div class="input-group"><input type="text" class="form-control form-control-sm bg-dark text-white border-secondary" value="<?php echo htmlspecialchars($collect_xml ?? ''); ?>" readonly><button class="btn btn-outline-secondary btn-sm" onclick="copyInput(this)">复制</button></div></div>
                            <div class="mb-3"><label class="form-label text-muted small fw-bold text-uppercase">播放器配置下载</label><div class="input-group"><input type="text" class="form-control form-control-sm bg-dark text-white border-secondary" value="<?php echo htmlspecialchars($collect_player ?? ''); ?>" readonly><button class="btn btn-outline-secondary btn-sm" onclick="copyInput(this)">复制</button></div></div>
                            <div class="mb-0">
                                <label class="form-label text-muted small fw-bold text-uppercase">播放器代码 (js)</label>
                                <div class="api-box text-break" style="background:#111;padding:10px;border-radius:5px;font-family:monospace;font-size:12px;color:#0f0;">MacPlayer.Html = '&lt;iframe border="0" src="https://www.iwatch.vip/index.php?url=' + MacPlayer.PlayUrl + '" width="100%" height="100%" marginWidth="0" frameSpacing="0" marginHeight="0" frameBorder="0" scrolling="no" vspale="0" noResize&gt;&lt;/iframe&gt;';<br>MacPlayer.Show();</div>
                            </div>
                        </div>
                        <div class="tab-pane fade" id="tutorial-tab-pane">
                            <div class="accordion" id="tutorialAccordion">
                                <div class="accordion-item bg-transparent border border-secondary border-opacity-25 mb-3 rounded overflow-hidden">
                                    <h2 class="accordion-header"><button class="accordion-button bg-dark text-white shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMac">🍎 苹果CMS v10 绑定教程</button></h2>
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
    
    <div class="modal fade" id="pageModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content"><div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold" id="pageTitle">标题</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body text-secondary" id="pageContent" style="min-height:200px;line-height:1.8;white-space: pre-wrap;">内容...</div></div></div></div>
    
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
    
    <div class="modal fade" id="msgModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content border-secondary"><div class="modal-header border-secondary"><h5 class="modal-title text-white">私信给 <span id="msgToUser"></span></h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" id="msgToUid"><textarea id="msgContent" class="form-control bg-black text-white border-secondary" rows="3" placeholder="说点悄悄话..."></textarea></div><div class="modal-footer border-secondary"><button type="button" class="btn btn-primary w-100" onclick="sendMsg()">发送</button></div></div></div></div>

    <div class="modal fade" id="ageModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content text-center p-4"><div class="mb-3"><i class="bi bi-exclamation-triangle-fill age-warning-icon"></i></div><h3 class="fw-bold mb-3 text-danger">⚠️ 年龄确认</h3><p class="text-light mb-4">本网站包含成人内容，仅供年满18岁的成年人观看。<br>如果您未满18岁，请立即离开。</p><div class="d-grid gap-3"><button class="btn btn-danger btn-lg fw-bold" onclick="confirmAge()">我已年满18岁，进入观看</button><a href="https://www.google.com" class="btn btn-outline-secondary">未满18岁，离开</a></div></div></div></div>
    
    <div class="modal fade" id="siteNoticeModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content border-secondary"><div class="modal-header border-secondary bg-dark"><h5 class="modal-title text-warning fw-bold"><i class="bi bi-megaphone-fill"></i> 网站公告</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div><div class="modal-body bg-dark text-light" style="line-height: 1.8; font-size: 15px;"><?php echo nl2br(htmlspecialchars($site_notice)); ?></div><div class="modal-footer border-secondary bg-dark"><button type="button" class="btn btn-primary w-100" data-bs-dismiss="modal">我知道了</button></div></div></div></div>

    <?php if(!empty($ads['popup']['image'])): ?>
    <div class="modal fade" id="adPopupModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content p-0 border-0 bg-transparent"><div class="position-relative"><button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-2 z-3 bg-dark rounded-circle p-2 opacity-75" data-bs-dismiss="modal"></button><a href="<?php echo $ads['popup']['link']; ?>" target="_blank" rel="nofollow"><img src="<?php echo $ads['popup']['image']; ?>" class="w-100 rounded shadow-lg d-block"></a></div></div></div></div>
    <?php endif; ?>

    <!-- ★★★ 新增：视频会员购买弹窗 ★★★ -->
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

    <script src="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
    <script>
        function copyInput(btn) { var input = btn.previousElementSibling; input.select(); document.execCommand('copy'); var original = btn.innerText; btn.innerText = '已复制'; setTimeout(() => btn.innerText = original, 1000); }
        function scrollToTop() { window.scrollTo({ top: 0, behavior: 'smooth' }); }
        function scrollToBottom() { window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' }); }
        const pageContent = <?php echo json_encode($page_content); ?>;
        function showPage(title, key) { document.getElementById('pageTitle').innerText = title; document.getElementById('pageContent').innerText = pageContent[key] || '暂无内容，请联系管理员添加。'; new bootstrap.Modal(document.getElementById('pageModal')).show(); }
        
        function showWebToast(msg, type='success') {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = `toast-custom ${type}`;
            const icon = type === 'success' ? '<i class="bi bi-check-circle-fill text-success"></i>' : (type === 'secondary' ? '<i class="bi bi-info-circle-fill"></i>' : '<i class="bi bi-x-circle-fill text-danger"></i>');
            toast.innerHTML = `${icon} <span>${msg}</span>`;
            container.appendChild(toast);
            setTimeout(() => { toast.style.opacity = '0'; setTimeout(() => toast.remove(), 300); }, 3000);
        }
        function showToast(msg, type='primary') { showWebToast(msg, type==='primary'?'success':(type==='secondary'?'secondary':'error')); }

        // ★ Updated doLike logic to handle toggle state ★
        function doLike(vid) { 
            fetch('/action_ajax.php', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'action=like_video&vid=' + vid })
            .then(r => r.json())
            .then(res => { 
                if(res.code === 1) { 
                    document.getElementById('likeCount').innerText = res.new_count; 
                    const btn = document.getElementById('btnLike');
                    
                    // Check if action was 'liked' or 'unliked' (assuming API returns status, otherwise guess)
                    // If API returns 'status' => 'liked' / 'unliked'
                    if (res.status === 'liked' || res.msg.includes('成功')) {
                        btn.classList.add('liked');
                        showToast('👍 点赞成功！', 'success');
                    } else {
                        btn.classList.remove('liked');
                        showToast('👎 已取消点赞', 'secondary');
                    }
                } else { 
                    showToast(res.msg, 'secondary'); 
                } 
            }); 
        }

        function doFollow(uid) { var btn = document.getElementById('btnFollow'); var formData = new FormData(); formData.append('action', 'follow_user'); formData.append('to_uid', uid); fetch('/action_ajax.php', { method: 'POST', body: formData }).then(r => r.json()).then(res => { if(res.code===1) { showToast(res.msg, 'success'); if(res.status === 'followed') { btn.classList.add('following'); btn.innerText = '已关注'; } else { btn.classList.remove('following'); btn.innerText = '关注'; } } else { showToast(res.msg, 'danger'); } }); }
        
        function postComment(vid, pid=0, replyUid=0, isCommunity=false) {
            var inputId = pid === 0 ? 'commentInput' : 'reply-input-' + pid;
            var input = document.getElementById(inputId);
            var val = input.value;
            if(!val) return showToast('写点什么吧...', 'warning');
            
            var fd = new FormData(); 
            fd.append('action', 'post_comment'); 
            fd.append('vid', vid); 
            fd.append('content', val); 
            fd.append('pid', pid); 
            fd.append('reply_uid', replyUid);

            fetch('/action_ajax.php', { method: 'POST', body: fd }).then(r => r.json()).then(res => {
                if(res.code === 1) { 
                    showToast('评论发布成功！', 'success');
                    input.value = ''; 
                    
                    const d = res.data;
                    const isReply = pid > 0;
                    
                    if (!isReply) {
                        const html = `
                        <div class="comment-item" id="comment-${d.id}" style="animation: slideIn 0.3s ease-out;">
                            <div class="d-flex gap-3 w-100">
                                <a href="profile.php?u=${d.user_id}" class="comment-user-link">
                                    <img src="${d.avatar}" class="rounded-circle" style="width:40px;height:40px;object-fit:cover;">
                                </a>
                                <div class="comment-content">
                                    <div class="comment-user">${d.username}</div>
                                    <div class="comment-text">${d.content}</div>
                                    <div class="d-flex gap-3 align-items-center mt-1">
                                        <span class="comment-time">刚刚</span>
                                        <a href="javascript:;" class="text-muted small text-decoration-none" onclick="toggleReply(${d.id})">回复</a>
                                    </div>
                                    <div class="reply-box" id="reply-box-${d.id}" style="display:none">
                                        <input type="text" id="reply-input-${d.id}" class="reply-input" placeholder="回复 @${d.username}...">
                                        <div class="reply-actions">
                                            <button class="btn-cancel" onclick="toggleReply(${d.id})">取消</button>
                                            <button class="btn-send" onclick="postComment(${vid}, ${d.id}, ${d.user_id}, ${isCommunity})">回复</button>
                                        </div>
                                    </div>
                                    <div class="sub-comments" id="sub-comments-${d.id}"></div>
                                </div>
                            </div>
                        </div>`;
                        document.getElementById('commentList').insertAdjacentHTML('afterbegin', html);
                        document.getElementById(`comment-${d.id}`).scrollIntoView({ behavior: 'smooth', block: 'center' });
                    } else {
                        const subHtml = `
                        <div class="sub-item" style="animation: slideIn 0.3s ease-out;">
                            <a href="profile.php?u=${d.user_id}" class="comment-user-link">
                                <img src="${d.avatar}" class="sub-avatar">
                            </a>
                            <div>
                                <div class="comment-user" style="font-size:12px">${d.username} <span class="text-muted fw-normal">回复</span> </div>
                                <div class="comment-text text-white-50" style="font-size:13px">${d.content}</div>
                            </div>
                        </div>`;
                        
                        let subBox = document.getElementById('sub-comments-' + pid);
                        if (!subBox) {
                            const parent = document.querySelector(`#comment-${pid} .comment-content`);
                            if(parent) parent.insertAdjacentHTML('beforeend', `<div class="sub-comments" id="sub-comments-${pid}"></div>`);
                            subBox = document.getElementById('sub-comments-' + pid);
                        }
                        if(subBox) subBox.insertAdjacentHTML('beforeend', subHtml);
                        toggleReply(pid); 
                    }
                    
                    const countEl = document.getElementById('commentCountDisplay');
                    if(countEl) countEl.innerText = parseInt(countEl.innerText) + 1;
                    
                } else { showToast(res.msg, 'danger'); } 
            });
        }
        
        function toggleReply(cid) { var box = document.getElementById('reply-box-' + cid); var input = document.getElementById('reply-input-' + cid); if (box.style.display === 'block') { box.style.display = 'none'; } else { document.querySelectorAll('.reply-box').forEach(el => el.style.display = 'none'); box.style.display = 'block'; setTimeout(() => input.focus(), 100); } }
        function showAuthModal() { new bootstrap.Modal(document.getElementById('authModal')).show(); }
        function showMsgModal(uid, name) { document.getElementById('msgToUid').value = uid; document.getElementById('msgToUser').innerText = name; new bootstrap.Modal(document.getElementById('msgModal')).show(); }
        function sendMsg() { var to=document.getElementById('msgToUid').value, txt=document.getElementById('msgContent').value; if(!txt) return alert('内容为空'); var fd=new FormData(); fd.append('action','send_msg'); fd.append('to_uid',to); fd.append('content',txt); fetch('/action_ajax.php',{method:'POST',body:fd}).then(r=>r.json()).then(res=>{ alert(res.msg); if(res.code===1)bootstrap.Modal.getInstance(document.getElementById('msgModal')).hide(); }); }
        function shareMenu() { var url = window.location.href; if (navigator.share) { navigator.share({title: "<?php echo $video['vod_name']; ?>", url: url}); } else { navigator.clipboard.writeText(url).then(() => showToast('链接已复制！', 'primary')); } }
        
        let isLoading = false, nextPage = 2, hasMore = true;
        const rightCol = document.getElementById('rightCol');
        const container = document.getElementById('recContainer');
        const spinner = document.getElementById('loadSpinner');
        rightCol.addEventListener('scroll', function() { if (!isLoading && hasMore && rightCol.scrollTop + rightCol.clientHeight >= rightCol.scrollHeight - 300) { loadMore(); } });
        
        function loadMore() {
            if (isLoading || !hasMore) return;
            isLoading = true; spinner.style.display = 'block';
            const formData = new FormData(); 
            formData.append('action', 'load_related'); 
            formData.append('vid', <?php echo $id; ?>); 
            formData.append('tid', <?php echo isset($video['type_id']) ? $video['type_id'] : 0; ?>); 
            formData.append('page', nextPage);
            
            fetch('/action_ajax.php', { method: 'POST', body: formData }).then(r => r.json()).then(res => {
                spinner.style.display = 'none';
                if (res.code === 1 && res.data.length > 0) {
                    res.data.forEach(item => {
                        const commParam = item.is_community ? '&type=community' : '';
                        const linkUrl = item.is_community ? `community/${item.id}.html` : `video/${item.id}.html`;
                        const html = `<a href="/${linkUrl}" class="rec-card"><div class="rec-thumb"><img src="${item.pic}" loading="lazy"><span class="rec-duration">${item.type}</span></div><div class="rec-info"><div class="rec-title">${item.title}</div><div class="rec-meta text-muted mt-1">${item.up}</div><div class="rec-meta">${item.views} views</div></div></a>`;
                        container.insertAdjacentHTML('beforeend', html);
                    });
                    nextPage++; isLoading = false;
                } else { hasMore = false; }
            }).catch(() => { isLoading = false; spinner.style.display = 'none'; });
        }
        
        // ★ Unified Auth Logic (Copied from Index) ★
        function switchAuth(type) { document.querySelectorAll('.auth-tab').forEach(el => el.classList.remove('active')); document.querySelectorAll('.auth-form').forEach(el => el.classList.remove('active')); if(type==='login'){ document.querySelectorAll('.auth-tab')[0].classList.add('active'); document.getElementById('loginForm').classList.add('active'); } else { document.querySelectorAll('.auth-tab')[1].classList.add('active'); document.getElementById('regForm').classList.add('active'); } }
        function sendRegEmailCode(btn) {
            const email = document.getElementById('regEmail').value;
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
                    if (action === 'register') { showWebToast(res.msg, 'success'); setTimeout(() => switchAuth('login'), 1000); } 
                    else { 
                        showWebToast(`🎉 登录成功！欢迎回来 ${res.username}`, 'success'); 
                        // ★★★ 修复：强制刷新并带上时间戳，防止浏览器读取缓存导致状态不更新 ★★★
                        setTimeout(() => { var u = new URL(window.location.href); u.searchParams.set('_t', Date.now()); window.location.href = u.toString(); }, 500); 
                    }
                } else { showWebToast(res.msg, 'error'); } 
            }).catch(e => { showWebToast("请求失败: " + e, 'error'); }); 
        }

        // ★★★ Feedback Logic (Auto Trigger) ★★★
        window.addEventListener('load', function() {
            setTimeout(function() {
                var perf = window.performance.timing;
                var loadTime = perf.loadEventEnd - perf.navigationStart;
                if (loadTime <= 0) loadTime = new Date().getTime() - perf.navigationStart;
                var display = document.getElementById('pageSpeedDisplay');
                var input = document.getElementById('pageSpeedInput');
                if(input) input.value = loadTime;
                if(display) {
                    if (loadTime < 800) { display.innerHTML = `<span class="speed-badge speed-fast">极快 ${loadTime}ms</span>`; } 
                    else if (loadTime < 2000) { display.innerHTML = `<span class="speed-badge" style="background:#fff3cd;color:#664d03">一般 ${loadTime}ms</span>`; } 
                    else { display.innerHTML = `<span class="speed-badge speed-slow">较慢 ${loadTime}ms</span>`; }
                }
            }, 0);
        });

        document.getElementById('feedbackForm').addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = this.querySelector('button');
            btn.disabled = true; btn.innerText = '提交中...';
            var fd = new FormData(this);
            
            // Security: Sanitize Content Input (Strip <script>, <iframe> etc) before sending
            let contentBox = document.getElementById('feedbackContent');
            let rawContent = contentBox.value;
            // Simple regex to strip HTML tags to prevent XSS in admin panel
            let safeContent = rawContent.replace(/<[^>]*>/g, '').replace(/javascript:/gi, '');
            fd.set('content', safeContent);

            fetch('/feedback_ajax.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    if(data.code === 1) {
                        alert(data.msg); 
                        localStorage.setItem('feedback_done', 'true'); 
                        var modal = bootstrap.Modal.getInstance(document.getElementById('feedbackModal'));
                        modal.hide();
                        this.reset();
                    } else {
                        alert(data.msg);
                    }
                })
                .catch(err => alert('网络错误'))
                .finally(() => { btn.disabled = false; btn.innerText = '提交反馈'; });
        });

        // ★★★ Modal Chain & Visit Counter ★★★
        document.addEventListener("DOMContentLoaded", function() {
            // Counter Logic
            var visitCount = parseInt(localStorage.getItem('detail_visit_count') || 0) + 1;
            localStorage.setItem('detail_visit_count', visitCount);

            // 1. Age Check
            if (!localStorage.getItem('is_adult_v3')) {
                var am = document.getElementById('ageModal');
                if(am) new bootstrap.Modal(am).show();
            } else {
                checkNoticeFlow();
            }

            // Chain Listener
            var noticeEl = document.getElementById('siteNoticeModal');
            if (noticeEl) {
                noticeEl.addEventListener('hidden.bs.modal', function () {
                    checkAdFlow();
                });
            }
            
            // Ad Modal Listener (to trigger feedback check after ad closes)
            var adEl = document.getElementById('adPopupModal');
            if (adEl) {
                adEl.addEventListener('hidden.bs.modal', function () {
                    checkFeedbackFlow();
                });
            }
        });

        function confirmAge() {
            localStorage.setItem('is_adult_v3', 'true'); 
            var ageModalEl = document.getElementById('ageModal');
            var modalInstance = bootstrap.Modal.getInstance(ageModalEl);
            if(modalInstance) modalInstance.hide();
            checkNoticeFlow();
        }

        // Step 2: Notice
        function checkNoticeFlow() {
            var noticeContent = <?php echo json_encode($site_notice); ?>;
            if(noticeContent && noticeContent.trim() !== "" && !sessionStorage.getItem('notice_seen')) {
                var nm = document.getElementById('siteNoticeModal');
                if(nm) {
                    new bootstrap.Modal(nm).show();
                    sessionStorage.setItem('notice_seen', 'true');
                } else {
                    checkAdFlow();
                }
            } else {
                checkAdFlow();
            }
        }

        // Step 3: Ad
        function checkAdFlow() {
            var hasAd = <?php echo !empty($ads['popup']['image']) ? 'true' : 'false'; ?>;
            if(hasAd && !sessionStorage.getItem('ad_seen')) {
                var am = document.getElementById('adPopupModal');
                if(am) {
                    new bootstrap.Modal(am).show();
                    sessionStorage.setItem('ad_seen', 'true');
                } else {
                    checkFeedbackFlow();
                }
            } else {
                checkFeedbackFlow();
            }
        }

        // Step 4: Feedback (Auto Trigger on 5th visit)
        function checkFeedbackFlow() {
            var count = parseInt(localStorage.getItem('detail_visit_count') || 0);
            var hasFeedback = localStorage.getItem('feedback_done');
            
            // Trigger ONLY on the 5th visit if never submitted
            if (count === 5 && !hasFeedback) {
                var fm = document.getElementById('feedbackModal');
                if(fm) new bootstrap.Modal(fm).show();
            }
        }

        // ★★★ 视频会员购买逻辑 (修复：补全缺失的函数) ★★★
        function openVideoVipModal() {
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
            
            // 发起支付请求 (指定 product=video)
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

        // ★★★ 新增：支付返回自动查单逻辑 (解决支付后不显示VIP的问题) ★★★
        function checkOrder() {
            showToast('正在确认支付结果...', 'info');
            fetch('/live_ajax.php', { 
                method: 'POST', 
                headers: {'Content-Type':'application/x-www-form-urlencoded'}, 
                body: 'action=check_pay' 
            })
            .then(r => r.json())
            .then(res => {
                if(res.code === 1) {
                    showToast('🎉 ' + res.msg, 'success');
                    // 权益到账，2秒后刷新页面
                    setTimeout(() => { var u = new URL(window.location.href); u.searchParams.set('_t', Date.now()); window.location.href = u.toString(); }, 500);
                } else {
                    // 如果还没到账，可能是回调延迟，不提示错误，静默处理
                    console.log('查单结果:', res.msg);
                }
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            // 如果URL里包含支付回调参数，说明是从支付页面跳回来的
            if (urlParams.has('out_trade_no') || urlParams.has('trade_status')) {
                checkOrder();
            }
        });

        // ★★★ 新增：试看倒计时逻辑 ★★★
        <?php if ($allow_watch && !$is_vip && $preview_time > 0): ?>
        document.addEventListener('DOMContentLoaded', function() {
            console.log('试看模式开启：<?php echo $preview_time; ?>秒');
            setTimeout(function() {
                var iframe = document.querySelector('.player-iframe');
                if(iframe) iframe.remove(); // 移除iframe停止播放
                var paywall = document.getElementById('previewPaywall');
                if(paywall) {
                    paywall.style.display = 'flex'; // 显示遮罩
                    paywall.classList.add('animate__animated', 'animate__fadeIn');
                }
            }, <?php echo $preview_time * 1000; ?>);
        });
        <?php endif; ?>
    </script>
    <script type="text/javascript" src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>
</body>
</html>