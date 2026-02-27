<?php
// news.php - V350.81 (Visuals: News Card Bubble & Breathing Effects)
// 伪静态规则: rewrite ^/news/([0-9]+)\.html$ /news_detail.php?id=$1 last;

session_start();
if (substr_count($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip')) ob_start("ob_gzhandler"); else ob_start();
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

// Config
$site_domain = $sys_conf['site_domain'] ?? 'https://' . $_SERVER['HTTP_HOST'];
$site_title = $sys_conf['seo_title'] ?: '988资源';

// --- 广告获取逻辑 (保持后台同步) ---
$ad_top = null;
if (!empty($sys_conf['ad_top_img'])) {
    $ad_top = ['pic' => $sys_conf['ad_top_img'], 'url' => $sys_conf['ad_top_link'] ?? '#'];
}
$ad_sidebar = null;
if (!empty($sys_conf['ad_right_img'])) {
    $ad_sidebar = ['pic' => $sys_conf['ad_right_img'], 'url' => $sys_conf['ad_right_link'] ?? '#'];
}
$ad_feed = null;
if (!empty($sys_conf['ad_mobile_feed_img'])) {
    $ad_feed = ['pic' => $sys_conf['ad_mobile_feed_img'], 'url' => $sys_conf['ad_mobile_feed_link'] ?? '#'];
}

// 1. 获取参数
$tid = isset($_GET['t']) ? intval($_GET['t']) : 0;
$page = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;

// 2. 获取分类
$news_types = $db->query("SELECT * FROM news_types ORDER BY sort ASC, id ASC");
$types_arr = [];
if($news_types) { while($t = $news_types->fetch_assoc()) $types_arr[] = $t; }

// 3. 构建查询
$where = "WHERE 1=1";
if ($tid > 0) { $where .= " AND type_id = $tid"; }

// 4. 分页
$limit = 10; 
$offset = ($page - 1) * $limit;

// 5. 数据查询
$list = $db->query("SELECT * FROM news $where ORDER BY id DESC LIMIT $offset, $limit");
$total_res = $db->query("SELECT count(*) c FROM news $where")->fetch_assoc();
$total = $total_res ? $total_res['c'] : 0;
$total_pages = ceil($total / $limit);

// 6. SEO & Meta
$current_type_name = '最新资讯';
foreach($types_arr as $t) { if($t['id'] == $tid) { $current_type_name = $t['name']; break; } }

// Canonical
if ($tid > 0) $canonical_url = $site_domain . "/news/type-{$tid}" . ($page > 1 ? "-{$page}" : "") . ".html";
elseif ($page > 1) $canonical_url = $site_domain . "/news/page-{$page}.html";
else $canonical_url = $site_domain . "/news/";
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $current_type_name; ?> - <?php echo $site_title; ?></title>
    <meta name="description" content="<?php echo $current_type_name; ?>...">
    <link rel="canonical" href="<?php echo $canonical_url; ?>" />
    <link rel="icon" href="/favicon.png" type="image/png">
    <script>var url_1736="https://api.zzfxfz.com";var token_1736="c60fa758629b02ace8864e171936c5ab735a919f4bf87564f45bb42129fb25ad";var cltj_1736=document.createElement("script");cltj_1736.src=url_1736+"/tj/tongjiv3.js?v=3.03";var s_1736=document.getElementsByTagName("script")[0];s_1736.parentNode.insertBefore(cltj_1736,s_1736);</script>
    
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

    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    
    <style>
        :root { --primary-color: #d900ff; --glass-bg: rgba(30, 30, 40, 0.7); }
        
        /* 1. 全局呼吸背景 */
        body { 
            background: linear-gradient(-45deg, #050505, #1a0b2e, #0f172a, #000000);
            background-size: 600% 600%; 
            animation: deepBreath 12s ease infinite;
            color: #e2e8f0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
            padding-top: 70px; min-height: 100vh;
        }
        @keyframes deepBreath { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }

        .navbar-custom { background: rgba(10, 10, 15, 0.95); backdrop-filter: blur(10px); border-bottom: 1px solid rgba(255,255,255,0.05); }
        .brand-logo { font-weight: 900; font-size: 1.5rem; text-decoration: none; }
        
        /* 2. 话题框气泡 (Cat Nav) */
        .cat-nav-wrapper { 
            overflow-x: auto; white-space: nowrap; margin-bottom: 25px; padding: 15px; 
            background: rgba(255, 255, 255, 0.03); border: 1px solid rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(10px); border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.2);
        }
        .cat-nav-wrapper::-webkit-scrollbar { display: none; } 
        
        .nav-pills .nav-link { 
            color: #aaa; border-radius: 25px; padding: 8px 20px; margin-right: 10px; 
            background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.05); 
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275); font-size: 14px; font-weight: 500;
        }
        .nav-pills .nav-link:not(.active):hover { background: rgba(255,255,255,0.15); color: #fff; transform: translateY(-2px); }
        .nav-pills .nav-link.active { 
            background: linear-gradient(135deg, #d900ff, #6600ff); color: #fff; border: 1px solid rgba(255,255,255,0.2);
            box-shadow: 0 4px 15px rgba(102, 0, 255, 0.4); animation: breathe-glow 3s infinite ease-in-out;
        }
        @keyframes breathe-glow {
            0% { box-shadow: 0 0 0 0 rgba(217, 0, 255, 0.4); transform: scale(1); }
            50% { box-shadow: 0 0 15px 2px rgba(217, 0, 255, 0.2); transform: scale(1.05); }
            100% { box-shadow: 0 0 0 0 rgba(217, 0, 255, 0.4); transform: scale(1); }
        }

        /* === 3. 核心修改：News Card 泡泡+呼吸感 === */
        
        /* 定义卡片悬停时的呼吸浮动动画 */
        @keyframes card-float-breath {
            0% { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(102, 0, 255, 0.15); border-color: rgba(217, 0, 255, 0.3); }
            50% { transform: translateY(-8px); box-shadow: 0 15px 35px rgba(217, 0, 255, 0.25); border-color: rgba(217, 0, 255, 0.5); }
            100% { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(102, 0, 255, 0.15); border-color: rgba(217, 0, 255, 0.3); }
        }

        .news-card { 
            /* 泡泡感基础属性 */
            background: rgba(40, 40, 50, 0.4); /* 增加通透度 */
            backdrop-filter: blur(12px);       /* 磨砂玻璃效果 */
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.08); /* 柔和白边 */
            border-radius: 16px;               /* 圆润边角 */
            overflow: hidden; 
            margin-bottom: 20px; 
            display: flex; 
            transition: all 0.4s cubic-bezier(0.25, 0.8, 0.25, 1); /* 丝滑过渡 */
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        /* 鼠标悬停时的效果 */
        .news-card:hover { 
            background: rgba(50, 50, 60, 0.5); /* 悬停稍微变亮 */
            animation: card-float-breath 3s infinite ease-in-out; /* 触发呼吸动画 */
            z-index: 10; /* 浮起 */
        }

        .news-thumb { width: 30%; min-width: 120px; max-width: 260px; position: relative; overflow: hidden; }
        .news-thumb img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.6s ease; }
        .news-card:hover .news-thumb img { transform: scale(1.08); /* 图片轻微放大 */ }
        
        .news-body { padding: 20px; flex: 1; display: flex; flex-direction: column; justify-content: center; }
        .news-title { 
            font-size: 1.25rem; font-weight: bold; color: #fff; text-decoration: none; 
            display: block; margin-bottom: 10px; transition: 0.3s; 
            text-shadow: 0 2px 4px rgba(0,0,0,0.3);
        }
        .news-card:hover .news-title { color: #d900ff; text-shadow: 0 0 10px rgba(217, 0, 255, 0.3); } /* 标题发光 */
        
        .news-desc { color: #999; font-size: 0.9rem; margin-bottom: 15px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.6; }
        .news-meta { font-size: 0.85rem; color: #666; display: flex; gap: 15px; }

        /* 侧边栏视频 */
        .video-card { display: block; margin-bottom: 20px; border-radius: 12px; overflow: hidden; position: relative; height: 160px; transition: transform 0.3s; }
        .video-card:hover { transform: translateY(-3px); box-shadow: 0 5px 15px rgba(217, 0, 255, 0.2); } /* 侧边栏也加一点点呼吸 */
        .card-cover { width: 100%; height: 100%; object-fit: cover; }
        .card-info { position: absolute; bottom: 0; left: 0; width: 100%; padding: 10px; background: linear-gradient(to top, rgba(0,0,0,0.9), transparent); }
        .card-title { color: #fff; font-size: 13px; font-weight: bold; }

        /* 广告位样式 (防变形) */
        .ad-box { display: block; border-radius: 8px; overflow: hidden; margin-bottom: 20px; position: relative; background: #222; transition: transform 0.3s; }
        .ad-box:hover { transform: scale(1.02); }
        .ad-box img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .ad-label { position: absolute; bottom: 0; right: 0; background: rgba(0,0,0,0.6); color: #fff; font-size: 10px; padding: 2px 6px; border-top-left-radius: 4px; }
        
        .ad-top { height: 120px; } 
        @media (min-width: 992px) { .ad-top { height: 160px; } }
        .ad-side { height: 250px; }
        .ad-feed { height: 180px; }
        
        /* 移动端适配 */
        @media (max-width: 768px) {
            .news-card { flex-direction: column; }
            .news-thumb { width: 100%; max-width: none; height: 180px; }
            .news-body { padding: 15px; }
            .news-title { font-size: 1.1rem; }
        }
        .page-link { background: rgba(255,255,255,0.05); border-color: rgba(255,255,255,0.1); color: #ccc; }
        .page-item.active .page-link { background: linear-gradient(135deg, #d900ff, #6600ff); border: none; color: #fff; box-shadow: 0 0 10px rgba(102,0,255,0.4); }
    </style>
</head>
<body>
    <nav class="navbar navbar-custom fixed-top px-3">
        <div class="container">
            <a href="/news/" class="brand-logo"><span class="text-white">988</span><span style="color:#d900ff">资讯</span></a>
            <a href="/" class="btn btn-sm btn-outline-light rounded-pill">返回首页</a>
        </div>
    </nav>

    <div class="container py-4">
        
        <?php if($ad_top): ?>
        <a href="<?php echo $ad_top['url']; ?>" target="_blank" class="ad-box ad-top animate__animated animate__fadeInDown">
            <img src="<?php echo $ad_top['pic']; ?>" alt="Top AD">
            <span class="ad-label">广告</span>
        </a>
        <?php endif; ?>

        <div class="cat-nav-wrapper">
            <ul class="nav nav-pills flex-nowrap">
                <li class="nav-item"><a class="nav-link <?php echo $tid==0 ? 'active' : ''; ?>" href="/news/">全部</a></li>
                <?php foreach($types_arr as $t): ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo $tid==$t['id'] ? 'active' : ''; ?>" href="/news/type-<?php echo $t['id']; ?>.html">
                        <?php echo htmlspecialchars($t['name']); ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="row">
            <div class="col-lg-9">
                <h4 class="mb-4 text-white border-start border-4 border-primary ps-3 animate__animated animate__fadeInLeft">
                    <?php echo $current_type_name; ?> <small class="fs-6 text-muted">共 <?php echo $total; ?> 篇</small>
                </h4>

                <?php 
                $counter = 0;
                if($list && $list->num_rows > 0): while($row = $list->fetch_assoc()): 
                    $counter++;
                    $desc = mb_substr(strip_tags($row['content']), 0, 100) . '...';
                ?>
                
                <div class="news-card animate__animated animate__fadeInUp">
                    <?php if($row['cover']): ?>
                    <div class="news-thumb"><img src="<?php echo $row['cover']; ?>" loading="lazy"></div>
                    <?php endif; ?>
                    <div class="news-body">
                        <a href="/news/<?php echo $row['id']; ?>.html" class="news-title"><?php echo htmlspecialchars($row['title']); ?></a>
                        <div class="news-desc"><?php echo $desc; ?></div>
                        <div class="news-meta">
                            <span><i class="bi bi-clock"></i> <?php echo date('m-d', strtotime($row['created_at'])); ?></span>
                            <span><i class="bi bi-eye"></i> <?php echo $row['views']; ?></span>
                        </div>
                    </div>
                </div>

                <?php if($ad_feed && $counter % 3 == 0): ?>
                <a href="<?php echo $ad_feed['url']; ?>" target="_blank" class="ad-box ad-feed d-block d-lg-none animate__animated animate__fadeIn">
                    <img src="<?php echo $ad_feed['pic']; ?>" alt="Feed AD">
                    <span class="ad-label">推荐</span>
                </a>
                <?php endif; ?>

                <?php endwhile; else: ?>
                    <div class="text-center py-5 text-muted animate__animated animate__pulse">
                        <i class="bi bi-inbox fs-1 d-block mb-3"></i>
                        暂无内容
                    </div>
                <?php endif; ?>

                <?php if($total_pages > 1): ?>
                <nav class="mt-4"><ul class="pagination justify-content-center">
                    <?php if($page > 1): ?>
                    <li class="page-item"><a class="page-link" href="<?php echo $tid>0 ? "/news/type-{$tid}-".($page-1).".html" : "/news/page-".($page-1).".html"; ?>">上一页</a></li>
                    <?php endif; ?>
                    <li class="page-item active"><span class="page-link"><?php echo $page; ?></span></li>
                    <?php if($page < $total_pages): ?>
                    <li class="page-item"><a class="page-link" href="<?php echo $tid>0 ? "/news/type-{$tid}-".($page+1).".html" : "/news/page-".($page+1).".html"; ?>">下一页</a></li>
                    <?php endif; ?>
                </ul></nav>
                <?php endif; ?>
            </div>
            
            <div class="col-lg-3 d-none d-lg-block">
                
                <?php if($ad_sidebar): ?>
                <div class="mb-4 animate__animated animate__fadeInRight">
                    <a href="<?php echo $ad_sidebar['url']; ?>" target="_blank" class="ad-box ad-side">
                        <img src="<?php echo $ad_sidebar['pic']; ?>" alt="Sidebar AD">
                        <span class="ad-label">AD</span>
                    </a>
                </div>
                <?php endif; ?>

                <div class="card bg-dark border-secondary mb-4 animate__animated animate__fadeInRight" style="animation-delay: 0.2s;">
                    <div class="card-header border-secondary fw-bold text-white"><i class="bi bi-play-circle text-primary"></i> 热门视频</div>
                    <div class="card-body p-3">
                        <?php 
                        $hot_vids = $db->query("SELECT id, vod_name, vod_pic, vod_hits FROM videos ORDER BY vod_hits DESC LIMIT 4");
                        if($hot_vids) while($hv = $hot_vids->fetch_assoc()): 
                        ?>
                        <a href="/video/<?php echo $hv['id']; ?>.html" class="video-card">
                            <img src="<?php echo $hv['vod_pic']; ?>" class="card-cover" loading="lazy">
                            <div class="card-info"><div class="card-title"><?php echo htmlspecialchars($hv['vod_name']); ?></div></div>
                        </a>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>