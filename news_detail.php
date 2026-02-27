<?php
// news_detail.php - V350.78 (Visuals: Breathing BG + Floating Video Button)
// 伪静态规则: rewrite ^/news/([0-9]+)\.html$ /news_detail.php?id=$1 last;

session_start();
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

$id = intval($_GET['id'] ?? 0);
if ($id == 0) die("Invalid ID");

// --- 广告逻辑 (与 index.php 保持一致，对接后台) ---
$ad_top = null;
if (!empty($sys_conf['ad_top_img'])) {
    $ad_top = ['pic' => $sys_conf['ad_top_img'], 'url' => $sys_conf['ad_top_link'] ?? '#'];
}
$ad_sidebar = null;
if (!empty($sys_conf['ad_right_img'])) {
    $ad_sidebar = ['pic' => $sys_conf['ad_right_img'], 'url' => $sys_conf['ad_right_link'] ?? '#'];
}
$ad_content = null;
if (!empty($sys_conf['ad_content_bottom_img'])) {
    $ad_content = ['pic' => $sys_conf['ad_content_bottom_img'], 'url' => $sys_conf['ad_content_bottom_link'] ?? '#'];
}

// --- 数据查询 ---
$res = $db->query("SELECT * FROM news WHERE id = $id");
if (!$res || $res->num_rows == 0) die("Article not found");
$news = $res->fetch_assoc();
$db->query("UPDATE news SET views = views + 1 WHERE id = $id");

// SEO
$site_name = $sys_conf['seo_title'] ?: '988资源';
$seo_desc = mb_substr(strip_tags($news['content']), 0, 150) . '...';
$seo_title = htmlspecialchars($news['title']) . ' - 资讯中心';

// 相关文章
$related_news = $db->query("SELECT id, title, created_at FROM news WHERE id != $id ORDER BY id DESC LIMIT 5");

// 视频匹配逻辑
$video_section_title = "相关视频"; 
$keywords_arr = [];
if (!empty($news['keywords'])) {
    $keywords_arr = explode(',', str_replace('，', ',', $news['keywords'])); 
} else {
    $keywords_arr[] = mb_substr($news['title'], 0, 4);
}
$like_clauses = [];
foreach ($keywords_arr as $k) {
    $k = trim($k);
    if (!empty($k)) {
        $safe_k = $db->real_escape_string($k);
        $like_clauses[] = "vod_name LIKE '%$safe_k%'";
    }
}
$found_related = false;
if (!empty($like_clauses)) {
    $where_sql = implode(' OR ', $like_clauses);
    $hot_videos = $db->query("SELECT id, vod_name, vod_pic, vod_hits, vod_time FROM videos WHERE ($where_sql) ORDER BY vod_hits DESC LIMIT 5");
    if ($hot_videos && $hot_videos->num_rows > 0) $found_related = true;
}
if (!$found_related) {
    $video_section_title = "热门视频";
    $hot_videos = $db->query("SELECT id, vod_name, vod_pic, vod_hits, vod_time FROM videos ORDER BY vod_hits DESC LIMIT 5");
}

$comments = $db->query("SELECT c.*, u.username, u.avatar FROM news_comments c LEFT JOIN users u ON c.user_id = u.id WHERE c.news_id = $id ORDER BY c.id DESC");
$is_logged_in = isset($_SESSION['uid']) ? 1 : 0;
$user_avatar = isset($_SESSION['user_avatar']) ? $_SESSION['user_avatar'] : 'assets/img/default-avatar.png';
?>
<?php
// --- 生成 Schema.org NewsArticle 数据 ---
$schema_date = date('c', strtotime($news['created_at']));
$schema_img = [];
if (!empty($news['cover'])) {
    $schema_img[] = strpos($news['cover'], 'http') === 0 ? $news['cover'] : $my_domain . '/' . ltrim($news['cover'], '/');
}
$schema_json = [
    "@context" => "https://schema.org",
    "@type" => "NewsArticle",
    "headline" => $news['title'],
    "image" => $schema_img,
    "datePublished" => $schema_date,
    "dateModified" => $schema_date,
    "author" => [["@type" => "Person", "name" => "官方编辑", "url" => $my_domain]]
];
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title><?php echo $seo_title; ?></title>
    <meta name="keywords" content="<?php echo htmlspecialchars($news['keywords'] ?? ''); ?>"> <meta name="description" content="<?php echo $seo_desc; ?>">
    <meta property="og:title" content="<?php echo htmlspecialchars($news['title']); ?>">
    <meta property="og:type" content="article">
    <script type="application/ld+json"><?php echo json_encode($schema_json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
    <!-- Matomo -->
<script>
  var _paq = window._paq = window._paq || [];
  /* tracker methods like "setCustomDimension" should be called before "trackPageView" */
  _paq.push(['trackPageView']);
  _paq.push(['enableLinkTracking']);
  (function() {
    var u="//analytics.saobi5.com/";
    _paq.push(['setTrackerUrl', u+'matomo.php']);
    _paq.push(['setSiteId', '3']);
    var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
    g.async=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);
  })();
</script>
<!-- End Matomo Code -->
<script>var url_1736="https://api.zzfxfz.com";var token_1736="c60fa758629b02ace8864e171936c5ab735a919f4bf87564f45bb42129fb25ad";var cltj_1736=document.createElement("script");cltj_1736.src=url_1736+"/tj/tongjiv3.js?v=3.03";var s_1736=document.getElementsByTagName("script")[0];s_1736.parentNode.insertBefore(cltj_1736,s_1736);</script>
    
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <link rel="icon" href="/favicon.png" type="image/png">
    
    <style>
        :root { --primary-color: #d900ff; --glass-bg: rgba(30, 30, 40, 0.85); --glass-border: rgba(255, 255, 255, 0.08); }
        
        /* === [修改] 启用呼吸感动态背景 === */
        body { 
            background: linear-gradient(-45deg, #050505, #1a0b2e, #0f172a, #000000);
            background-size: 600% 600%; 
            animation: deepBreath 12s ease infinite;
            color: #e2e8f0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
            padding-top: 80px; min-height: 100vh; overflow-x: hidden;
        }
        @keyframes deepBreath { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
        
        /* === [新增] 悬浮视频按钮样式 === */
        .float-video-btn {
            position: fixed; bottom: 80px; right: 20px;
            width: 50px; height: 50px;
            background: linear-gradient(135deg, #d900ff, #6600ff);
            color: #fff; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            box-shadow: 0 5px 20px rgba(102, 0, 255, 0.4);
            z-index: 999; text-decoration: none; font-size: 24px;
            transition: transform 0.3s;
            animation: pulse-btn 2s infinite;
        }
        .float-video-btn:hover { transform: scale(1.1); color: #fff; }
        @keyframes pulse-btn { 0% { box-shadow: 0 0 0 0 rgba(217, 0, 255, 0.7); } 70% { box-shadow: 0 0 0 10px rgba(217, 0, 255, 0); } 100% { box-shadow: 0 0 0 0 rgba(217, 0, 255, 0); } }
        /* ================================ */

        a { text-decoration: none; color: inherit; transition: 0.3s; }
        
        .navbar-custom { 
            position: fixed; top: 0; left: 0; right: 0; z-index: 9999; 
            background: rgba(10, 10, 15, 0.85); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--glass-border); box-shadow: 0 4px 20px rgba(0,0,0,0.4); padding: 12px 0;
            transition: all 0.3s ease;
        }
        .brand-logo { font-weight: 900; font-size: 1.5rem; letter-spacing: -1px; display: flex; align-items: center; gap: 5px; }
        .user-icon { width: 38px; height: 38px; border-radius: 50%; object-fit: cover; border: 2px solid var(--glass-border); cursor: pointer; transition: 0.3s; }
        .user-icon:hover { border-color: var(--primary-color); }

        .layout-grid { display: grid; grid-template-columns: 1fr 380px; gap: 40px; max-width: 1280px; margin: 0 auto; padding: 30px 20px; }
        
        .article-wrap { 
            background: var(--glass-bg); backdrop-filter: blur(10px); border-radius: 16px; 
            padding: 40px; border: 1px solid var(--glass-border); box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            animation: fadeInUp 0.8s ease-out;
        }
        .article-title { font-size: 2.2rem; font-weight: 800; line-height: 1.4; color: #fff; margin-bottom: 20px; text-shadow: 0 2px 10px rgba(0,0,0,0.5); }
        .article-meta { font-size: 14px; color: #888; border-bottom: 1px solid var(--glass-border); padding-bottom: 25px; margin-bottom: 35px; display: flex; flex-wrap: wrap; gap: 20px; }
        .article-meta span { display: flex; align-items: center; }
        .article-meta i { color: var(--primary-color); margin-right: 6px; }
        
        .article-body { font-size: 1.15rem; line-height: 1.9; color: #dcdcdc; word-break: break-all; }
        .article-body img { max-width: 100%; height: auto !important; border-radius: 12px; margin: 30px 0; display: block; box-shadow: 0 8px 30px rgba(0,0,0,0.4); }
        .article-body p { margin-bottom: 1.5rem; }

        /* 广告位样式 (防变形) */
        .ad-box { display: block; overflow: hidden; border-radius: 8px; margin-bottom: 25px; position: relative; background: #222; }
        .ad-box img { width: 100%; height: 100%; object-fit: cover; display: block; transition: opacity 0.3s; }
        .ad-box:hover img { opacity: 0.9; }
        .ad-label { position: absolute; bottom: 0; right: 0; background: rgba(0,0,0,0.6); color: #fff; font-size: 10px; padding: 2px 6px; border-top-left-radius: 4px; }
        .ad-top-full { height: 120px; margin-bottom: 0; }
        @media (min-width: 992px) { .ad-top-full { height: 160px; } }
        .ad-content-bottom { height: 160px; margin-top: 30px; }
        .ad-sidebar { height: 250px; }

        .action-bar { display: flex; justify-content: center; gap: 50px; margin: 60px 0; padding-top: 40px; border-top: 1px dashed var(--glass-border); }
        .circle-btn { width: 70px; height: 70px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 28px; margin: 0 auto 10px; background: rgba(255,255,255,0.03); border: 1px solid var(--glass-border); transition: all 0.3s; }
        .btn-like.active { background: #ff4757; color: #fff; animation: headShake 0.8s; border-color: #ff4757; }
        .small-text { font-size: 13px; color: #888; font-weight: 600; }

        .sidebar-box { background: var(--glass-bg); border-radius: 16px; padding: 25px; margin-bottom: 30px; border: 1px solid var(--glass-border); }
        .sidebar-title { font-size: 18px; font-weight: 800; border-left: 4px solid var(--primary-color); padding-left: 15px; margin-bottom: 25px; color: #fff; }
        
        .video-card { display: block; margin-bottom: 25px; text-decoration: none; border-radius: 14px; overflow: hidden; position: relative; background: #1a1a20; transition: all 0.3s ease; box-shadow: 0 5px 15px rgba(0,0,0,0.2); }
        @keyframes breathe { 0% { opacity: 0.9; transform: scale(1); } 50% { opacity: 1; transform: scale(1.02); } 100% { opacity: 0.9; transform: scale(1); } }
        .video-card:hover .card-cover { animation: breathe 4s infinite ease-in-out; }
        .card-cover { width: 100%; height: 220px; object-fit: cover; opacity: 0.9; transition: transform 0.5s; }
        .card-info { padding: 15px; background: linear-gradient(to top, rgba(0,0,0,0.95) 10%, transparent); position: absolute; bottom: 0; left: 0; width: 100%; }
        .card-title { font-size: 15px; font-weight: bold; color: #fff; margin-bottom: 6px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; text-shadow: 0 2px 4px rgba(0,0,0,0.8); line-height: 1.4; }
        .card-meta { font-size: 12px; color: rgba(255,255,255,0.8); display: flex; justify-content: space-between; align-items: center; }

        .rec-item { padding: 12px 0; border-bottom: 1px solid var(--glass-border); }
        .rec-item a { font-size: 15px; color: #ccc; display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .comment-area { background: rgba(0,0,0,0.2); border-radius: 12px; padding: 30px; margin-top: 50px; border: 1px solid var(--glass-border); }
        .cmt-input-group { position: relative; display: flex; gap: 10px; }
        .cmt-input-group input { background: rgba(255,255,255,0.05); border: 1px solid var(--glass-border); color: #fff; border-radius: 50px; padding: 12px 20px; flex: 1; }
        .cmt-input-group input:focus { background: rgba(255,255,255,0.1); border-color: var(--primary-color); box-shadow: none; }
        .cmt-btn { border-radius: 20px; padding: 0 25px; white-space: nowrap; font-weight: bold; }
        
        .cmt-item { display: flex; align-items: flex-start; gap: 15px; margin-bottom: 25px; border-bottom: 1px solid var(--glass-border); padding-bottom: 20px; }
        .cmt-avatar { width: 45px; height: 45px; border-radius: 50%; border: 2px solid var(--glass-border); flex-shrink: 0; }
        .cmt-body { flex: 1; min-width: 0; }
        .cmt-user { font-size: 14px; font-weight: bold; color: #fff; margin-bottom: 4px; display: flex; justify-content: space-between; }
        .cmt-text { font-size: 15px; color: #ccc; line-height: 1.6; word-wrap: break-word; }
        .cmt-meta { font-size: 12px; color: #666; margin-top: 8px; }
        .reply-btn { color: var(--primary-color); cursor: pointer; margin-left: 10px; font-size: 12px; }
        .reply-box { margin-top: 15px; display: none; }

        .modal-content { background: #1e1e2d; color: #fff; border: 1px solid var(--glass-border); border-radius: 16px; }
        .modal-header { border-bottom: 1px solid var(--glass-border); }
        .form-control-dark { background: rgba(0,0,0,0.3); border: 1px solid var(--glass-border); color: #fff; }
        .form-control-dark:focus { background: rgba(0,0,0,0.5); color: #fff; border-color: var(--primary-color); box-shadow: none; }
        .btn-code { color: var(--primary-color); border: 1px solid var(--glass-border); background: rgba(0,0,0,0.2); white-space: nowrap; }
        
        @media (max-width: 991px) {
            body { padding-top: 60px; }
            .navbar-custom { padding: 8px 0; }
            .brand-logo { font-size: 1.3rem; }
            .layout-grid { grid-template-columns: 100%; gap: 30px; padding: 15px; }
            .article-wrap { padding: 20px; border-radius: 12px; }
            .article-title { font-size: 1.6rem; line-height: 1.3; }
            .article-body { font-size: 1.05rem; }
            .action-bar { gap: 30px; margin: 40px 0; }
            .circle-btn { width: 50px; height: 50px; font-size: 20px; }
            .video-card { margin-bottom: 20px; border-radius: 12px; }
            .card-cover { height: 200px; } 
            .card-title { font-size: 14px; }
        }
    </style>
</head>
<body>
    <div class="modal fade" id="authModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow-lg">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="bi bi-person-circle"></i> 欢迎回家</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <ul class="nav nav-pills nav-fill mb-4 bg-dark rounded p-1" id="authTab" role="tablist">
                        <li class="nav-item" role="presentation"><button class="nav-link active rounded-pill" id="login-tab" data-bs-toggle="tab" data-bs-target="#login-panel" type="button">登录</button></li>
                        <li class="nav-item" role="presentation"><button class="nav-link rounded-pill" id="register-tab" data-bs-toggle="tab" data-bs-target="#register-panel" type="button">注册</button></li>
                    </ul>
                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="login-panel">
                            <form id="loginForm">
                                <input type="hidden" name="action" value="login">
                                <div class="mb-3 input-group"><span class="input-group-text bg-dark border-secondary text-light"><i class="bi bi-person"></i></span><input type="text" name="username" class="form-control form-control-dark py-2" placeholder="账号 / 邮箱" required></div>
                                <div class="mb-4 input-group"><span class="input-group-text bg-dark border-secondary text-light"><i class="bi bi-lock"></i></span><input type="password" name="password" class="form-control form-control-dark py-2" placeholder="密码" required></div>
                                <button type="button" onclick="submitAuth('loginForm')" class="btn btn-primary w-100 py-2 fw-bold rounded-pill">立即登录</button>
                            </form>
                        </div>
                        <div class="tab-pane fade" id="register-panel">
                            <form id="registerForm">
                                <input type="hidden" name="action" value="register">
                                <div class="mb-3"><input type="text" name="username" class="form-control form-control-dark py-2" placeholder="设置用户名" required></div>
                                <div class="mb-3"><input type="email" id="reg_email" name="email" class="form-control form-control-dark py-2" placeholder="输入邮箱地址" required></div>
                                <div class="mb-3 input-group"><input type="text" name="verify_code" class="form-control form-control-dark py-2" placeholder="邮箱验证码" required><button type="button" class="btn btn-code" id="btnSendCode" onclick="sendCode()">获取验证码</button></div>
                                <div class="mb-4"><input type="password" name="password" class="form-control form-control-dark py-2" placeholder="设置密码" required></div>
                                <button type="button" onclick="submitAuth('registerForm')" class="btn btn-success w-100 py-2 fw-bold rounded-pill">一键注册</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="position-fixed top-0 start-50 translate-middle-x p-3" style="z-index: 1100"><div id="liveToast" class="toast align-items-center text-white bg-primary border-0 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true"><div class="d-flex"><div class="toast-body fw-bold" id="toastMsg">提示</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div></div></div>

    <nav class="navbar navbar-custom fixed-top px-3">
        <div class="container-fluid d-flex justify-content-between align-items-center">
            <a href="/index.php" class="brand-logo"><span class="text-white">988</span><span style="color:#d900ff">资讯</span></a>
            <div class="d-flex align-items-center gap-3">
                <a href="/index.php" class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm d-none d-md-block">进入视频站</a>
                <?php if($is_logged_in): ?>
                    <img src="<?php echo $user_avatar; ?>" class="user-icon" onclick="alert('已登录')">
                <?php else: ?>
                    <div class="user-icon d-flex align-items-center justify-content-center bg-dark text-muted" onclick="new bootstrap.Modal(document.getElementById('authModal')).show()"><i class="bi bi-person-fill"></i></div>
                <?php endif; ?>
            </div>
        </div>
    </nav>
    
    <a href="/index.php" class="float-video-btn" title="观看视频">
        <i class="bi bi-play-fill"></i>
    </a>

    <?php if($ad_top): ?>
    <div class="container mt-4 animate__animated animate__fadeInDown">
        <a href="<?php echo $ad_top['url']; ?>" target="_blank" class="ad-box ad-top-full">
            <img src="<?php echo $ad_top['pic']; ?>" alt="Top AD">
            <span class="ad-label">广告</span>
        </a>
    </div>
    <?php endif; ?>

    <div class="layout-grid">
        <main>
            <article class="article-wrap">
                <nav aria-label="breadcrumb"><ol class="breadcrumb small text-muted mb-4"><li class="breadcrumb-item"><a href="/index.php">首页</a></li><li class="breadcrumb-item"><a href="/news.php">资讯</a></li><li class="breadcrumb-item active text-secondary" aria-current="page">正文</li></ol></nav>
                <h1 class="article-title"><?php echo htmlspecialchars($news['title']); ?></h1>
                <div class="article-meta"><span><i class="bi bi-clock"></i> <?php echo date('Y-m-d', strtotime($news['created_at'])); ?></span><span><i class="bi bi-eye"></i> <?php echo number_format($news['views']); ?></span><span><i class="bi bi-person-check-fill"></i> 官方编辑</span></div>
                
                <div class="article-body">
                    <?php 
                    $content_fixed = str_replace('href="index.php?', 'href="/index.php?', $news['content']);
                    $content_fixed = str_replace('href="news_detail.php?', 'href="/news_detail.php?', $content_fixed);
                    echo $content_fixed; 
                    ?>
                </div>

                <?php if($ad_content): ?>
                <a href="<?php echo $ad_content['url']; ?>" target="_blank" class="ad-box ad-content-bottom animate__animated animate__fadeInUp">
                    <img src="<?php echo $ad_content['pic']; ?>" alt="Content AD">
                    <span class="ad-label">推荐</span>
                </a>
                <?php endif; ?>

                <div class="action-bar">
                    <div class="text-center" onclick="checkLike(<?php echo $id; ?>)"><div class="circle-btn btn-like text-danger"><i class="bi bi-heart-fill"></i></div><div class="small-text" id="likeCount"><?php echo $news['likes']; ?> 喜欢</div></div>
                    <div class="text-center" onclick="doShare()"><div class="circle-btn btn-share text-success"><i class="bi bi-share-fill"></i></div><div class="small-text">分享</div></div>
                </div>

                <div class="comment-area">
                    <h5 class="text-white mb-4 d-flex align-items-center"><i class="bi bi-chat-dots-fill text-primary me-2"></i> 评论 (<?php echo $comments->num_rows; ?>)</h5>
                    <div class="cmt-input-group mb-4">
                        <input type="text" id="cmtInput" class="form-control" placeholder="发表您的独到见解..." onfocus="checkLoginPre()">
                        <button class="btn btn-primary cmt-btn" onclick="postComment(<?php echo $id; ?>)">发布</button>
                    </div>
                    <div id="commentList">
                        <?php while($cmt = $comments->fetch_assoc()): ?>
                        <div class="cmt-item animate__animated animate__fadeInUp">
                            <img src="<?php echo $cmt['avatar'] ?: 'assets/img/default-avatar.png'; ?>" class="cmt-avatar">
                            <div class="cmt-body">
                                <div class="cmt-user">
                                    <span><?php echo $cmt['username']; ?></span>
                                    <span class="reply-btn" onclick="toggleReply('<?php echo $cmt['id']; ?>', '<?php echo $cmt['username']; ?>')"><i class="bi bi-reply-fill"></i> 回复</span>
                                </div>
                                <div class="cmt-text"><?php echo htmlspecialchars($cmt['content']); ?></div>
                                <div class="cmt-meta"><span><?php echo date('m-d H:i', strtotime($cmt['created_at'])); ?></span></div>
                                <div id="reply-box-<?php echo $cmt['id']; ?>" class="reply-box">
                                    <div class="d-flex gap-2">
                                        <input type="text" id="reply-input-<?php echo $cmt['id']; ?>" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="回复 <?php echo $cmt['username']; ?>...">
                                        <button class="btn btn-sm btn-primary" onclick="submitReply('<?php echo $cmt['id']; ?>')">发送</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </article>
        </main>

        <aside>
            <?php if($ad_sidebar): ?>
            <div class="sidebar-box p-0 border-0" style="background:none;">
                <a href="<?php echo $ad_sidebar['url']; ?>" target="_blank" class="ad-box ad-sidebar mb-0">
                    <img src="<?php echo $ad_sidebar['pic']; ?>" alt="Sidebar AD">
                    <span class="ad-label">AD</span>
                </a>
            </div>
            <?php endif; ?>

            <div class="sidebar-box">
                <div class="sidebar-title"><i class="bi bi-fire text-danger"></i> <?php echo $video_section_title; ?></div>
                <?php while($hv = $hot_videos->fetch_assoc()): ?>
                <a href="/video/<?php echo $hv['id']; ?>.html" class="video-card">
                    <img src="<?php echo $hv['vod_pic']; ?>" class="card-cover" loading="lazy">
                    <div class="card-info">
                        <div class="card-title"><?php echo htmlspecialchars($hv['vod_name']); ?></div>
                        <div class="card-meta"><span><i class="bi bi-play-fill"></i> <?php echo number_format($hv['vod_hits']); ?></span><span><?php echo date('m-d', strtotime($hv['vod_time'])); ?></span></div>
                    </div>
                </a>
                <?php endwhile; ?>
            </div>
            <div class="sidebar-box">
                <div class="sidebar-title"><i class="bi bi-star text-warning"></i> 推荐阅读</div>
                <?php while($rn = $related_news->fetch_assoc()): ?>
                <div class="rec-item"><a href="/news/<?php echo $rn['id']; ?>.html"><?php echo htmlspecialchars($rn['title']); ?></a></div>
                <?php endwhile; ?>
            </div>
        </aside>
    </div>

    <script src="https://cdn.bootcdn.net/ajax/libs/jquery/3.6.4/jquery.min.js"></script>
    <script src="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
    <script>
        const isLoggedIn = <?php echo $is_logged_in; ?>;
        const authModal = new bootstrap.Modal(document.getElementById('authModal'));

        function showToast(msg, type='primary') {
            document.getElementById('toastMsg').innerText = msg;
            const toastEl = document.getElementById('liveToast');
            toastEl.className = `toast align-items-center text-white bg-${type} border-0 shadow-lg`;
            const toast = new bootstrap.Toast(toastEl);
            toast.show();
        }

        function sendCode() {
            const email = document.getElementById('reg_email').value;
            if(!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return showToast('请输入有效的邮箱地址', 'warning');
            const btn = document.getElementById('btnSendCode');
            btn.disabled = true; btn.innerText = '发送中...';
            const fd = new FormData(); fd.append('action', 'send_code'); fd.append('email', email);
            fetch('/auth_ajax.php', { method: 'POST', body: fd }).then(r => r.json()).then(res => {
                if(res.code === 1) {
                    showToast('✅ 验证码已发送', 'success');
                    let time = 60;
                    const timer = setInterval(() => { btn.innerText = `${time}s 后重试`; time--; if(time < 0) { clearInterval(timer); btn.disabled = false; btn.innerText = '获取验证码'; } }, 1000);
                } else { showToast(res.msg, 'danger'); btn.disabled = false; btn.innerText = '获取验证码'; }
            }).catch(err => { showToast('发送失败', 'danger'); btn.disabled = false; btn.innerText = '获取验证码'; });
        }

        function checkLoginPre() { if (!isLoggedIn) { document.getElementById('cmtInput').blur(); authModal.show(); return false; } return true; }
        function checkLike(nid) { if (!isLoggedIn) { authModal.show(); return; } doLike(nid); }
        function doLike(nid) {
            const btn = document.querySelector('.btn-like');
            if(btn.classList.contains('active')) return showToast('已赞过', 'warning');
            const fd = new FormData(); fd.append('action', 'like_news'); fd.append('nid', nid);
            fetch('action_ajax.php', { method: 'POST', body: fd }).then(r=>r.json()).then(res=>{
                if(res.code===1) { btn.classList.add('active'); document.getElementById('likeCount').innerText = res.new_count + ' 喜欢'; showToast('❤️ 点赞成功！', 'danger'); } else { showToast(res.msg, 'warning'); }
            });
        }
        function doShare() {
            const url = window.location.href;
            if(navigator.share) { navigator.share({title: document.title, url: url}); } else { navigator.clipboard.writeText(url).then(()=>showToast('🔗 链接已复制', 'success')); }
        }
        function postComment(nid) {
            if (!isLoggedIn) { authModal.show(); return; }
            const input = document.getElementById('cmtInput'); const val = input.value.trim();
            if(!val) return showToast('内容不能为空', 'warning');
            sendCommentData(nid, val, function(){ input.value = ''; });
        }
        function toggleReply(cid, username) {
            if (!isLoggedIn) { authModal.show(); return; }
            document.querySelectorAll('.reply-box').forEach(el => el.style.display = 'none');
            const box = document.getElementById('reply-box-' + cid);
            if (box.style.display === 'block') { box.style.display = 'none'; } else { box.style.display = 'block'; const input = document.getElementById('reply-input-' + cid); input.value = `回复 @${username} : `; input.focus(); }
        }
        function submitReply(cid) {
            const input = document.getElementById('reply-input-' + cid); const val = input.value.trim();
            if(!val) return showToast('回复内容不能为空', 'warning');
            const nid = <?php echo $id; ?>;
            sendCommentData(nid, val, function(){ input.value = ''; document.getElementById('reply-box-' + cid).style.display = 'none'; });
        }
        function sendCommentData(nid, content, callback) {
            const fd = new FormData(); fd.append('action', 'post_news_comment'); fd.append('nid', nid); fd.append('content', content);
            fetch('action_ajax.php', { method: 'POST', body: fd }).then(r=>r.json()).then(res=>{
                if(res.code===1) {
                    showToast('🎉 发布成功！', 'success'); if(callback) callback();
                    const d = res.data;
                    const html = `<div class="cmt-item animate__animated animate__fadeInUp"><img src="${d.avatar || 'assets/img/default-avatar.png'}" class="cmt-avatar"><div class="cmt-body"><div class="cmt-user">${d.username}</div><div class="cmt-text">${d.content}</div><div class="cmt-meta">刚刚</div></div></div>`;
                    document.getElementById('commentList').insertAdjacentHTML('afterbegin', html);
                } else { showToast(res.msg, 'danger'); }
            });
        }
        function submitAuth(formId) {
            const form = document.getElementById(formId); const fd = new FormData(form);
            fetch('auth_ajax.php', { method: 'POST', body: fd }).then(r => r.json()).then(res => {
                if(res.code === 1) { showToast('操作成功，即将刷新...', 'success'); setTimeout(() => location.reload(), 1000); } else { showToast(res.msg || '操作失败', 'danger'); }
            }).catch(err => { showToast('网络错误', 'danger'); });
        }
    </script>
</body>
</html>