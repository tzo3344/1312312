<?php
// sitemap.php - 动态生成最新 XML 地图 (包含视频 + 资讯)
header("Content-Type: application/xml; charset=utf-8");
require_once 'load_config.php';

// 基础配置
$site_domain = $sys_conf['site_domain'] ?? 'https://' . $_SERVER['HTTP_HOST'];
$site_domain = rtrim($site_domain, '/'); // 确保域名后面没有斜杠

// 输出 XML 头
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

// ==========================================
// 1. 首页 (权重 1.0)
// ==========================================
echo "  <url>\n";
echo "    <loc>" . htmlspecialchars($site_domain . '/') . "</loc>\n";
echo "    <changefreq>always</changefreq>\n";
echo "    <priority>1.0</priority>\n";
echo "  </url>\n";

// ==========================================
// 2. 资讯列表主页 (权重 0.9) [新增]
// ==========================================
echo "  <url>\n";
echo "    <loc>" . htmlspecialchars($site_domain . '/news.php') . "</loc>\n";
echo "    <changefreq>daily</changefreq>\n";
echo "    <priority>0.9</priority>\n";
echo "  </url>\n";

// ==========================================
// 3. 视频分类页 (权重 0.8)
// ==========================================
$types = $db->query("SELECT type_id FROM my_types");
if ($types) {
    while ($row = $types->fetch_assoc()) {
        $url = $site_domain . '/index.php?t=' . $row['type_id'];
        echo "  <url>\n";
        echo "    <loc>" . htmlspecialchars($url) . "</loc>\n";
        echo "    <changefreq>daily</changefreq>\n";
        echo "    <priority>0.8</priority>\n";
        echo "  </url>\n";
    }
}

// ==========================================
// 4. 资讯详情页 (权重 0.7) [新增核心逻辑]
// 读取最新的 1000 篇资讯
// ==========================================
// 先判断表是否存在，防止报错
$check_news = $db->query("SHOW TABLES LIKE 'news'");
if ($check_news && $check_news->num_rows > 0) {
    $news_res = $db->query("SELECT id, created_at FROM news ORDER BY id DESC LIMIT 1000");
    if ($news_res) {
        while ($row = $news_res->fetch_assoc()) {
            // 假设你的资讯详情页是 news_detail.php
            $url = $site_domain . '/news_detail.php?id=' . $row['id'];
            
            // 格式化时间
            $date = date('Y-m-d', strtotime($row['created_at']));
            
            echo "  <url>\n";
            echo "    <loc>" . htmlspecialchars($url) . "</loc>\n";
            echo "    <lastmod>" . $date . "</lastmod>\n";
            echo "    <changefreq>monthly</changefreq>\n"; 
            echo "    <priority>0.7</priority>\n";
            echo "  </url>\n";
        }
    }
}

// ==========================================
// 5. 视频详情页 (权重 0.6)
// 读取后台设置的条数，默认5000条
// ==========================================
$limit = intval($sys_conf['seo_sitemap_limit'] ?? 5000);
if ($limit <= 0) $limit = 5000;

$videos = $db->query("SELECT id, vod_time FROM videos ORDER BY vod_time DESC LIMIT $limit");

if ($videos) {
    while ($row = $videos->fetch_assoc()) {
        // 假设你的视频详情页是 detail.php
        $url = $site_domain . '/detail.php?id=' . $row['id'];
        
        $date = date('Y-m-d', strtotime($row['vod_time']));
        
        echo "  <url>\n";
        echo "    <loc>" . htmlspecialchars($url) . "</loc>\n";
        echo "    <lastmod>" . $date . "</lastmod>\n";
        echo "    <changefreq>weekly</changefreq>\n";
        echo "    <priority>0.6</priority>\n";
        echo "  </url>\n";
    }
}

echo '</urlset>';
?>