<?php
/**
 * M3U8 智能代理 V13.14 (Fixed: Force HTTPS & No-Cache)
 * 基于您的 V13.1 修改：
 * 1. 强制 HTTPS (解决 Mixed Content)。
 * 2. 强制禁止缓存 (解决刷新黑屏)。
 * 3. 增强 Key 获取 (防止解密失败)。
 */

// --- 1. 基础环境净化 (防止多余空格/报错破坏二进制数据) ---
ob_start();
while (ob_get_level()) ob_end_clean();

// 2. 基础设置
error_reporting(0);
ini_set('display_errors', 0);
ini_set('memory_limit', '512M');

// ============================================================
// ★★★ 新增：强制禁止浏览器缓存 (解决刷新后无法播放) ★★★
// ============================================================
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

// 3. 允许跨域 (CORS)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: *");
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') exit;

// 4. 参数获取
$url = isset($_GET['url']) ? trim($_GET['url']) : '';
$type = isset($_GET['type']) ? $_GET['type'] : ''; 

if (empty($url)) {
    die("#EXTM3U\n#EXT-X-ERROR: No URL provided");
}

// ★★★ 安全加固：防止 SSRF 扫描内网 ★★★
$host = parse_url($url, PHP_URL_HOST);
if ($host && filter_var($host, FILTER_VALIDATE_IP)) {
    if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        die("#EXTM3U\n#EXT-X-ERROR: Internal IP access denied");
    }
}

// ============================================================
// ★★★ 本地切片直连跳转 (保持不变) ★★★
// ============================================================
if (strpos($url, '/uploads/hls/') !== false || strpos($url, $_SERVER['HTTP_HOST']) !== false) {
    header("Location: " . $url, true, 302);
    exit; 
}

// ================= 配置区域 =================
$cutSeconds = 27; 
$ad_keywords = ['ad.ts', 'logo.ts', 'opener.ts', 'G2VEsjpJ.jpg', 'Y8D19z4P.jpg', 'GtCU51RG.jpg', '3UZNdDwq.jpg', 'H19VWsH8.jpg','DmjbxMR0.jpg','urMfpxDI.jpg','t9sBqn4E.jpg','tqVBNsKa.jpg','H19VWsH8.jpg'];
// ===========================================

// ★★★ 核心修复：强制使用 HTTPS 协议头 ★★★
// 解决 Mixed Content 报错，不管服务器环境如何，生成的内部链接永远是 https://
$currentScriptUrl = "https://" . $_SERVER['HTTP_HOST'] . $_SERVER['PHP_SELF'];

// ============================================================
// ★★★ 模式 A：Key 文件代理 (增强版：伪造 Referer + 校验) ★★★
// ============================================================
if ($type === 'key') {
    // 再次清空缓冲区
    while (ob_get_level()) ob_end_clean();
    
    $ch = curl_init();
    $p = parse_url($url);
    // 技巧：伪造 Referer 为同目录下的 index.m3u8
    $fake_referer = $p['scheme'] . "://" . $p['host'] . dirname($p['path']) . "/index.m3u8";
    
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => 1,
        CURLOPT_SSL_VERIFYPEER => 0,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_FOLLOWLOCATION => 1,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_REFERER => $fake_referer, 
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
    ]);
    
    $keyData = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // 校验：如果返回错误或返回的是HTML，直接报403
    if ($httpCode >= 400 || empty($keyData) || strpos($keyData, '<html') !== false || strpos($keyData, '<body') !== false) {
        http_response_code(403);
        exit;
    }

    header("Content-Type: application/octet-stream");
    header("Content-Length: " . strlen($keyData));
    echo $keyData;
    exit;
}

// ============================================================
// ★★★ 模式 B：M3U8 解析与去广告 ★★★
// ============================================================
header("Content-Type: application/vnd.apple.mpegurl");
header("Content-Disposition: inline; filename=video.m3u8");

// 下载 M3U8 (Referer 置空，通用性更好)
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $url,
    CURLOPT_RETURNTRANSFER => 1,
    CURLOPT_SSL_VERIFYPEER => 0,
    CURLOPT_SSL_VERIFYHOST => 0,
    CURLOPT_FOLLOWLOCATION => 1,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_REFERER => "", 
    CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
]);
$content = curl_exec($ch);
curl_close($ch);

if (empty($content)) {
    die("#EXTM3U\n#EXT-X-ERROR: Fetch m3u8 failed");
}

$urlParts = parse_url($url);
$rootBase = $urlParts['scheme'] . '://' . $urlParts['host'];
$pathDir = dirname($urlParts['path']) . '/';
$dirBase = $rootBase . $pathDir;

$lines = explode("\n", $content);
$accumulatedTime = 0;
$skipNextLine = false;
$isMaster = (strpos($content, '#EXT-X-STREAM-INF') !== false); 

foreach ($lines as $line) {
    $line = trim($line);
    if (empty($line)) continue;

    // --- 3.1 处理画质列表 (递归) ---
    if ($isMaster) {
        if (strpos($line, '#') === 0) {
            echo $line . "\n";
        } else {
            $fullUrl = resolveUrl($line, $dirBase, $rootBase);
            // ★ 加时间戳防缓存
            echo $currentScriptUrl . "?url=" . urlencode($fullUrl) . "&t=" . time() . "\n";
        }
        continue;
    }

    // --- 3.2 处理普通播放列表 ---
    
    // (A) 处理 Key
    if (strpos($line, '#EXT-X-KEY') !== false) {
        if (preg_match('/URI="([^"]+)"/', $line, $matches)) {
            $keyUri = $matches[1];
            $realKeyUrl = resolveUrl($keyUri, $dirBase, $rootBase);
            // ★ Key 必须走代理，且加时间戳
            $proxyKeyLink = $currentScriptUrl . "?type=key&url=" . urlencode($realKeyUrl) . "&t=" . time();
            $line = str_replace($keyUri, $proxyKeyLink, $line);
        }
        echo $line . "\n";
        continue;
    }

    // (B) 处理时间标签 (去广告)
    if (strpos($line, '#EXTINF:') === 0) {
        if (preg_match('/#EXTINF:([0-9\.]+)/', $line, $m)) {
            $duration = floatval($m[1]);
            if ($accumulatedTime < $cutSeconds) {
                $accumulatedTime += $duration;
                $skipNextLine = true;
                continue; 
            }
            $skipNextLine = false;
        }
        echo $line . "\n";
        continue;
    }

    // (C) 处理其他标签
    if (strpos($line, '#') === 0) {
        echo $line . "\n";
        continue;
    }

    // (D) 处理 TS 文件路径
    $isAdFile = false;
    foreach ($ad_keywords as $kw) {
        if (stripos($line, $kw) !== false) {
            $isAdFile = true;
            break;
        }
    }

    if ($skipNextLine || $isAdFile) {
        $skipNextLine = false; 
        continue; 
    }

    // ★ 输出真实 TS 地址 (直连) ★
    $fullUrl = resolveUrl($line, $dirBase, $rootBase);
    echo $fullUrl . "\n";
}

// ================= 工具函数 =================

function resolveUrl($rel, $base, $root) {
    if (strpos($rel, 'http') === 0) return $rel;
    if (substr($rel, 0, 1) === '/') return $root . $rel;
    return $base . $rel;
}

// (curl_get_contents 已合并到主逻辑中，无需重复定义)
?>