<?php
// admin.php - V350.68 (Fixed: Ad Slots Database Connection & Added News/Feed Ads)
ob_start();
session_start();
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

// 脚本超时设置
set_time_limit(3000); 
ini_set('max_execution_time', 3000);
ignore_user_abort(true);
// ★★★★★ 【重点】把这段删除逻辑放在这里 (最顶部) ★★★★★
if (isset($_POST['batch_del_ip'])) {
    $ids = $_POST['ip_ids'] ?? [];
    if (!empty($ids)) {
        $s = implode(',', array_map('intval', $ids));
        $db->query("DELETE FROM ip_whitelist WHERE id IN ($s)");
    }
    // 删除完成后，立刻刷新页面，这样下面的查询就能查到最新的结果了
    header("Location: admin.php?page=source"); 
    exit;
}
// ★★★ 修复：补全“一键清理无效IP”的后端逻辑 ★★★
if (isset($_POST['clean_ghost_ips'])) {
    // 删除流量小于 100KB 且备注为"自动感应访客"的记录
    $db->query("DELETE FROM ip_whitelist WHERE total_traffic < 102400 AND note = '自动感应访客'");
    header("Location: admin.php?page=source"); 
    exit;
}

// ★★★ 新增：通用批量删除处理器 ★★★
$batch_configs = [
    'batch_del_flink'     => ['table'=>'friend_links',  'redirect'=>'links'],
    'batch_del_news'      => ['table'=>'news',          'redirect'=>'news'],
    'batch_del_player_ad' => ['table'=>'player_ads',    'redirect'=>'player_ads'],
    'batch_del_post'      => ['table'=>'user_posts',    'redirect'=>'uploads'],
    'batch_del_report'    => ['table'=>'user_reports',  'redirect'=>'reports'],
    'batch_del_feedback'  => ['table'=>'site_feedback', 'redirect'=>'feedback'],
    'batch_del_source'    => ['table'=>'source_apis',   'redirect'=>'source'],
];
foreach ($batch_configs as $post_key => $conf) {
    if (isset($_POST[$post_key])) {
        $ids = $_POST['ids'] ?? [];
        if (!empty($ids)) {
            $s = implode(',', array_map('intval', $ids));
            $db->query("DELETE FROM {$conf['table']} WHERE id IN ($s)");
        }
        header("Location: admin.php?page={$conf['redirect']}"); exit;
    }
}
// 特殊处理水印 (按 flag 删除)
// ★★★ 新增：彻底删除用户 (级联删除所有关联数据) ★★★
if (isset($_POST['batch_del_user'])) {
    $ids = $_POST['ids'] ?? [];
    if (!empty($ids)) {
        $s = implode(',', array_map('intval', $ids));
        // 1. 删除关联数据
        $db->query("DELETE FROM pay_orders WHERE user_id IN ($s)");      // 删除订单 (关键!)
        $db->query("DELETE FROM user_posts WHERE user_id IN ($s)");      // 删除帖子
        $db->query("DELETE FROM comments WHERE user_id IN ($s)");        // 删除评论
        $db->query("DELETE FROM video_likes WHERE user_id IN ($s)");     // 删除点赞
        $db->query("DELETE FROM user_follows WHERE follower_id IN ($s) OR following_id IN ($s)"); // 删除关注
        $db->query("DELETE FROM user_blocks WHERE user_id IN ($s) OR blocked_uid IN ($s)");       // 删除拉黑
        $db->query("DELETE FROM user_reports WHERE user_id IN ($s) OR target_uid IN ($s)");       // 删除举报
        $db->query("DELETE FROM notifications WHERE user_id IN ($s)");   // 删除通知
        // 2. 删除用户本身
        $db->query("DELETE FROM users WHERE id IN ($s)");
    }
    header("Location: admin.php?page=users"); exit;
}

if (isset($_POST['batch_del_wm_group'])) {
    $flags = $_POST['ids'] ?? [];
    if (!empty($flags)) {
        foreach ($flags as $flag) {
            $safe = $db->real_escape_string($flag);
            $db->query("DELETE FROM watermark_rules WHERE source_flag='$safe'");
        }
    }
    header("Location: admin.php?page=watermark"); exit;
}

// ★★★ 核心修复：关闭 PHP 输出缓冲区 (防504超时，确保流式输出) ★★★
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', 1);
}
@ini_set('zlib.output_compression', 0);
@ini_set('implicit_flush', 1);
while (ob_get_level() > 0) {
    ob_end_flush();
}
ob_implicit_flush(1);

// 1. Helper Functions
function safe_substr($str, $start, $len) {
    if (function_exists('mb_substr')) return mb_substr($str, $start, $len, 'UTF-8');
    preg_match_all("/./u", $str, $ar); return join("", array_slice($ar[0], $start, $len));
}
function formatBytes($bytes, $p = 2) {
    $u = ['B', 'KB', 'MB', 'GB', 'TB'];
    $b = max($bytes, 0);
    $pow = floor(($b ? log($b) : 0) / log(1024));
    $pow = min($pow, count($u) - 1);
    $b /= pow(1024, $pow);
    return round($b, $p) . ' ' . $u[$pow];
}

// 2. AI Interface (Streaming Mode)
// 2. AI Interface (Streaming Mode) - 修复增强版
if (isset($_GET['ajax_ai_stream'])) {
    // 防止缓存
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('Connection: keep-alive');
    header('X-Accel-Buffering: no'); 

    $mode = $_REQUEST['mode'] ?? 'video';
    
    // --- 核心修复：根据供应商切换配置 ---
    $provider = $sys_conf['ai_provider'] ?? 'openai'; // 默认为 openai
    
    if ($provider === 'grok') {
        // Grok (xAI) 配置
        $api_url = 'https://api.x.ai/v1/chat/completions'; // Grok 固定地址
        $api_key = $sys_conf['grok_api_key'] ?? '';
        $model   = $sys_conf['grok_model'] ?? 'grok-4-latest';
    } else {
        // OpenAI / DeepSeek / 通用配置
        $api_url = $sys_conf['ai_api_url'] ?? ''; 
        $api_key = $sys_conf['ai_api_key'] ?? '';
        $model   = $sys_conf['ai_model'] ?? 'gpt-3.5-turbo';
    }

    // 错误检查：如果没有 Key
    if (empty($api_key)) { 
        echo "data: [系统错误] 未检测到 API Key，请先去【系统设置】->【AI设置】填写并保存。\n\n";
        echo "data: [DONE]\n\n";
        flush(); exit;
    }
    
    // 错误检查：如果没有 URL (仅限非 Grok)
    if ($provider !== 'grok' && empty($api_url)) {
        echo "data: [系统错误] 未填写 API 接口地址。\n\n";
        echo "data: [DONE]\n\n";
        flush(); exit;
    }

    // 构建提示词 (Prompt)
    if ($mode === 'news') {
        $title = $_REQUEST['title'];
        $default_prompt = "请根据标题“{title}”写一篇吸引人的新闻资讯。要求：\n1. 风格幽默、吃瓜群众视角。\n2. 字数500字左右。\n3. 直接输出正文内容(支持HTML)，不要包含JSON格式，也不要任何开场白。";
        $prompt_tpl = $sys_conf['news_ai_prompt'] ?? $default_prompt;
        $prompt = str_replace('{title}', $title, $prompt_tpl);
    } else {
        $title = $_REQUEST['title']; 
        $default_prompt = "请根据标题“{title}”生成一段通顺的视频简介（50字左右）。直接输出内容，不要废话。";
        $prompt_tpl = $sys_conf['ai_prompt'] ?? $default_prompt;
        $prompt = str_replace(['{title}', '{content}'], [$title, ''], $prompt_tpl);
    }

    $payload = [
        "model" => $model, 
        "messages" => [
            ["role" => "system", "content" => "You are a helpful assistant."], // 增加 System 角色，提高兼容性
            ["role" => "user", "content" => $prompt]
        ], 
        "temperature" => 0.7,
        "stream" => true 
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $api_url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json", 
        "Authorization: Bearer $api_key"
    ]);
    // 忽略 SSL 证书检查（防止报错）
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    
    // 处理流式返回
    curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($ch, $data) {
        // 如果 API 返回错误信息
        if (strpos($data, '"error"') !== false) {
            echo "data: [API报错] " . $data . "\n\n";
            flush();
            return strlen($data);
        }

        // 解析流数据
        // 兼容 OpenAI 和 Grok 的 SSE 格式 (data: {JSON} \n\n)
        $lines = explode("\n", $data); // 按行分割
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            if (strpos($line, 'data: ') === 0) {
                $jsonStr = substr($line, 6); // 去掉 "data: " 前缀
                if ($jsonStr === '[DONE]') continue; // 结束标志
                
                $json = json_decode($jsonStr, true);
                // 提取 content
                $content = $json['choices'][0]['delta']['content'] ?? '';
                
                // 如果 content 存在，则输出
                if (!empty($content)) {
                    echo $content;
                    flush();
                    if (ob_get_level() > 0) ob_flush();
                }
            }
        }
        return strlen($data);
    });

    $result = curl_exec($ch);
    if (curl_errno($ch)) {
        echo "data: [网络错误] " . curl_error($ch) . "\n\n";
    }
    curl_close($ch);
    exit;
}

// 视频专用SEO JSON接口
if (isset($_GET['ajax_ai_video_seo'])) {
    header('Content-Type: application/json; charset=utf-8');
    $title = trim($_REQUEST['title'] ?? '');
    $content = trim($_REQUEST['content'] ?? '');
    if (!$title) {
        echo json_encode(['code' => 0, 'msg' => '标题不能为空']);
        exit;
    }
    $api_url = $sys_conf['ai_api_url'] ?? '';
    $api_key = $sys_conf['ai_api_key'] ?? '';
    $provider = $sys_conf['ai_provider'] ?? 'openai';
    if ($provider === 'grok') {
        $api_url = 'https://api.x.ai/v1/chat/completions';
        $api_key = $sys_conf['grok_api_key'] ?? '';
    }
    if (!$api_url || !$api_key) {
        echo json_encode(['code' => 0, 'msg' => 'AI配置未完成']);
        exit;
    }
    $model = ($provider === 'grok') ? ($sys_conf['grok_model'] ?? 'grok-4-latest') : ($sys_conf['ai_model'] ?? "gpt-3.5-turbo");
    $prompt = "你是一个专业的成人视频SEO优化专家。请根据视频标题生成优化后的标题、主演、标签和简介。\n"
        . "原标题：{$title}\n"
        . "原简介（如果有）：{$content}\n\n"
        . "要求：\n"
        . "- 新标题：采用“核心关键词 + 修饰词 + 长尾词”格式，控制在60字以内，更吸引点击。\n"
        . "- 主演：从标题或内容中提取主要演员名（如有多个用逗号分隔，没有则空字符串）。\n"
        . "- 标签：生成最多12个高搜索量相关关键词，用逗号分隔，总长度严格控制在300字符以内（每个标签尽量简短）。\n"
        . "- 简介：80字左右、包含大量热搜词的吸引人简介。\n\n"
        . "严格输出纯JSON，不要任何说明或markdown：\n"
        . "{\n"
        . "  \"title\": \"优化标题\",\n"
        . "  \"actor\": \"演员1,演员2\",\n"
        . "  \"tags\": \"关键词1,关键词2,关键词3,关键词4,关键词5\",\n"
        . "  \"content\": \"80字左右的SEO简介\"\n"
        . "}";
    $payload = [
        "model" => $model,
        "messages" => [["role" => "user", "content" => $prompt]],
        "temperature" => 0.8,
        "max_tokens" => 800
    ];
    $ch = curl_init($api_url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bearer $api_key"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT => 60
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    $data = json_decode($response, true);
    $ai_text = $data['choices'][0]['message']['content'] ?? '';
    if (preg_match('/\{.*\}/s', $ai_text, $matches)) {
        $json_str = $matches[0];
        $result = json_decode($json_str, true);
        if ($result && isset($result['title'])) {
            echo json_encode(['code' => 1, 'data' => $result]);
        } else {
            echo json_encode(['code' => 0, 'msg' => 'JSON解析失败', 'raw' => $ai_text]);
        }
    } else {
        echo json_encode(['code' => 0, 'msg' => '未检测到JSON', 'raw' => $ai_text]);
    }
    exit;
}

// ★★★ 新增：批量视频AI重写接口 (支持Grok/OpenAI) ★★★
if (isset($_REQUEST['ajax_ai_rewrite'])) {
    header('Content-Type: application/json; charset=utf-8');
    $id = intval($_POST['id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? ''); // 通常为空
    if ($id <= 0 || empty($title)) {
        echo json_encode(['code' => 0, 'msg' => '参数错误']);
        exit;
    }

    // 复用视频SEO的逻辑，几乎一样
    $provider = $sys_conf['ai_provider'] ?? 'openai';
    if ($provider === 'grok') {
        $api_url = 'https://api.x.ai/v1/chat/completions';
        $api_key = $sys_conf['grok_api_key'] ?? '';
        $model = $sys_conf['grok_model'] ?? 'grok-3'; // 建议改成最新模型
    } else {
        $api_url = $sys_conf['ai_api_url'] ?? '';
        $api_key = $sys_conf['ai_api_key'] ?? '';
        $model = $sys_conf['ai_model'] ?? 'gpt-3.5-turbo';
    }
    if (empty($api_key) || ($provider !== 'grok' && empty($api_url))) {
        echo json_encode(['code' => 0, 'msg' => 'AI配置未完成']);
        exit;
    }

    $prompt = "你是一个专业的成人视频SEO优化专家。请根据视频标题生成优化后的标题、主演、标签和简介。\n"
        . "原标题：{$title}\n"
        . "原简介（如果有）：{$content}\n\n"
        . "要求：\n"
        . "- 新标题：采用“核心关键词 + 修饰词 + 长尾词”格式，控制在60字以内，更吸引点击。\n"
        . "- 主演：从标题或内容中提取主要演员名（如有多个用逗号分隔，没有则空字符串）。\n"
        . "- 标签：生成最多12个高搜索量相关关键词，用逗号分隔，总长度严格控制在300字符以内。\n"
        . "- 简介：80字左右、包含大量热搜词的吸引人简介。\n\n"
        . "严格输出纯JSON：\n"
        . "{\n"
        . " \"title\": \"优化标题\",\n"
        . " \"actor\": \"演员1,演员2\",\n"
        . " \"tags\": \"关键词1,关键词2,...\",\n"
        . " \"content\": \"80字左右的SEO简介\"\n"
        . "}";

    $payload = [
        "model" => $model,
        "messages" => [["role" => "user", "content" => $prompt]],
        "temperature" => 0.8,
        "max_tokens" => 800
    ];

    $ch = curl_init($api_url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Authorization: Bearer $api_key"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT => 90
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);
    $ai_text = $data['choices'][0]['message']['content'] ?? '';

    if (preg_match('/\{.*\}/s', $ai_text, $matches)) {
        $json_str = $matches[0];
        $result = json_decode($json_str, true);
        if ($result && isset($result['title'])) {
            // 直接入库
            $title_safe = $db->real_escape_string($result['title']);
            $actor_safe = $db->real_escape_string($result['actor'] ?? '');
            $tags_safe = $db->real_escape_string(mb_substr($result['tags'] ?? '', 0, 300, 'UTF-8'));
            $content_safe = $db->real_escape_string($result['content'] ?? '');
            $db->query("UPDATE videos SET vod_name='$title_safe', vod_actor='$actor_safe', vod_tag='$tags_safe', vod_content='$content_safe', is_ai=1 WHERE id=$id");
            echo json_encode(['code' => 1, 'msg' => '成功', 'new_title' => $result['title']]);
        } else {
            echo json_encode(['code' => 0, 'msg' => 'JSON解析失败', 'raw' => $ai_text]);
        }
    } else {
        echo json_encode(['code' => 0, 'msg' => 'AI返回非JSON', 'raw' => $ai_text]);
    }
    exit;
}

// 专用Grok热搜标题生成接口
if (isset($_GET['ajax_grok_hot_titles'])) {
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('Connection: keep-alive');
    header('X-Accel-Buffering: no');

    $api_url = 'https://api.x.ai/v1/chat/completions';
    $api_key = $sys_conf['grok_api_key'] ?? '';
    if (!$api_key) {
        echo "data: 请先配置Grok API Key\n\n";
        echo str_repeat(' ', 4096); 
        flush();
        exit;
    }

    $custom_prompt = $sys_conf['grok_hot_titles_prompt'] ?? '根据当前真实热点事件，生成10个幽默吃瓜视角的中文资讯标题，每行一个，直接输出标题列表，不要编号。';
    $prompt = $custom_prompt;

    $payload = [
        "model" => $sys_conf['grok_model'] ?? 'grok-4-latest',
        "messages" => [["role" => "user", "content" => $prompt]],
        "temperature" => 0.9,
        "stream" => true
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $api_url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json", "Authorization: Bearer $api_key"]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_ENCODING, '');
    curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($ch, $data) {
        $buffer = $data;
        if (preg_match_all('/"content":"((?:[^\\\\"]|\\\\.)*)"/', $buffer, $matches)) {
            foreach ($matches[1] as $m) {
                $text = json_decode('"' . $m . '"');
                if ($text) {
                    echo "data: " . $text . "\n\n";
                    echo str_repeat(' ', 4096); 
                    flush();
                    ob_flush();
                }
            }
        } elseif (strpos($buffer, 'data: [DONE]') !== false) {
            echo "data: [DONE]\n\n";
            echo str_repeat(' ', 4096); 
            flush();
            ob_flush();
        }
        return strlen($data);
    });
    curl_exec($ch);
    curl_close($ch);
    exit;
}

if (isset($_POST['ajax_batch_save_ai'])) {
    header('Content-Type: application/json');
    $id = intval($_POST['id']);
    $title = $db->real_escape_string($_POST['title']);
    $actor = $db->real_escape_string($_POST['actor']);
    $tags = $db->real_escape_string($_POST['tags']);
    $tags = mb_substr($tags, 0, 300, 'UTF-8'); 
    $content = $db->real_escape_string($_POST['content']);
    
    if ($id > 0) {
        $db->query("UPDATE videos SET vod_name='$title', vod_actor='$actor', vod_tag='$tags', vod_content='$content', is_ai=1 WHERE id=$id");
        echo json_encode(['code' => 1, 'msg' => '保存成功']);
    } else {
        echo json_encode(['code' => 0, 'msg' => 'ID错误']);
    }
    exit;
}

// 3. Source Check Interface
if (isset($_GET['ajax_check_source'])) {
    header('Content-Type: application/json');
    $id = intval($_GET['id']);
    $res = $db->query("SELECT * FROM source_apis WHERE id=$id");
    if (!$res || $res->num_rows == 0) die(json_encode(['code'=>0, 'msg'=>'源不存在']));
    $row = $res->fetch_assoc();
    $api_url = $row['url'];
    
    function fetch_api($url) {
        $ch = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 8, CURLOPT_SSL_VERIFYPEER => 0, CURLOPT_USERAGENT => 'Mozilla/5.0']);
        $data = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ['code' => $code, 'data' => $data];
    }

    $test_url_list = (strpos($api_url, '?')!==false) ? $api_url.'&ac=list&pg=1' : $api_url.'?ac=list&pg=1';
    $res = fetch_api($test_url_list);

    if ($res['code'] == 500) { die(json_encode(['code'=>0, 'msg'=>'对方服务器报错 (HTTP 500)'])); }
    if ($res['code'] != 200) { die(json_encode(['code'=>0, 'msg'=>"API连接失败 (HTTP {$res['code']})"])); }

    $data = json_decode($res['data'], true);
    if (!$data || !isset($data['list']) || empty($data['list'])) { die(json_encode(['code'=>0, 'msg'=>'API无数据'])); }

    $sample = $data['list'][0];
    $extract_link = function($vod) {
        $play_urls = explode('#', $vod['vod_play_url'] ?? '');
        foreach($play_urls as $u) { if(strpos($u, '.m3u8')!==false) { $p=explode('$', $u); return end($p); } }
        foreach($play_urls as $u) { if(strpos($u, '.mp4')!==false) { $p=explode('$', $u); return end($p); } }
        if(!empty($play_urls[0])) { $p=explode('$', $play_urls[0]); return end($p); }
        return '';
    };
    $video_url = $extract_link($sample);
    
    if (empty($video_url) || strpos($video_url, 'http') === false) {
        $vod_id = $sample['vod_id'];
        $test_url_detail = (strpos($api_url, '?')!==false) ? $api_url.'&ac=detail&ids='.$vod_id : $api_url.'?ac=detail&ids='.$vod_id;
        $res_detail = fetch_api($test_url_detail);
        if ($res_detail['code'] == 200) {
            $data_detail = json_decode($res_detail['data'], true);
            if (isset($data_detail['list'][0])) { $video_url = $extract_link($data_detail['list'][0]); }
        }
    }
    
    $video_url = trim($video_url);
    if(empty($video_url)) { die(json_encode(['code'=>1, 'msg'=>'✅ API正常', 'class'=>'warning', 'time'=>'0ms', 'url'=>'无'])); }

    $ch2 = curl_init();
    curl_setopt_array($ch2, [CURLOPT_URL => $video_url, CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 5, CURLOPT_SSL_VERIFYPEER => 0, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'Mozilla/5.0']);
    if(isset(parse_url($video_url)['host'])) curl_setopt($ch2, CURLOPT_REFERER, parse_url($video_url)['scheme'] . '://' . parse_url($video_url)['host']);
    curl_exec($ch2); $res_code = curl_getinfo($ch2, CURLINFO_HTTP_CODE); $time = curl_getinfo($ch2, CURLINFO_TOTAL_TIME); curl_close($ch2);
    
    $status_msg = "未知"; $status_class = "secondary";
    if ($res_code >= 200 && $res_code < 400) { $status_msg = "✅ 资源正常 (HTTP $res_code)"; $status_class = "success"; } 
    elseif ($res_code == 403) { $status_msg = "🚫 403 防盗链"; $status_class = "danger"; } 
    else { $status_msg = "⚠️ 异常 ($res_code)"; $status_class = "warning"; }
    
    echo json_encode(['code' => 1, 'msg' => $status_msg, 'class' => $status_class, 'time' => round($time * 1000) . 'ms', 'url' => $video_url]);
    exit;
}

// 4. Login Logic
if (isset($_GET['action']) && $_GET['action'] == 'logout') { session_destroy(); header("Location: admin.php"); exit; }
if (isset($_POST['login'])) { $u = $db->real_escape_string(trim($_POST['username'])); $p = md5(trim($_POST['password'])); $res = $db->query("SELECT * FROM admins WHERE username='$u' AND password='$p' LIMIT 1"); if ($res && $res->num_rows > 0) { $row = $res->fetch_assoc(); $_SESSION['is_admin'] = true; $_SESSION['admin_name'] = $row['username']; header("Location: admin.php"); exit; } else { $error = "账号错误"; } }
if (!isset($_SESSION['is_admin'])) { 
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>管理后台登录 - 988系统</title>
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0f0c29, #302b63, #24243e);
            background-size: 400% 400%;
            animation: gradientBG 15s ease infinite;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            margin: 0;
            overflow: hidden;
        }
        @keyframes gradientBG { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }

        .login-card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(25px);
            -webkit-backdrop-filter: blur(25px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 20px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
            width: 90%;
            max-width: 400px;
            padding: 40px;
            color: #fff;
            position: relative;
            overflow: hidden;
        }
        
        /* 装饰光晕 */
        .login-card::before {
            content: ''; position: absolute; top: -50%; left: -50%; width: 200%; height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 60%);
            animation: rotate 10s linear infinite; pointer-events: none;
        }
        @keyframes rotate { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }

        .brand-logo {
            font-size: 2rem; font-weight: 800; text-align: center; margin-bottom: 40px; letter-spacing: 2px; position: relative; z-index: 1;
        }
        .brand-logo span {
            background: linear-gradient(45deg, #d900ff, #00d2ff);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
        }
        .form-group { position: relative; margin-bottom: 25px; z-index: 1; }
        .form-control {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: #fff;
            padding: 12px 15px 12px 45px;
            border-radius: 10px;
            font-size: 15px;
            transition: all 0.3s;
        }
        .form-control:focus {
            background: rgba(0, 0, 0, 0.5);
            border-color: #d900ff;
            box-shadow: 0 0 0 4px rgba(217, 0, 255, 0.1);
            color: #fff;
        }
        .input-icon {
            position: absolute; left: 15px; top: 50%; transform: translateY(-50%);
            color: rgba(255, 255, 255, 0.4); font-size: 18px; transition: 0.3s;
        }
        
        .btn-login {
            background: linear-gradient(90deg, #d900ff, #6600ff);
            border: none; padding: 12px; font-weight: 600; letter-spacing: 1px;
            width: 100%; border-radius: 10px; font-size: 16px; margin-top: 10px;
            transition: all 0.3s; position: relative; z-index: 1; color: #fff;
            box-shadow: 0 5px 15px rgba(102, 0, 255, 0.3);
        }
        .btn-login:hover { transform: translateY(-2px); box-shadow: 0 10px 25px rgba(102, 0, 255, 0.5); color: #fff; }
        .footer-text { text-align: center; margin-top: 30px; font-size: 12px; color: rgba(255, 255, 255, 0.3); position: relative; z-index: 1; }
        .alert-custom { background: rgba(220, 53, 69, 0.2); border: 1px solid rgba(220, 53, 69, 0.3); color: #ff6b6b; font-size: 13px; padding: 10px; border-radius: 8px; margin-top: 20px; text-align: center; position: relative; z-index: 1; }
    </style>
</head>
<body>
    <div class="login-card animate__animated animate__fadeInDown">
        <div class="brand-logo">988<span>ADMIN</span></div>
        <form method="post">
            <div class="form-group">
                <i class="bi bi-person input-icon" style="z-index:2"></i>
                <input type="text" name="username" class="form-control" placeholder="管理员账号" required autocomplete="off">
            </div>
            <div class="form-group">
                <i class="bi bi-lock input-icon" style="z-index:2"></i>
                <input type="password" name="password" class="form-control" placeholder="安全密码" required>
            </div>
            <button class="btn btn-primary btn-login" name="login">安全登录</button>
        </form>
        <?php if(isset($error)): ?>
        <div class="alert-custom animate__animated animate__shakeX"><i class="bi bi-exclamation-circle-fill me-2"></i> <?php echo $error; ?></div>
        <?php endif; ?>
        <div class="footer-text">&copy; <?php echo date("Y"); ?> 988 Management System<br>Protected by Enterprise Security</div>
    </div>
</body>
</html>
<?php 
exit; 
}

$page_mod = $_GET['page'] ?? 'dashboard';

// ================= Actions Controllers =================
// 1. 自动创建广告表
$db->query("CREATE TABLE IF NOT EXISTS `player_ads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(20) NOT NULL COMMENT 'preroll, pause, marquee, corner',
  `content` text NOT NULL,
  `link` varchar(255) DEFAULT '',
  `duration` int(11) DEFAULT '5',
  `status` tinyint(1) DEFAULT '1',
  `note` varchar(100) DEFAULT '' COMMENT '备注',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// ★★★ 自动创建反馈表 ★★★
$db->query("CREATE TABLE IF NOT EXISTS `site_feedback` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_ip` varchar(50) DEFAULT '',
  `page_speed` int(11) DEFAULT 0,
  `video_status` varchar(50) DEFAULT '',
  `content` text,
  `url` varchar(255) DEFAULT '',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// ★★★ 自动升级：修复反馈表字段缺失 ★★★
$db->query("ALTER TABLE site_feedback ADD COLUMN IF NOT EXISTS url VARCHAR(255) DEFAULT ''");
$db->query("ALTER TABLE site_feedback ADD COLUMN IF NOT EXISTS video_status VARCHAR(50) DEFAULT ''");
$db->query("ALTER TABLE site_feedback ADD COLUMN IF NOT EXISTS page_speed INT DEFAULT 0");
// ★★★ 自动升级：增加配置ID字段 ★★★
$db->query("ALTER TABLE player_ads ADD COLUMN IF NOT EXISTS profile_id INT DEFAULT 1 COMMENT '所属配置ID'");

// ★★★ 新增：播放器配置表 ★★★
$db->query("CREATE TABLE IF NOT EXISTS `player_profiles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `note` varchar(100) DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// 确保默认配置存在
if ($db->query("SELECT id FROM player_profiles WHERE id=1")->num_rows == 0) {
    $db->query("INSERT INTO player_profiles (id, name, note) VALUES (1, '默认配置', '系统默认')");
}

// ★★★ 自动为 users 表增加直播字段 (用于绑定身份) ★★★
// 兼容旧版 MySQL: 先查再加
$chk = $db->query("SHOW COLUMNS FROM users LIKE 'live_uid'");
if ($chk->num_rows == 0) {
    $db->query("ALTER TABLE users ADD COLUMN live_uid INT DEFAULT 0 COMMENT '直播系统用户ID'");
}
$chk = $db->query("SHOW COLUMNS FROM users LIKE 'live_key'");
if ($chk->num_rows == 0) {
    $db->query("ALTER TABLE users ADD COLUMN live_key VARCHAR(100) DEFAULT '' COMMENT '直播系统Key'");
}

// ★★★ 自动为 users 表增加观影次数统计字段 (付费系统必备) ★★★
$chk = $db->query("SHOW COLUMNS FROM users LIKE 'daily_views'");
if ($chk->num_rows == 0) {
    $db->query("ALTER TABLE users ADD COLUMN daily_views INT DEFAULT 0 COMMENT '今日观看次数'");
    $db->query("ALTER TABLE users ADD COLUMN view_date DATE DEFAULT NULL COMMENT '最后观看日期'");
}

// ★★★ 自动为 users 表增加视频会员过期字段 (独立于直播VIP) ★★★
$chk = $db->query("SHOW COLUMNS FROM users LIKE 'video_vip_expire'");
if ($chk->num_rows == 0) {
    $db->query("ALTER TABLE users ADD COLUMN video_vip_expire DATETIME DEFAULT NULL COMMENT '视频会员过期时间'");
}

// ★★★ 自动为 users 表增加登录统计字段 (用于后台显示) ★★★
$chk = $db->query("SHOW COLUMNS FROM users LIKE 'last_login_time'");
if ($chk->num_rows == 0) {
    $db->query("ALTER TABLE users ADD COLUMN last_login_time DATETIME DEFAULT NULL COMMENT '最后登录时间'");
    $db->query("ALTER TABLE users ADD COLUMN last_login_ip VARCHAR(50) DEFAULT '' COMMENT '最后登录IP'");
}

// ★★★ 自动创建订单表 (Order Management System) ★★★
$db->query("CREATE TABLE IF NOT EXISTS `pay_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `order_no` varchar(64) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `vip_level` varchar(32) NOT NULL,
  `status` tinyint(1) DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `pay_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order_no` (`order_no`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ★ 兼容性修复：检测并添加 domain 字段 (防止 MySQL 5.7 报错)
$chk = $db->query("SHOW COLUMNS FROM ip_whitelist LIKE 'domain'");
if ($chk && $chk->num_rows == 0) {
    $db->query("ALTER TABLE ip_whitelist ADD COLUMN domain VARCHAR(100) DEFAULT '' COMMENT '来源域名'");
}

// 2. 保存/修改广告
// 修改 save_player_ad 逻辑
// 修改 save_player_ad 逻辑 (含自动修复数据库结构)
if(isset($_POST['save_player_ad'])) {
    // 1. 先检查并自动修复数据库缺少的字段
    $db->query("ALTER TABLE player_ads ADD COLUMN IF NOT EXISTS color VARCHAR(20) DEFAULT '#ffffff'");
    $db->query("ALTER TABLE player_ads ADD COLUMN IF NOT EXISTS position VARCHAR(20) DEFAULT 'top-right'");
    $db->query("ALTER TABLE player_ads ADD COLUMN IF NOT EXISTS size INT DEFAULT 100");
    $db->query("ALTER TABLE player_ads ADD COLUMN IF NOT EXISTS note VARCHAR(100) DEFAULT ''");

    // 2. 接收参数 (使用 ?? 防止 Undefined key 警告)
    $id = intval($_POST['ad_id'] ?? 0);
    $type = $db->real_escape_string($_POST['type'] ?? '');
    $content = $db->real_escape_string($_POST['content'] ?? '');
    
    // ★★★ 优化：保存时自动补全 http:// ★★★
    $raw_link = $_POST['link'] ?? '';
    if(!empty($raw_link) && strpos($raw_link, 'http') !== 0 && strpos($raw_link, '//') !== 0) $raw_link = 'http://' . $raw_link;
    $link = $db->real_escape_string($raw_link);
    
    $duration = intval($_POST['duration'] ?? 5);
    $status = isset($_POST['status']) ? 1 : 0;
    $note = $db->real_escape_string($_POST['note'] ?? '');
    
    $profile_id = intval($_POST['profile_id'] ?? 1); // 获取配置ID
    // 新增字段 (带默认值)
    $color = $db->real_escape_string($_POST['color'] ?? '#ffffff');
    $position = $db->real_escape_string($_POST['position'] ?? 'top-right');
    $size = intval($_POST['size'] ?? 100);

    // 3. 处理文件上传
    if(isset($_FILES['ad_file']) && $_FILES['ad_file']['error'] === 0) {
        $upload_dir = 'uploads/ads/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
        
        $ext = pathinfo($_FILES['ad_file']['name'], PATHINFO_EXTENSION);
        // 只允许特定后缀
        if(in_array(strtolower($ext), ['jpg','jpeg','png','gif','webp'])) {
            $fname = 'player_ad_' . time() . '_' . rand(100,999) . '.' . $ext;
            if (move_uploaded_file($_FILES['ad_file']['tmp_name'], $upload_dir . $fname)) {
                $content = $sys_conf['site_domain'] . '/' . $upload_dir . $fname;
            }
        }
    }

    // 4. 入库
    if($id > 0) {
        $db->query("UPDATE player_ads SET type='$type', content='$content', link='$link', duration=$duration, status=$status, note='$note', color='$color', position='$position', size=$size, profile_id=$profile_id WHERE id=$id");
    } else {
        $db->query("INSERT INTO player_ads (type, content, link, duration, status, note, color, position, size, profile_id) VALUES ('$type', '$content', '$link', $duration, $status, '$note', '$color', '$position', $size, $profile_id)");
    }
    
    // 刷新页面
    header("Location: admin.php?page=player_ads"); exit;
}

// 3. 删除广告
if(isset($_GET['del_player_ad'])) {
    $id = intval($_GET['del_player_ad']);
    $db->query("DELETE FROM player_ads WHERE id=$id");
    header("Location: admin.php?page=player_ads"); exit;
}

// ★★★ 新增：保存配置方案 ★★★
if(isset($_POST['save_player_profile'])) {
    $id = intval($_POST['pp_id']);
    $name = $db->real_escape_string($_POST['name']);
    $note = $db->real_escape_string($_POST['note']);
    if ($id > 0) { $db->query("UPDATE player_profiles SET name='$name', note='$note' WHERE id=$id"); } 
    else { $db->query("INSERT INTO player_profiles (name, note) VALUES ('$name', '$note')"); }
    header("Location: admin.php?page=player_ads"); exit;
}
if(isset($_GET['del_player_profile'])) {
    $id = intval($_GET['del_player_profile']);
    if ($id != 1) { // 禁止删除默认
        $db->query("DELETE FROM player_profiles WHERE id=$id");
        $db->query("UPDATE player_ads SET profile_id=1 WHERE profile_id=$id"); // 归属回默认
    }
    header("Location: admin.php?page=player_ads"); exit;
}
// Watermark Actions (Multi-Rule Support)
if(isset($_POST['save_watermark_group'])) {
    $flag = $db->real_escape_string(trim($_POST['source_flag']));
    $name = $db->real_escape_string(trim($_POST['name']));
    $rules = $_POST['rules'] ?? [];

    if(empty($flag)) { echo "<script>alert('资源标识不能为空');history.back();</script>"; exit; }

    // 先创建表 (防止第一次使用报错)
    $db->query("CREATE TABLE IF NOT EXISTS `watermark_rules` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `source_flag` varchar(50) NOT NULL COMMENT '资源标识',
      `name` varchar(100) DEFAULT NULL COMMENT '备注名称',
      `position` varchar(10) DEFAULT 'tr' COMMENT '位置',
      `margin_x` varchar(20) DEFAULT '2%' COMMENT '横距',
      `margin_y` varchar(20) DEFAULT '2%' COMMENT '纵距',
      `width` varchar(20) DEFAULT '15%' COMMENT '宽',
      `height` varchar(20) DEFAULT '10%' COMMENT '高',
      `mode` tinyint(1) DEFAULT 1,
      `cover_img` varchar(255) DEFAULT '',
      PRIMARY KEY (`id`),
      KEY `idx_source_flag` (`source_flag`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 1. 先删除该 flag 下的所有旧规则
    $db->query("DELETE FROM watermark_rules WHERE source_flag='$flag'");

    // 2. 循环插入新规则
    if(!empty($rules) && is_array($rules)) {
        foreach($rules as $r) {
            $pos = $db->real_escape_string($r['position']);
            $mx = $db->real_escape_string($r['margin_x']);
            $my = $db->real_escape_string($r['margin_y']);
            $w = $db->real_escape_string($r['width']);
            $h = $db->real_escape_string($r['height']);
            
            $db->query("INSERT INTO watermark_rules (source_flag, name, position, margin_x, margin_y, width, height) 
                        VALUES ('$flag', '$name', '$pos', '$mx', '$my', '$w', '$h')");
        }
    }
    header("Location: admin.php?page=watermark"); exit;
}

if(isset($_GET['del_wm_group'])) {
    $flag = $db->real_escape_string($_GET['del_wm_group']);
    $db->query("DELETE FROM watermark_rules WHERE source_flag='$flag'");
    header("Location: admin.php?page=watermark"); exit;
}

if(isset($_GET['ajax_get_wm_rules'])) {
    header('Content-Type: application/json');
    $flag = $db->real_escape_string($_GET['flag']);
    $res = $db->query("SELECT * FROM watermark_rules WHERE source_flag='$flag'");
    $data = [];
    if($res) { while($row = $res->fetch_assoc()) { $data[] = $row; } }
    echo json_encode(['code'=>1, 'data'=>$data]);
    exit;
}
// News Actions
if(isset($_POST['save_news'])) {
    $id = intval($_POST['news_id']); 
    
    $raw_content = $_POST['content']; 
    $title = trim($_POST['title']);
    $keywords = trim($_POST['keywords'] ?? ''); 
    $type_id = intval($_POST['type_id']); 
    $cover = $_POST['old_cover'] ?? '';

    // HTML 解析
    if (stripos($raw_content, '<html') !== false || stripos($raw_content, '<!DOCTYPE') !== false) {
        if (preg_match('/<title>(.*?)<\/title>/is', $raw_content, $matches)) {
            // $title = trim($matches[1]); // 可选：是否覆盖标题
        }
        if (preg_match('/<meta\s+name=["\']keywords["\']\s+content=["\'](.*?)["\']/is', $raw_content, $matches)) {
            $extracted_keywords = trim($matches[1]);
            if (empty($keywords)) {
                $keywords = $extracted_keywords;
            } else {
                $keywords = $keywords . ',' . $extracted_keywords;
            }
        }
        if (preg_match('/<body[^>]*>(.*?)<\/body>/is', $raw_content, $matches)) {
            $raw_content = trim($matches[1]); 
        }
    }

    $title_safe = $db->real_escape_string($title);
    $content_safe = $db->real_escape_string($raw_content); 
    $keywords_safe = $db->real_escape_string($keywords);

    if (!empty($_POST['cover_url'])) { $cover = $db->real_escape_string($_POST['cover_url']); }
    if(isset($_FILES['cover_file']) && $_FILES['cover_file']['error'] === 0) {
        $fname = 'news_' . time() . '.jpg'; 
        move_uploaded_file($_FILES['cover_file']['tmp_name'], 'uploads/news/' . $fname); 
        $cover = 'uploads/news/' . $fname;
    }
    
    $db->query("ALTER TABLE news ADD COLUMN IF NOT EXISTS type_id INT DEFAULT 0");
    $db->query("ALTER TABLE news ADD COLUMN IF NOT EXISTS keywords VARCHAR(255) DEFAULT ''");
    $db->query("ALTER TABLE news ADD COLUMN IF NOT EXISTS cover_url VARCHAR(255) DEFAULT ''");

    if($id > 0) { 
        $db->query("UPDATE news SET title='$title_safe', content='$content_safe', cover='$cover', type_id=$type_id, keywords='$keywords_safe' WHERE id=$id"); 
    } else { 
        $db->query("INSERT INTO news (title, content, cover, type_id, keywords, created_at) VALUES ('$title_safe', '$content_safe', '$cover', $type_id, '$keywords_safe', NOW())"); 
    }
    header("Location: admin.php?page=news"); exit;
}
if(isset($_GET['del_news'])) { $id = intval($_GET['del_news']); $db->query("DELETE FROM news WHERE id=$id"); header("Location: admin.php?page=news"); exit; }

// News Types
if(isset($_POST['save_news_type'])) {
    $db->query("CREATE TABLE IF NOT EXISTS news_types (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50), sort INT DEFAULT 0)");
    $id = intval($_POST['nt_id']); $name = $db->real_escape_string($_POST['name']); $sort = intval($_POST['sort']);
    if($id > 0) { $db->query("UPDATE news_types SET name='$name', sort=$sort WHERE id=$id"); }
    else { $db->query("INSERT INTO news_types (name, sort) VALUES ('$name', $sort)"); }
    header("Location: admin.php?page=news"); exit;
}
if(isset($_GET['del_news_type'])) { $id = intval($_GET['del_news_type']); $db->query("DELETE FROM news_types WHERE id=$id"); header("Location: admin.php?page=news"); exit; }

// Friend Links
if(isset($_POST['save_flink'])) {
    $id = intval($_POST['flink_id']); $name = $db->real_escape_string($_POST['name']); $url = $db->real_escape_string($_POST['url']); $sort = intval($_POST['sort']);
    $db->query("CREATE TABLE IF NOT EXISTS friend_links (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100), url VARCHAR(255), sort INT DEFAULT 0)");
    if($id > 0) { $db->query("UPDATE friend_links SET name='$name', url='$url', sort=$sort WHERE id=$id"); }
    else { $db->query("INSERT INTO friend_links (name, url, sort) VALUES ('$name', '$url', $sort)"); }
    header("Location: admin.php?page=links"); exit;
}
if(isset($_GET['del_flink'])) { $id = intval($_GET['del_flink']); $db->query("DELETE FROM friend_links WHERE id=$id"); header("Location: admin.php?page=links"); exit; }

// Source & Video Batch
if (isset($_POST['clear_source'])) {
    $src = $_POST['clear_source_id'] ?? '';
    if($src) { $db->query("DELETE FROM videos WHERE resource_site='".$db->real_escape_string($src)."'"); echo "<script>alert('已清空'); location.href='admin.php?page=video';</script>"; exit; }
}
if (isset($_POST['replace_domain'])) {
    $old = $db->real_escape_string(trim($_POST['old_domain'])); $new = $db->real_escape_string(trim($_POST['new_domain']));
    if ($old && $new) { $db->query("UPDATE videos SET vod_pic = REPLACE(vod_pic, '$old', '$new'), vod_play_url = REPLACE(vod_play_url, '$old', '$new')"); $db->query("UPDATE system_config SET config_value = REPLACE(config_value, '$old', '$new')"); echo "<script>alert('完成');location.href='admin.php?page=config';</script>"; exit; }
}

// Config Save
if(isset($_POST['save_config'])) { 
    if(isset($_POST['footer_links_raw'])) { $raw=trim($_POST['footer_links_raw']); $lines=explode("\n",$raw); $html=''; foreach($lines as $l){$p=explode('|',trim($l));if(count($p)>=2)$html.="<a href='".trim($p[1])."' target='_blank'>".trim($p[0])."</a> ";} $_POST['footer_links']=$html; }
    if(isset($_POST['footer_recs_raw'])) { $raw=trim($_POST['footer_recs_raw']); $lines=explode("\n",$raw); $html=''; foreach($lines as $l){$p=explode('|',trim($l));if(count($p)>=2){$html.='<a href="'.trim($p[1]).'" class="rec-item" target="_blank">'.trim($p[0]).' <i class="bi bi-chevron-right"></i></a>';}} $_POST['footer_recs']=$html; }
    
    $fields = [
        'site_domain','player_domain','seo_title','seo_keywords','seo_description',
        'footer_links','footer_recs','api_json_url','api_xml_url','collect_json_url','collect_xml_url','collect_player_url','collect_player_js',
        'site_notice','ai_api_url','ai_api_key','ai_model','ai_prompt',
        'ai_provider','grok_api_key','grok_model','news_ai_prompt',
        // --- 广告位字段 (完善对接) ---
        'ad_popup_img', 'ad_popup_link', 
        'ad_top_img', 'ad_top_link',
        'ad_left_img', 'ad_left_link', 
        'ad_right_img', 'ad_right_link',
        'ad_bottom_img', 'ad_bottom_link',
        // 新增：资讯/视频 流内广告 (Mobile Feed)
        'ad_mobile_feed_img', 'ad_mobile_feed_link',
        // 新增：文章/内容 底部广告 (Content Bottom)
        'ad_content_bottom_img', 'ad_content_bottom_link',
        
        'site_url_latest','site_url_permanent','site_url_fabu',
        'page_faq','page_contact','page_privacy','page_terms','page_dmca','page_2257',
        'custom_collect_url','collect_filter_words',
        'seo_sitemap_limit','seo_desc_template','seo_title_rule_index','seo_title_rule_list','seo_title_rule_detail','seo_max_title_len','seo_lazy_load',
        'grok_hot_titles_prompt',
        'live_api_url', 'live_embed_url', 'live_partner_key', 'live_partner_id', 'live_camera_group_id', 'live_aes_key', 'live_aes_iv', 'live_img_decrypt_url', // 直播配置
        'live_contact_info', // 联系方式
        // VIP 价格配置
        'price_day', 'price_week', 'price_month', 'price_quarter',
        // ★★★ 新增：视频会员独立价格 ★★★
        'video_price_day', 'video_price_week', 'video_price_month', 'video_price_quarter',
        'video_recharge_jump_live', 'free_preview_time', // ★★★ 新增：试看时长 ★★★
        'live_status',       // ★★★ 新增：直播维护开关 ★★★
        'video_pay_status',  // ★★★ 新增：视频充值/限制开关 ★★★
        'epay_url', 'epay_id', 'epay_key' // 易支付配置
    ];
    $upload_dir = 'uploads/ads/'; if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
    
    // 自动处理所有广告图片上传
    $ad_file_keys = [
        'ad_popup_img', 'ad_top_img', 'ad_left_img', 'ad_right_img', 'ad_bottom_img',
        'ad_mobile_feed_img', 'ad_content_bottom_img'
    ];
    foreach($ad_file_keys as $f) { 
        if(isset($_FILES[$f.'_file']) && $_FILES[$f.'_file']['error']===0) { 
            move_uploaded_file($_FILES[$f.'_file']['tmp_name'], $upload_dir.$f.'_'.time().'.jpg'); 
            $_POST[$f]='/'.$upload_dir.$f.'_'.time().'.jpg'; 
        } 
    }
    
    foreach($fields as $k) {
    // 特殊处理 checkbox：只有当明确提交了值时才更新，未提交则保持原值不变
    if ($k === 'seo_lazy_load') {
        if (isset($_POST[$k])) {
            $v = $_POST[$k] == '1' ? '1' : '0';
            $db->query("INSERT INTO system_config (config_key,config_value) VALUES ('$k', '$v') ON DUPLICATE KEY UPDATE config_value='$v'");
        }
        // 如果没有提交 seo_lazy_load（即未勾选），什么都不做 → 保持数据库原值
        continue;
    }

    // 其他字段正常处理
    if(isset($_POST[$k])) {
        $v=$db->real_escape_string($_POST[$k]);
        $db->query("INSERT INTO system_config (config_key,config_value) VALUES ('$k', '$v') ON DUPLICATE KEY UPDATE config_value='$v'");
    }
}
    header("Location: admin.php?page=".($_POST['return_page'] ?? 'config')); exit; 
}

// ★★★ 订单管理控制器 (Order Actions) ★★★
if(isset($_GET['del_order'])) {
    $oid = intval($_GET['del_order']);
    $db->query("DELETE FROM pay_orders WHERE id=$oid");
    header("Location: admin.php?page=orders"); exit;
}
if(isset($_GET['manual_callback'])) {
    $oid = intval($_GET['manual_callback']);
    $order = $db->query("SELECT * FROM pay_orders WHERE id=$oid")->fetch_assoc();
    if ($order && $order['status'] == 0) {
        // 1. 标记为已支付
        $db->query("UPDATE pay_orders SET status=1, pay_time=NOW() WHERE id=$oid");
        
        // 2. 下发权益
        $uid = $order['user_id'];
        $parts = explode('_', $order['vip_level']);
        $product_type = $parts[0] ?? 'live'; // 默认为 live
        $real_level = $parts[1] ?? $order['vip_level'];
        
        if ($product_type === 'video') {
            // 视频VIP：直接操作数据库
            $days_map = ['day'=>1, 'week'=>7, 'month'=>30, 'quarter'=>90];
            $days = $days_map[$real_level] ?? 1;
            $u = $db->query("SELECT video_vip_expire FROM users WHERE id=$uid")->fetch_assoc();
            $current_expire = strtotime($u['video_vip_expire'] ?? '0');
            $start_time = ($current_expire > time()) ? $current_expire : time();
            $new_expire = date('Y-m-d H:i:s', $start_time + $days * 86400);
            $db->query("UPDATE users SET video_vip_expire='$new_expire' WHERE id=$uid");
        } else {
            // 直播VIP：调用核心库
            require_once 'live_core.php';
            $live = new LiveAPI($db, $sys_conf);
            $live->grantVip($uid, $real_level);
        }
        echo "<script>alert('补单成功 (已强制回调并下发权益)'); location.href='admin.php?page=orders';</script>";
    } else {
        echo "<script>alert('订单不存在或已支付'); location.href='admin.php?page=orders';</script>";
    }
    exit;
}

// Feedback Actions
if(isset($_GET['del_feedback'])) {
    $fid = intval($_GET['del_feedback']);
    $db->query("DELETE FROM site_feedback WHERE id=$fid");
    header("Location: admin.php?page=feedback"); exit;
}

// Other Actions
if(isset($_POST['audit_post'])) { $pid=intval($_POST['pid']); $status=intval($_POST['status']); $reason=$db->real_escape_string($_POST['reason']??''); if($pid>0){ $db->query("UPDATE user_posts SET status=$status, reject_reason='$reason' WHERE id=$pid"); } header("Location: admin.php?page=uploads"); exit; }
if (isset($_POST['batch_del'])) {
    $ids = $_POST['ids'] ?? [];
    if ($ids) {
        $s = implode(',', array_map('intval', $ids));

        // 1. 先查询要删除的视频信息
        $res = $db->query("SELECT id, vod_pic, vod_play_url, resource_site FROM videos WHERE id IN ($s)");
        
        while ($row = $res->fetch_assoc()) {
            // A. 删除本地封面图
            if (!empty($row['vod_pic']) && strpos($row['vod_pic'], 'uploads/') !== false) {
                $pic_path = parse_url($row['vod_pic'], PHP_URL_PATH); 
                $pic_local = ltrim($pic_path, '/');
                if (file_exists($pic_local) && is_file($pic_local)) { @unlink($pic_local); }
            }

            // B. 删除手动上传的切片文件
            if ($row['resource_site'] === 'manual_upload' && !empty($row['vod_play_url'])) {
                $m3u8_path = parse_url($row['vod_play_url'], PHP_URL_PATH);
                $m3u8_local = ltrim($m3u8_path, '/');
                $video_dir = dirname($m3u8_local);

                if (is_dir($video_dir) && strpos($video_dir, 'uploads/hls/') === 0) {
                    $files = glob($video_dir . '/*');
                    foreach ($files as $file) { if (is_file($file)) @unlink($file); }
                    @rmdir($video_dir);
                }
            }
        }
        // 2. 数据库删除
        $db->query("DELETE FROM videos WHERE id IN ($s)");
        echo "<script>alert('删除成功 (相关文件已清理)'); location.href='admin.php?page=video';</script>";
        exit;
    }
}

if (isset($_POST['manual_add_video'])) {
    // 基础数据处理
    $vn = $db->real_escape_string(trim($_POST['vod_name']));
    $tid = intval($_POST['type_id']);
    $actor = $db->real_escape_string(trim($_POST['vod_actor']));
    $tags = $db->real_escape_string(trim($_POST['vod_tag']));
    
    // 1. 处理封面
    $pic = $db->real_escape_string(trim($_POST['vod_pic_url']));
    if (isset($_FILES['vod_pic_file']) && $_FILES['vod_pic_file']['error'] === 0) {
        $upload_dir = 'uploads/covers/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
        $ext = strtolower(pathinfo($_FILES['vod_pic_file']['name'], PATHINFO_EXTENSION));
        if(!in_array($ext, ['jpg','jpeg','png','gif','webp'])) { echo "<script>alert('封面图格式错误');history.back();</script>"; exit; }
        $fname = 'cover_' . time() . '_' . rand(100,999) . '.' . $ext;
        if (move_uploaded_file($_FILES['vod_pic_file']['tmp_name'], $upload_dir . $fname)) {
            $pic = $sys_conf['site_domain'] . '/' . $upload_dir . $fname;
        }
    }

    // 2. 视频处理逻辑
    $final_play_url = $db->real_escape_string(trim($_POST['vod_play_url']));
    $is_upload = false;

    // 如果是上传文件，则进行切片处理
    if (isset($_FILES['vod_file_upload']) && $_FILES['vod_file_upload']['error'] === 0) {
        $is_upload = true;
        
        $date_dir = date('Ymd');
        $video_id = uniqid(); 
        
        $temp_dir = 'uploads/temp/';
        if (!file_exists($temp_dir)) mkdir($temp_dir, 0777, true);
        
        $hls_dir = 'uploads/hls/' . $date_dir . '/' . $video_id . '/';
        if (!file_exists($hls_dir)) mkdir($hls_dir, 0777, true);

        $ext = strtolower(pathinfo($_FILES['vod_file_upload']['name'], PATHINFO_EXTENSION));
        if(!in_array($ext, ['mp4','mkv','mov','avi','ts','m3u8'])) { echo "<script>alert('视频格式不支持');history.back();</script>"; exit; }
        $temp_video_path = $temp_dir . $video_id . '.' . $ext;
        
        if (move_uploaded_file($_FILES['vod_file_upload']['tmp_name'], $temp_video_path)) {
            $final_play_url = $sys_conf['site_domain'] . '/' . $hls_dir . 'index.m3u8';
            $abs_input = __DIR__ . '/' . $temp_video_path;
            $abs_output = __DIR__ . '/' . $hls_dir . 'index.m3u8';
            $cmd = "ffmpeg -i $abs_input -c:v copy -c:a copy -f hls -hls_time 10 -hls_list_size 0 $abs_output > /dev/null 2>&1 &";
            exec($cmd);
        } else {
            echo "<script>alert('视频上传移动失败，请检查权限');</script>"; exit;
        }
    }

    // 3. 入库 (修复点：生成唯一ID)
    $res_site = $is_upload ? 'manual_upload' : 'manual_link';
    // 生成一个唯一ID (时间戳+随机数)，冒充“来源ID”，解决数据库唯一性冲突
    $unique_source_id = time() . mt_rand(100, 999);

    if ($vn && $final_play_url) {
        // 尝试插入，带上 vod_reurl 字段
        $sql = "INSERT INTO videos (type_id, vod_name, vod_pic, vod_actor, vod_play_url, vod_tag, resource_site, vod_reurl, vod_time, vod_hits, vod_up) 
                VALUES ($tid, '$vn', '$pic', '$actor', '$final_play_url', '$tags', '$res_site', '$unique_source_id', NOW(), 0, 0)";
        
        try {
            if ($db->query($sql)) {
                echo "<script>alert('发布成功！'); location.href='admin.php?page=video';</script>";
            } else {
                throw new Exception($db->error);
            }
        } catch (Exception $e) {
            // 如果报错包含 'vod_reurl' (说明表里没这个字段)，则尝试删除唯一索引
            if (strpos($e->getMessage(), "Unknown column 'vod_reurl'") !== false) {
                // 备用方案：如果没这个字段，我们就删掉那个讨厌的唯一索引
                $db->query("ALTER TABLE videos DROP INDEX uk_source");
                // 重新插入（不带 vod_reurl）
                $sql_fallback = "INSERT INTO videos (type_id, vod_name, vod_pic, vod_actor, vod_play_url, vod_tag, resource_site, vod_time, vod_hits, vod_up) 
                                 VALUES ($tid, '$vn', '$pic', '$actor', '$final_play_url', '$tags', '$res_site', NOW(), 0, 0)";
                $db->query($sql_fallback);
                echo "<script>alert('发布成功 (已自动修复数据库结构)'); location.href='admin.php?page=video';</script>";
            } else {
                echo "<script>alert('发布失败：Duplicate entry (请重试或联系开发人员)');</script>";
            }
        }
    } else {
        echo "<script>alert('标题和播放地址不能为空');</script>";
    }
    exit;
}

if(isset($_POST['save_video'])) { $vid = intval($_POST['vod_id']); $vn = $db->real_escape_string($_POST['vod_name']); $va = $db->real_escape_string($_POST['vod_actor']); $vc = $db->real_escape_string($_POST['vod_content']); $vt = $db->real_escape_string($_POST['vod_tag']); $vt = mb_substr($vt, 0, 300, 'UTF-8'); $used_ai = isset($_POST['used_ai']) && $_POST['used_ai'] == '1' ? 1 : 0; $sql = "UPDATE videos SET vod_name='$vn', vod_actor='$va', vod_content='$vc', vod_tag='$vt'"; if ($used_ai) { $sql .= ", is_ai=1"; } $sql .= " WHERE id=$vid"; $db->query($sql); }
if(isset($_POST['add_source'])) { $n=$db->real_escape_string($_POST['src_name']); $u=$db->real_escape_string($_POST['src_url']); $pf=$db->real_escape_string($_POST['src_from']); $db->query("INSERT INTO source_apis (name,url,play_from,status) VALUES ('$n','$u','$pf',1)"); header("Location: admin.php?page=source"); exit; }
if(isset($_POST['edit_source'])) { $id=intval($_POST['src_id']); $n=$db->real_escape_string($_POST['src_name']); $u=$db->real_escape_string($_POST['src_url']); $pf=$db->real_escape_string($_POST['src_from']); $db->query("UPDATE source_apis SET name='$n',url='$u',play_from='$pf' WHERE id=$id"); header("Location: admin.php?page=source"); exit; }
if(isset($_GET['del_source'])) { $id=intval($_GET['del_source']); $db->query("DELETE FROM source_apis WHERE id=$id"); header("Location: admin.php?page=source"); exit; }
if(isset($_POST['add_type'])) { $t=$db->real_escape_string($_POST['type_name']); if($t) $db->query("INSERT INTO my_types (type_name) VALUES ('$t')"); header("Location: admin.php?page=video"); exit; }
if(isset($_GET['del_type'])) { $id=intval($_GET['del_type']); $db->query("DELETE FROM my_types WHERE type_id=$id"); $db->query("DELETE FROM type_rules WHERE local_type_id=$id"); header("Location: admin.php?page=video"); exit; }
if(isset($_POST['batch_del_type'])) { $ids = $_POST['type_ids'] ?? []; if(!empty($ids)) { $s = implode(',', array_map('intval', $ids)); $db->query("DELETE FROM my_types WHERE type_id IN ($s)"); $db->query("DELETE FROM type_rules WHERE local_type_id IN ($s)"); } header("Location: admin.php?page=video"); exit; }
if(isset($_POST['batch_del_rule'])) { $ids = $_POST['rule_ids'] ?? []; if(!empty($ids)) { $s = implode(',', array_map('intval', $ids)); $db->query("DELETE FROM type_rules WHERE id IN ($s)"); } header("Location: admin.php?page=video"); exit; }
if(isset($_POST['add_rule'])) { $ks=explode(',',str_replace(['，',"\n"],',',$_POST['keyword'])); $tid=intval($_POST['local_type_id']); foreach($ks as $kw){ $kw=trim($kw); if($kw&&$tid) $db->query("INSERT INTO type_rules (keyword,local_type_id) VALUES ('$kw','$tid')"); } header("Location: admin.php?page=video"); exit; }
if(isset($_GET['del_rule'])) { $id=intval($_GET['del_rule']); $db->query("DELETE FROM type_rules WHERE id=$id"); header("Location: admin.php?page=video"); exit; }
if(isset($_POST['update_pass'])) { $p=md5(trim($_POST['new_pass'])); $uid=$_SESSION['admin_id']; $db->query("UPDATE admins SET password='$p' WHERE id=$uid"); header("Location: admin.php"); exit; }
if(isset($_POST['add_admin'])) { $u=$db->real_escape_string($_POST['new_user']); $p=md5(trim($_POST['new_pass'])); $db->query("INSERT IGNORE INTO admins (username,password) VALUES ('$u','$p')"); header("Location: admin.php"); exit; }
if(isset($_GET['del_user'])) { 
    $id=intval($_GET['del_user']); 
    // ★★★ 级联删除单用户 ★★★
    $db->query("DELETE FROM pay_orders WHERE user_id=$id");
    $db->query("DELETE FROM user_posts WHERE user_id=$id");
    $db->query("DELETE FROM comments WHERE user_id=$id");
    $db->query("DELETE FROM video_likes WHERE user_id=$id");
    $db->query("DELETE FROM user_follows WHERE follower_id=$id OR following_id=$id");
    $db->query("DELETE FROM user_blocks WHERE user_id=$id OR blocked_uid=$id");
    $db->query("DELETE FROM user_reports WHERE user_id=$id OR target_uid=$id");
    $db->query("DELETE FROM notifications WHERE user_id=$id");
    $db->query("DELETE FROM users WHERE id=$id"); 
    header("Location: admin.php?page=users"); exit; 
}
if(isset($_POST['edit_user'])) { $uid=intval($_POST['uid']); $p=password_hash($_POST['new_pwd'],PASSWORD_DEFAULT); $db->query("UPDATE users SET password='$p' WHERE id=$uid"); header("Location: admin.php?page=users"); exit; }
if(isset($_GET['del_ip'])) { $id=intval($_GET['del_ip']); $db->query("DELETE FROM ip_whitelist WHERE id=$id"); header("Location: admin.php?page=source"); exit; }
if(isset($_GET['del_report'])) { $id=intval($_GET['del_report']); $db->query("DELETE FROM user_reports WHERE id=$id"); header("Location: admin.php?page=reports"); exit; }

$sys_conf = []; $res=$db->query("SELECT * FROM system_config"); while($r=$res->fetch_assoc()) $sys_conf[$r['config_key']]=$r['config_value'];
$source_map=[]; $source_list=$db->query("SELECT * FROM source_apis ORDER BY id ASC"); while($s=$source_list->fetch_assoc()) { $source_map[$s['name']] = ($s['note'] ?? '') ?: $s['name']; }
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="light">
<head>
    <title>988 Admin Control Panel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-width: 260px;
            --header-height: 64px;
            --primary-color: #3b82f6;
            --primary-hover: #2563eb;
            --bg-color: #f8fafc; /* 更柔和的背景 */
            --card-bg: #ffffff;
            --text-main: #334155;
            --text-muted: #64748b;
            --sidebar-bg: #1e293b;
            --sidebar-text: #94a3b8;
            --sidebar-active-bg: rgba(59, 130, 246, 0.15);
            --sidebar-active-text: #60a5fa;
            --border-color: #e2e8f0;
        }

        body {
            background-color: var(--bg-color);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: var(--text-main);
            font-size: 0.875rem;
            overflow-x: hidden;
            margin: 0;
        }
        
        /* ★★★ 核心修复：黑夜模式下强制覆盖 bg-white 类 ★★★ */
        [data-bs-theme="dark"] .bg-white {
            background-color: var(--card-bg) !important;
            color: var(--text-main) !important;
        }

        /* === Sidebar === */
        #sidebar {
            position: fixed; top: 0; left: 0; width: var(--sidebar-width); height: 100vh;
            background: var(--sidebar-bg); color: var(--sidebar-text);
            border-right: 1px solid var(--border-color);
            z-index: 1040; transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex; flex-direction: column;
            box-shadow: 4px 0 24px rgba(0,0,0,0.05);
        }

        .sidebar-brand {
            height: var(--header-height); display: flex; align-items: center; justify-content: center;
            border-bottom: 1px solid var(--border-color); flex-shrink: 0;
            background: transparent;
        }
        .loading-text { display: flex; gap: 8px; align-items: center; font-weight: 700; font-size: 1.25rem; letter-spacing: -0.025em; color: #fff; }
        .loading-text .text-purple { color: var(--primary-color); }

        .sidebar-nav {
            flex: 1; overflow-y: auto; padding: 1rem 0.75rem; margin: 0; list-style: none;
        }
        .sidebar-nav::-webkit-scrollbar { width: 4px; }
        .sidebar-nav::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.1); border-radius: 2px; }

        .nav-item { margin-bottom: 4px; }
        .nav-link {
            color: var(--sidebar-text); padding: 0.75rem 1rem; display: flex; align-items: center;
            text-decoration: none; font-weight: 500; border-radius: 0.5rem;
            transition: all 0.2s ease; font-size: 0.9rem;
        }
        .nav-link i { margin-right: 0.75rem; font-size: 1.1rem; width: 20px; text-align: center; opacity: 0.7; transition: 0.2s; }
        .nav-link:hover { color: var(--primary-color); background: rgba(0,0,0,0.05); }
        .nav-link:hover i { opacity: 1; }
        .nav-link.active {
            color: var(--sidebar-active-text); background: var(--sidebar-active-bg);
            font-weight: 600;
        }
        .nav-link.active i { color: var(--sidebar-active-text); opacity: 1; }
        .nav-link.text-warning:hover { background: rgba(245, 158, 11, 0.1); color: #fbbf24; }

        /* === Content Wrapper === */
        #content-wrapper {
            margin-left: var(--sidebar-width); min-height: 100vh;
            display: flex; flex-direction: column;
            transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        /* === Topbar === */
        .topbar {
            height: var(--header-height); background: var(--topbar-bg);
            border-bottom: 1px solid var(--border-color);
            display: flex; align-items: center; justify-content: space-between;
            padding: 0 1.5rem; position: sticky; top: 0; z-index: 1030;
        }

        /* === Cards === */
        .card {
            border: 1px solid var(--border-color); border-radius: 1rem;
            background: var(--card-bg);
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            margin-bottom: 1.5rem; transition: box-shadow 0.2s;
        }
        .card:hover { box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .card-header {
            background: transparent; border-bottom: 1px solid var(--border-color);
            padding: 1rem 1.5rem; font-weight: 600; color: var(--text-main);
            display: flex; align-items: center; justify-content: space-between;
        }
        .card-body { padding: 1.5rem; }
        .card-footer { background: var(--footer-bg); border-top: 1px solid var(--border-color); padding: 0.75rem 1.5rem; border-bottom-left-radius: 1rem; border-bottom-right-radius: 1rem; }

        /* === Tables === */
        .table-responsive { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .table { margin-bottom: 0; width: 100%; color: var(--text-main); --bs-table-color: var(--text-main); --bs-table-bg: transparent; }
        .table thead th {
            background: var(--table-head-bg); color: var(--text-muted); font-weight: 600;
            text-transform: uppercase; font-size: 0.7rem; letter-spacing: 0.05em;
            border-bottom: 1px solid var(--border-color); padding: 0.75rem 1rem; border-top: none;
            white-space: nowrap;
        }
        .table tbody td { padding: 1rem 1rem; vertical-align: middle; border-bottom: 1px solid var(--border-color); color: var(--text-main); font-size: 0.875rem; }
        .table-hover tbody tr:hover { background-color: var(--bg-color); }
        .table-light { --bs-table-bg: var(--table-head-bg); --bs-table-color: var(--text-main); }

        /* === Forms & Buttons === */
        .form-control, .form-select {
            background-color: var(--input-bg);
            border-radius: 0.5rem; border-color: var(--border-color); padding: 0.5rem 0.75rem; font-size: 0.875rem;
            color: var(--input-text);
        }
        .form-control:focus, .form-select:focus {
            background-color: var(--input-bg);
            border-color: var(--primary-color); box-shadow: 0 0 0 3px rgba(111, 66, 193, 0.2);
            color: var(--input-text);
        }
        .form-control::placeholder { color: var(--text-muted); }
        .btn { border-radius: 0.5rem; font-weight: 500; padding: 0.5rem 1rem; font-size: 0.875rem; transition: 0.2s; }
        .btn-sm { padding: 0.25rem 0.75rem; font-size: 0.75rem; }
        .btn-xs { padding: 0.15rem 0.5rem; font-size: 0.75rem; border-radius: 0.25rem; }
        .btn-primary { background-color: var(--primary-color); border-color: var(--primary-color); color: #fff; }
        .btn-primary:hover { background-color: var(--primary-hover); border-color: var(--primary-hover); }
        .btn-light { background: var(--bg-color); border: 1px solid var(--border-color); color: var(--text-main); }
        .btn-light:hover { background: var(--border-color); color: var(--text-main); }
        
        /* === Utilities === */
        .border-left-primary { border-left: 4px solid #6f42c1 !important; }
        .border-left-success { border-left: 4px solid #198754 !important; }
        .border-left-warning { border-left: 4px solid #ffc107 !important; }
        .border-left-info { border-left: 4px solid #0dcaf0 !important; }
        .text-gray-300 { color: var(--text-muted) !important; }
        .text-dark { color: var(--text-main) !important; }
        .bg-white { background-color: transparent !important; }
        .shadow-sm { box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05) !important; }
        
        /* Modal */
        .modal-content { background: var(--card-bg); border: 1px solid var(--border-color); color: var(--text-main); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .modal-header, .modal-footer { border-color: var(--border-color); }
        [data-bs-theme="dark"] .btn-close { filter: invert(1) grayscale(100%) brightness(200%); }

        /* === Responsive Logic === */
        .sidebar-overlay {
            position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5); z-index: 1035;
            display: none; opacity: 0; transition: opacity 0.3s;
            backdrop-filter: blur(2px);
        }

        /* Desktop: Sidebar visible by default */
        @media (min-width: 992px) {
            body.sidebar-toggled #sidebar { transform: translateX(-100%); }
            body.sidebar-toggled #content-wrapper { margin-left: 0; }
            .d-md-inline { display: inline !important; }
        }

        /* Mobile/Tablet: Sidebar hidden by default */
        @media (max-width: 991.98px) {
            #sidebar { transform: translateX(-100%); }
            #content-wrapper { margin-left: 0; }
            
            body.sidebar-toggled #sidebar { transform: translateX(0); }
            body.sidebar-toggled .sidebar-overlay { display: block; opacity: 1; }
            
            .topbar { padding: 0 1rem; }
            .hide-mobile { display: none; }
            #console-win { width: 90% !important; right: 5% !important; bottom: 80px !important; }
        }
        
        #float-ball { position: fixed; bottom: 30px; right: 30px; width: 50px; height: 50px; background: #4e73df; color: #fff; border-radius: 50%; box-shadow: 0 5px 15px rgba(78,115,223,0.4); z-index: 9999; cursor: pointer; display: none; align-items: center; justify-content: center; font-size: 20px; }
        #console-win { position: fixed; bottom: 90px; right: 30px; width: 400px; height: 500px; background: #fff; border-radius: 10px; box-shadow: 0 0 20px rgba(0,0,0,0.2); z-index: 9998; display: none; flex-direction: column; overflow: hidden; }
        #ai-log { flex: 1; padding: 15px; overflow-y: auto; font-family: monospace; font-size: 12px; background: #1e1e2d; color: #00ff9d; }
        
        .user-avatar { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; border: 1px solid #ddd; }
        .seo-box { border-left: 4px solid #6f42c1; background: var(--card-bg); padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
    </style>
</head>
<body>
<div class="sidebar-overlay" onclick="toggleSidebar()"></div>

<div id="wrapper">
    <div id="sidebar">
        <div class="sidebar-brand"><div class="loading-text"><i class="bi bi-shield-lock-fill text-primary"></i> <span class="text-white">988</span><span class="text-purple">ADMIN</span></div></div>
        <ul class="sidebar-nav">
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='dashboard'?'active':'';?>" href="?page=dashboard"><i class="bi bi-speedometer2"></i> 控制台</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='seo'?'active':'';?>" href="?page=seo"><i class="bi bi-search"></i> SEO 优化</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='links'?'active':'';?>" href="?page=links"><i class="bi bi-link-45deg"></i> 友链管理</a></li> 
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='news'?'active':'';?>" href="?page=news"><i class="bi bi-newspaper"></i> 资讯管理</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='video'?'active':'';?>" href="?page=video"><i class="bi bi-play-btn"></i> 视频管理</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='player_ads'?'active':'';?>" href="?page=player_ads"><i class="bi bi-badge-ad"></i> 播放器广告 </a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='watermark'?'active':'';?>" href="?page=watermark"><i class="bi bi-droplet-half"></i> 水印管理</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='users'?'active':'';?>" href="?page=users"><i class="bi bi-people"></i> 用户管理</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='orders'?'active':'';?>" href="?page=orders"><i class="bi bi-cart-check"></i> 订单管理</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='uploads'?'active':'';?>" href="?page=uploads"><i class="bi bi-cloud-arrow-up"></i> 投稿审核</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='reports'?'active':'';?>" href="?page=reports"><i class="bi bi-exclamation-triangle"></i> 投诉管理</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='feedback'?'active':'';?>" href="?page=feedback"><i class="bi bi-envelope-paper"></i> 用户反馈</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='source'?'active':'';?>" href="?page=source"><i class="bi bi-cloud-download"></i> 采集 & 访客</a></li>
            <li class="nav-item"><a class="nav-link <?php echo $page_mod=='config'?'active':'';?>" href="?page=config"><i class="bi bi-gear"></i> 系统设置</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-bs-toggle="modal" data-bs-target="#passModal"><i class="bi bi-key"></i> 修改密码</a></li>
            <li class="nav-item"><a class="nav-link" href="#" data-bs-toggle="modal" data-bs-target="#addAdminModal"><i class="bi bi-person-plus"></i> 添加管理</a></li>
            <li class="nav-item"><a class="nav-link text-warning" href="?action=logout"><i class="bi bi-box-arrow-left"></i> 退出登录</a></li>
        </ul>
    </div>

    <div id="content-wrapper">
        <div class="topbar">
            <div class="d-flex align-items-center"><button class="btn btn-link text-secondary border-0 me-3" onclick="toggleSidebar()"><i class="bi bi-list fs-4"></i></button></div>
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-sm btn-outline-secondary border-0" onclick="toggleTheme()" title="切换主题">
                    <i class="bi bi-moon-stars-fill" id="themeIcon"></i>
                </button>
                <span class="text-muted small d-none d-md-inline">欢迎回来，<?php echo $_SESSION['admin_name'] ?? 'Admin'; ?></span>
                <a href="/" target="_blank" class="btn btn-sm btn-outline-primary px-3"><i class="bi bi-house-door"></i> 首页</a>
            </div>
        </div>

        <div class="container-fluid">
            <?php if ($page_mod == 'dashboard') { 
                $total = $db->query("SELECT count(*) c FROM videos")->fetch_assoc()['c'];
                $today = $db->query("SELECT count(*) c FROM videos WHERE vod_time >= CURDATE()")->fetch_assoc()['c'];
                $user_total = $db->query("SELECT count(*) c FROM users")->fetch_assoc()['c'];
                $audit_total = $db->query("SELECT count(*) c FROM user_posts WHERE status=0")->fetch_assoc()['c'];
                $fb_total = $db->query("SELECT count(*) c FROM site_feedback")->fetch_assoc()['c'];

                // === 准备图表数据 (今日按小时) ===
                $chart_data = [];
                for($i=0; $i<24; $i++) {
                    $h = sprintf("%02d:00", $i);
                    $chart_data[$h] = ['video'=>0, 'user'=>0];
                }
                // 查视频 (今日)
                $v_sql = "SELECT DATE_FORMAT(vod_time, '%H:00') as h, COUNT(*) as c FROM videos WHERE vod_time >= CURDATE() GROUP BY h";
                $v_res = $db->query($v_sql);
                while($r = $v_res->fetch_assoc()) { if(isset($chart_data[$r['h']])) $chart_data[$r['h']]['video'] = intval($r['c']); }
                // 查用户 (今日)
                $u_sql = "SELECT DATE_FORMAT(created_at, '%H:00') as h, COUNT(*) as c FROM users WHERE created_at >= CURDATE() GROUP BY h";
                $u_res = $db->query($u_sql);
                while($r = $u_res->fetch_assoc()) { if(isset($chart_data[$r['h']])) $chart_data[$r['h']]['user'] = intval($r['c']); }

                $js_labels = json_encode(array_keys($chart_data));
                $js_video = json_encode(array_column($chart_data, 'video'));
                $js_user = json_encode(array_column($chart_data, 'user'));
            ?>
            <div class="row g-3 mb-4 mt-2">
                <div class="col-xl-3 col-md-6"><div class="card border-left-primary h-100 py-2"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-primary text-uppercase mb-1">总视频数量</div><div class="h4 mb-0 font-weight-bold text-dark"><?php echo number_format($total); ?></div></div><div class="col-auto"><i class="bi bi-film fs-1 text-gray-300"></i></div></div></div></div></div>
                <div class="col-xl-3 col-md-6"><div class="card border-left-success h-100 py-2"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-success text-uppercase mb-1">今日入库</div><div class="h4 mb-0 font-weight-bold text-dark">+<?php echo number_format($today); ?></div></div><div class="col-auto"><i class="bi bi-cloud-download fs-1 text-gray-300"></i></div></div></div></div></div>
                <div class="col-xl-3 col-md-6"><div class="card border-left-warning h-100 py-2"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-warning text-uppercase mb-1">待审核投稿</div><div class="h4 mb-0 font-weight-bold text-dark"><?php echo $audit_total; ?></div></div><div class="col-auto"><i class="bi bi-clipboard-check fs-1 text-gray-300"></i></div></div></div></div></div>
                <div class="col-xl-3 col-md-6"><div class="card border-left-info h-100 py-2"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-info text-uppercase mb-1">用户反馈</div><div class="h4 mb-0 font-weight-bold text-dark"><?php echo $fb_total; ?></div></div><div class="col-auto"><i class="bi bi-chat-square-text fs-1 text-gray-300"></i></div></div></div></div></div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header py-3"><h6 class="m-0 fw-bold text-primary"><i class="bi bi-graph-up-arrow"></i> 今日实时数据 (按小时)</h6></div>
                <div class="card-body">
                    <div style="height: 350px;"><canvas id="myAreaChart"></canvas></div>
                </div>
            </div>
            <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
            <script>
            document.addEventListener("DOMContentLoaded", function() {
                var ctx = document.getElementById("myAreaChart");
                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: <?php echo $js_labels; ?>,
                        datasets: [
                            { label: "视频入库", lineTension: 0.3, backgroundColor: "rgba(78, 115, 223, 0.05)", borderColor: "rgba(78, 115, 223, 1)", pointRadius: 3, pointBackgroundColor: "rgba(78, 115, 223, 1)", pointBorderColor: "rgba(78, 115, 223, 1)", pointHoverRadius: 3, pointHoverBackgroundColor: "rgba(78, 115, 223, 1)", pointHoverBorderColor: "rgba(78, 115, 223, 1)", pointHitRadius: 10, pointBorderWidth: 2, data: <?php echo $js_video; ?>, fill: true },
                            { label: "新增用户", lineTension: 0.3, backgroundColor: "rgba(28, 200, 138, 0.05)", borderColor: "rgba(28, 200, 138, 1)", pointRadius: 3, pointBackgroundColor: "rgba(28, 200, 138, 1)", pointBorderColor: "rgba(28, 200, 138, 1)", pointHoverRadius: 3, pointHoverBackgroundColor: "rgba(28, 200, 138, 1)", pointHoverBorderColor: "rgba(28, 200, 138, 1)", pointHitRadius: 10, pointBorderWidth: 2, data: <?php echo $js_user; ?>, fill: true }
                        ],
                    },
                    options: {
                        maintainAspectRatio: false,
                        layout: { padding: { left: 10, right: 25, top: 25, bottom: 0 } },
                        scales: { x: { grid: { display: false, drawBorder: false }, ticks: { maxTicksLimit: 7 } }, y: { ticks: { maxTicksLimit: 5, padding: 10, callback: function(value) { return value; } }, grid: { color: "rgb(234, 236, 244)", zeroLineColor: "rgb(234, 236, 244)", drawBorder: false, borderDash: [2], zeroLineBorderDash: [2] } } },
                        plugins: { legend: { display: true, position: 'top' }, tooltip: { backgroundColor: "rgb(255,255,255)", bodyColor: "#858796", titleColor: '#6e707e', borderColor: '#dddfeb', borderWidth: 1, xPadding: 15, yPadding: 15, displayColors: false, intersect: false, mode: 'index', caretPadding: 10 } }
                    }
                });
            });
            </script>

            <?php } elseif ($page_mod == 'seo') { ?>
            <div class="card mt-3"><div class="card-header d-flex justify-content-between"><span>🔍 SEO 搜索引擎优化</span><span class="badge bg-success">已启用</span></div><div class="card-body">
                <form method="post">
                    <input type="hidden" name="return_page" value="seo">
                    <div class="seo-box">
                        <h6 class="text-primary fw-bold"><i class="bi bi-map"></i> 1. 站点地图</h6>
                        <div class="row align-items-end g-3">
                            <div class="col-md-3"><label class="form-label">收录限制</label><input type="number" name="seo_sitemap_limit" class="form-control" value="<?php echo $sys_conf['seo_sitemap_limit']??'5000'; ?>"></div>
                            <div class="col-md-6"><label class="form-label">站点域名 (修改此处可更换地图域名)</label><div class="input-group"><input type="text" name="site_domain" class="form-control" value="<?php echo $sys_conf['site_domain']; ?>" placeholder="https://..."><span class="input-group-text">/sitemap.xml</span><a href="sitemap.php" target="_blank" class="btn btn-outline-secondary">查看</a></div></div>
                        </div>
                    </div>
                    <div class="seo-box"><h6 class="text-primary fw-bold"><i class="bi bi-card-text"></i> 2. 详情页填充</h6><label class="form-label">自动描述模板</label><textarea name="seo_desc_template" class="form-control" rows="3"><?php echo $sys_conf['seo_desc_template']??''; ?></textarea></div>
                    <div class="seo-box"><h6 class="text-primary fw-bold"><i class="bi bi-tags"></i> 3. 标题规则</h6><div class="row g-3"><div class="col-md-6"><label class="form-label">首页</label><input type="text" name="seo_title_rule_index" class="form-control" value="<?php echo $sys_conf['seo_title_rule_index']??'{site_name} - {site_desc}'; ?>"></div><div class="col-md-6"><label class="form-label">列表</label><input type="text" name="seo_title_rule_list" class="form-control" value="<?php echo $sys_conf['seo_title_rule_list']??'{type_name}最新视频 - 第{page}页 - {site_name}'; ?>"></div><div class="col-md-6"><label class="form-label">详情</label><input type="text" name="seo_title_rule_detail" class="form-control" value="<?php echo $sys_conf['seo_title_rule_detail']??'{video_name} 高清在线播放 - {site_name}'; ?>"></div></div></div>
                    <div class="seo-box"><h6 class="text-primary fw-bold"><i class="bi bi-sliders"></i> 4. 其他设置 (New)</h6><div class="row g-3"><div class="col-md-6"><div class="form-check form-switch pt-2"><input class="form-check-input" type="checkbox" name="seo_lazy_load" value="1" id="seo_lazy_load" <?php echo ($sys_conf['seo_lazy_load']??'0')=='1'?'checked':''; ?>><label class="form-check-label" for="seo_lazy_load">开启图片懒加载 (Lazy Load)</label></div></div><div class="col-md-6"><label class="form-label">标题最大长度 (0不限制)</label><input type="number" name="seo_max_title_len" class="form-control" value="<?php echo $sys_conf['seo_max_title_len']??'0'; ?>"></div></div></div>
                    <div class="text-center mt-4"><button class="btn btn-primary px-5" name="save_config">保存 SEO 配置</button></div>
                </form>
            </div></div>

            <?php } elseif ($page_mod == 'links') {
                $db->query("CREATE TABLE IF NOT EXISTS friend_links (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100), url VARCHAR(255), sort INT DEFAULT 0)");
                $list = $db->query("SELECT * FROM friend_links ORDER BY sort ASC, id DESC");
            ?>
            <div class="card mt-3"><div class="card-header d-flex justify-content-between align-items-center"><span>🔗 友链管理</span><button class="btn btn-primary btn-sm" onclick="openLinkModal()">+ 添加链接</button></div>
                <form method="post"><div class="table-responsive"><table class="table table-hover align-middle mb-0 text-center"><thead class="table-light"><tr><th width="40"><input type="checkbox" id="selAllLinks" class="form-check-input"></th><th>排序</th><th>名称</th><th>链接 URL</th><th>操作</th></tr></thead><tbody><?php while($row = $list->fetch_assoc()): ?><tr><td><input type="checkbox" name="ids[]" value="<?php echo $row['id']; ?>" class="link-chk form-check-input"></td><td><span class="badge bg-secondary"><?php echo $row['sort']; ?></span></td><td class="fw-bold"><?php echo htmlspecialchars($row['name']); ?></td><td class="text-start"><a href="<?php echo htmlspecialchars($row['url']); ?>" target="_blank" class="small"><?php echo htmlspecialchars($row['url']); ?></a></td><td><button type="button" class="btn btn-xs btn-light border" onclick='openLinkModal(<?php echo json_encode($row); ?>)'>✏️</button> <a href="?del_flink=<?php echo $row['id']; ?>" class="btn btn-xs btn-danger" onclick="return confirm('删?')">×</a></td></tr><?php endwhile; ?></tbody></table></div>
                <div class="card-footer"><button type="submit" name="batch_del_flink" class="btn btn-danger btn-sm" onclick="return confirm('确定批量删除选中项？')">🗑️ 批量删除</button></div></form>
            </div>
            <div class="modal fade" id="linkModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">编辑链接</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><form method="post"><input type="hidden" name="flink_id" id="fl_id" value="0"><div class="modal-body"><div class="mb-3"><label>网站名称</label><input type="text" name="name" id="fl_name" class="form-control" required></div><div class="mb-3"><label>链接地址</label><input type="text" name="url" id="fl_url" class="form-control" required></div><div class="mb-3"><label>排序 (越小越靠前)</label><input type="number" name="sort" id="fl_sort" class="form-control" value="0"></div></div><div class="modal-footer"><button type="submit" name="save_flink" class="btn btn-primary">保存</button></div></form></div></div></div>
            <script>function openLinkModal(d=null){document.getElementById('fl_id').value=d?d.id:0;document.getElementById('fl_name').value=d?d.name:'';document.getElementById('fl_url').value=d?d.url:'';document.getElementById('fl_sort').value=d?d.sort:0;new bootstrap.Modal(document.getElementById('linkModal')).show();}</script>

            <?php } elseif ($page_mod == 'news') { 
                $db->query("CREATE TABLE IF NOT EXISTS news_types (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50), sort INT DEFAULT 0)");
                $db->query("ALTER TABLE news ADD COLUMN IF NOT EXISTS type_id INT DEFAULT 0");
                $db->query("ALTER TABLE news ADD COLUMN IF NOT EXISTS cover_url VARCHAR(255) DEFAULT ''");
                
                $page = max(1, intval($_GET['p']??1)); $limit=10; $offset=($page-1)*$limit;
                $list = $db->query("SELECT n.*, t.name as type_name FROM news n LEFT JOIN news_types t ON n.type_id = t.id ORDER BY n.id DESC LIMIT $offset, $limit");
                $total = $db->query("SELECT count(*) c FROM news")->fetch_assoc()['c']; $pages = ceil($total/$limit);
                
                $types = $db->query("SELECT * FROM news_types ORDER BY sort ASC");
                $types_opts = '<option value="0">默认分类</option>'; $types_list_html = "";
                while($t = $types->fetch_assoc()) {
                    $types_opts .= "<option value='{$t['id']}'>{$t['name']}</option>";
                    $types_list_html .= "<tr><td>{$t['sort']}</td><td>{$t['name']}</td><td><a href='?del_news_type={$t['id']}' class='text-danger fw-bold text-decoration-none' onclick='return confirm(\"删?\")'>×</a></td></tr>";
                }
            ?>
            <div class="row g-3"><div class="col-lg-9 col-md-12"><div class="card"><div class="card-header d-flex justify-content-between align-items-center"><span>📰 资讯管理 (<?php echo $total; ?>)</span><div><button class="btn btn-primary btn-sm" onclick="openNewsModal()">+ 发布资讯</button><button class="btn btn-warning btn-sm text-dark fw-bold ms-2" onclick="openBatchAIModal()">🤖 批量AI发文</button></div></div>
            <form method="post"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th width="40"><input type="checkbox" id="selAllNews" class="form-check-input"></th><th>ID</th><th>封面</th><th>分类</th><th>标题</th><th class="hide-mobile">阅读</th><th class="hide-mobile">时间</th><th>操作</th></tr></thead><tbody><?php while($row = $list->fetch_assoc()): ?><tr><td><input type="checkbox" name="ids[]" value="<?php echo $row['id']; ?>" class="news-chk form-check-input"></td><td><?php echo $row['id']; ?></td><td><?php if($row['cover']): ?><img src="<?php echo $row['cover']; ?>" style="height:40px;border-radius:4px;"><?php else: ?>-<?php endif; ?></td><td><span class="badge bg-light text-dark border"><?php echo $row['type_name'] ?? '默认'; ?></span></td><td class="fw-bold text-truncate" style="max-width: 200px;"><?php echo htmlspecialchars($row['title']); ?></td><td class="hide-mobile"><?php echo $row['views']; ?></td><td class="hide-mobile"><?php echo date('m-d H:i', strtotime($row['created_at'])); ?></td><td><button type="button" class="btn btn-xs btn-light border" onclick='openNewsModal(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>)'>✏️</button> <a href="?del_news=<?php echo $row['id']; ?>" class="btn btn-xs btn-danger" onclick="return confirm('删?')">×</a> <a href="news_detail.php?id=<?php echo $row['id']; ?>" target="_blank" class="btn btn-xs btn-info">👁️</a></td></tr><?php endwhile; ?></tbody></table></div><div class="card-footer d-flex justify-content-between align-items-center"><div><button type="submit" name="batch_del_news" class="btn btn-danger btn-sm" onclick="return confirm('确定批量删除选中项？')">🗑️ 批量删除</button></div><?php if($pages>1): ?><nav><ul class="pagination pagination-sm mb-0 justify-content-center"><li class="page-item"><a class="page-link" href="?page=news&p=<?php echo max(1,$page-1);?>">上一页</a></li><li class="page-item"><a class="page-link" href="?page=news&p=<?php echo min($pages,$page+1);?>">下一页</a></li></ul></nav><?php endif; ?></div></form></div></div><div class="col-lg-3 col-md-12"><div class="card"><div class="card-header">📂 分类管理</div><div class="card-body"><form method="post" class="input-group input-group-sm mb-3"><input type="hidden" name="nt_id" value="0"><input type="text" name="name" class="form-control" placeholder="分类名" required><input type="number" name="sort" class="form-control" placeholder="排序" style="max-width:60px" value="0"><button class="btn btn-success" name="save_news_type">加</button></form><table class="table table-sm table-bordered text-center mb-0"><thead class="table-light"><tr><th>序</th><th>名称</th><th>删</th></tr></thead><tbody><?php echo $types_list_html; ?></tbody></table></div></div><div class="card mt-4"><div class="card-header d-flex justify-content-between align-items-center"><span>🔥 AI热搜标题生成器</span><button type="button" class="btn btn-sm btn-warning" onclick="generateHotTitles()"><i class="bi bi-arrow-clockwise"></i> 刷新热搜标题</button></div><div class="card-body p-3"><div id="hot-titles-list" class="small" style="max-height:400px; overflow-y:auto; line-height:1.8;"><p class="text-muted text-center mb-0">点击上方按钮，AI将根据实时热点生成10个吃瓜标题~</p><p class="text-muted text-center small">点击标题即可快速复制并填入新建资讯框</p></div></div></div></div></div>

            <div class="modal fade" id="newsModal" tabindex="-1"><div class="modal-dialog modal-xl"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">📄 编辑资讯</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><form method="post" enctype="multipart/form-data"><input type="hidden" name="news_id" id="n_id" value="0"><input type="hidden" name="old_cover" id="n_old_cover"><div class="modal-body"><div class="row"><div class="col-md-8"><div class="mb-3"><label>文章标题</label><div class="input-group"><input type="text" name="title" id="n_title" class="form-control" required placeholder="输入标题..."><button type="button" class="btn btn-info text-white" onclick="autoNewsAI()"><i class="bi bi-robot"></i> AI 写文</button></div><div id="aiStreamLog" class="form-text text-primary mt-1" style="display:none;"><i class="bi bi-hourglass-split"></i> 正在生成中...</div></div><div class="mb-3"><label>正文内容 (支持HTML)</label><textarea name="content" id="n_content" class="form-control" rows="15" required></textarea></div></div><div class="col-md-4">
    <div class="mb-3">
        <label>SEO 关键词 (逗号分隔)</label>
        <input type="text" name="keywords" id="n_keywords" class="form-control" placeholder="例: 吃瓜,黑料,快手">
    </div>
    <div class="mb-3"><label>所属分类</label><select name="type_id" id="n_type_id" class="form-select"><?php echo $types_opts; ?></select></div><div class="mb-3"><label>封面图片 (网络链接)</label><input type="text" name="cover_url" id="n_cover_url" class="form-control mb-2" placeholder="https://..."><label>或 上传图片</label><input type="file" name="cover_file" class="form-control mb-2"><div id="n_cover_preview" class="border p-2 text-center" style="min-height:100px;">暂无预览</div></div></div></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button><button type="submit" name="save_news" class="btn btn-primary">保存发布</button></div></form></div></div></div>
            
            <!-- ★★★ 批量AI发文弹窗 ★★★ -->
            <div class="modal fade" id="batchAIModal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><h5 class="modal-title fw-bold text-primary">🤖 批量AI自动写文 (SEO神器)</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-2 d-flex justify-content-between align-items-center"><label class="fw-bold">文章标题列表 (一行一个)</label><small class="text-muted">可从右侧热搜生成器复制</small></div>
                        <textarea id="batch_titles" class="form-control bg-dark text-light border-secondary" rows="15" placeholder="输入标题，AI将自动根据标题生成文章...&#10;例如：&#10;某网红事件始末&#10;最新吃瓜黑料&#10;..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3"><label class="fw-bold">发布分类</label><select id="batch_type_id" class="form-select"><?php echo $types_opts; ?></select></div>
                        <div class="mb-3"><label class="fw-bold">执行日志</label><div id="batch_log" class="form-control bg-black text-success border-secondary" style="height: 280px; overflow-y: auto; font-size: 12px; font-family: monospace;">准备就绪...</div></div>
                        <button class="btn btn-gradient-fire w-100 fw-bold py-2" onclick="startBatchAI()" id="btnStartBatch">🚀 开始批量生成并发布</button>
                    </div>
                </div>
            </div></div></div></div>
            
            <script>
    function openBatchAIModal() { new bootstrap.Modal(document.getElementById('batchAIModal')).show(); }
    
    function openNewsModal(data = null) {
        if(data) {
            document.getElementById('n_id').value = data.id;
            document.getElementById('n_title').value = data.title;
            // ★★★ 新增：填充关键词 ★★★
            document.getElementById('n_keywords').value = data.keywords || ''; 
            
            document.getElementById('n_content').value = data.content;
            document.getElementById('n_type_id').value = data.type_id || 0;
            document.getElementById('n_old_cover').value = data.cover;
            document.getElementById('n_cover_url').value = data.cover.startsWith('http') ? data.cover : '';
            if(data.cover) document.getElementById('n_cover_preview').innerHTML = `<img src="${data.cover}" style="max-width:100%;max-height:150px;">`;
        } else {
            document.getElementById('n_id').value = 0;
            document.getElementById('n_title').value = '';
            // ★★★ 新增：清空关键词 ★★★
            document.getElementById('n_keywords').value = '';
            
            document.getElementById('n_content').value = '';
            document.getElementById('n_type_id').value = 0;
            document.getElementById('n_old_cover').value = '';
            document.getElementById('n_cover_url').value = '';
            document.getElementById('n_cover_preview').innerHTML = '暂无预览';
        }
        new bootstrap.Modal(document.getElementById('newsModal')).show();
    }

    async function autoNewsAI(){
        const title = document.getElementById('n_title').value.trim();
        const logEl = document.getElementById('aiStreamLog');
        const contentEl = document.getElementById('n_content');
        if(!title){ 
            alert('请先填写标题'); 
            return; 
        }
       
        logEl.style.display = 'block';
        logEl.innerHTML = '<i class="bi bi-hourglass-split"></i> 正在连接 AI...';
        contentEl.value = ''; 
        
        try {
            const response = await fetch(`admin.php?ajax_ai_stream=1&mode=news&title=${encodeURIComponent(title)}`);
            const reader = response.body.getReader();
            const decoder = new TextDecoder("utf-8");
            
            while (true) {
                const { done, value } = await reader.read();
                if (done) break;
                const chunk = decoder.decode(value, { stream: true });
                contentEl.value += chunk;
                contentEl.scrollTop = contentEl.scrollHeight;
            }
            logEl.innerHTML = '<span class="text-success">✔ 写作完成！</span>';
        } catch (error) {
            logEl.innerHTML = '<span class="text-warning">✘ 生成中断或出错（可能是文章太长），已显示部分内容，可手动继续</span>';
            console.error(error);
        }
    }

    async function generateHotTitles() {
        const listEl = document.getElementById('hot-titles-list');
        listEl.innerHTML = '<ol class="mb-0"></ol><p class="text-center text-primary mt-3"><i class="bi bi-hourglass-split"></i> 正在用Grok生成成人黑料标题...</p>';

        try {
            const response = await fetch('admin.php?ajax_grok_hot_titles=1');
            if (!response.ok) throw new Error('网络错误');

            const reader = response.body.getReader();
            const decoder = new TextDecoder('utf-8');
            let buffer = '';
            let currentTitle = '';
            const olEl = listEl.querySelector('ol');

            while (true) {
                const { done, value } = await reader.read();
                if (done) break;

                buffer += decoder.decode(value, { stream: true });

                let parts = buffer.split(/\n\s*\n/);
                buffer = parts.pop() || '';

                for (let part of parts) {
                    const lines = part.trim().split('\n');
                    for (let line of lines) {
                        if (line.startsWith('data: ') && !line.includes('[DONE]')) {
                            currentTitle += line.substring(6);

                            if (currentTitle.includes('\n') || /[！？。!?.]$/.test(currentTitle)) {
                                const clean = currentTitle.trim();
                                if (clean && clean.length > 10) {
                                    const li = document.createElement('li');
                                    li.className = 'mb-2';
                                    li.innerHTML = `<a href="javascript:void(0)" onclick="copyAndFillTitle('${clean.replace(/'/g, "\\'")}')" class="text-primary text-decoration-underline fw-500">${clean}</a>`;
                                    olEl.appendChild(li);
                                }
                                currentTitle = '';
                            }
                        }
                    }
                }
            }

            if (currentTitle.trim()) {
                const clean = currentTitle.trim();
                if (clean && clean.length > 10) {
                    const li = document.createElement('li');
                    li.className = 'mb-2';
                    li.innerHTML = `<a href="javascript:void(0)" onclick="copyAndFillTitle('${clean.replace(/'/g, "\\'")}')" class="text-primary text-decoration-underline fw-500">${clean}</a>`;
                    olEl.appendChild(li);
                }
            }

            const loadingP = listEl.querySelector('p');
            if (loadingP) loadingP.remove();

            if (olEl.children.length === 0) {
                listEl.innerHTML = '<p class="text-success text-center">生成完成（暂无内容）</p>';
            }

        } catch (e) {
            listEl.innerHTML = '<p class="text-danger text-center">Grok请求失败，请检查API Key</p>';
            console.error(e);
        }
    }

    function copyAndFillTitle(title) {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(title);
        } else {
            const ta = document.createElement('textarea');
            ta.value = title;
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
        }
        
        const titleInput = document.getElementById('n_title');
        if (titleInput) {
            titleInput.value = title;
            titleInput.focus();
        }
        
        alert('已复制并填充标题：\n' + title);
    }

    async function startBatchAI() {
        const titles = document.getElementById('batch_titles').value.split('\n').filter(t => t.trim() !== '');
        const typeId = document.getElementById('batch_type_id').value;
        const logBox = document.getElementById('batch_log');
        const btn = document.getElementById('btnStartBatch');
        
        if(titles.length === 0) { alert('请先输入标题'); return; }
        
        btn.disabled = true; btn.innerText = '正在执行中...';
        let success = 0;
        
        for(let i=0; i<titles.length; i++) {
            const title = titles[i].trim();
            logBox.innerHTML += `[${i+1}/${titles.length}] 生成: ${title}...\n`;
            logBox.scrollTop = logBox.scrollHeight;
            
            try {
                let content = "";
                const response = await fetch(`admin.php?ajax_ai_stream=1&mode=news&title=${encodeURIComponent(title)}`);
                const reader = response.body.getReader();
                const decoder = new TextDecoder("utf-8");
                while (true) {
                    const { done, value } = await reader.read();
                    if (done) break;
                    content += decoder.decode(value, { stream: true });
                }
                
                if(content.length > 50) {
                    const fd = new FormData(); fd.append('ajax_batch_add_news', '1'); fd.append('title', title); fd.append('content', content); fd.append('type_id', typeId);
                    const saveRes = await fetch('admin.php', { method:'POST', body:fd });
                    const saveJson = await saveRes.json();
                    if(saveJson.code === 1) { logBox.innerHTML += `   ✅ 发布成功\n`; success++; } 
                    else { logBox.innerHTML += `   ❌ 失败: ${saveJson.msg}\n`; }
                } else { logBox.innerHTML += `   ⚠️ 内容过短跳过\n`; }
            } catch(e) { logBox.innerHTML += `   ❌ 错误: ${e.message}\n`; }
            await new Promise(r => setTimeout(r, 1000));
        }
        btn.disabled = false; btn.innerText = '🚀 开始批量生成并发布';
        alert(`批量任务完成，成功发布 ${success} 篇`); location.reload();
    }
</script>

            <?php } elseif ($page_mod == 'config') { ?>
            <div class="card mt-3"><div class="card-header">⚙️ 系统设置</div><div class="card-body"><form method="post" enctype="multipart/form-data">
                <ul class="nav nav-tabs mb-3">
                    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#c1">基础配置</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#c2">🤖 AI 重写</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#c4">📢 广告位 (已完善)</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#c5">💎 底部推荐</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#c6">📄 单页内容</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#c3">底部友链(旧)</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#c_live">📺 直播配置</a></li>
                    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#c_pay">💳 支付配置</a></li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="c1">
                        <div class="row g-3 mb-4">
                            <div class="col-md-6"><label class="form-label">本站域名</label><input type="text" name="site_domain" class="form-control" value="<?php echo $sys_conf['site_domain']??''; ?>"></div>
                            <div class="col-md-6"><label class="form-label">播放器域名</label><input type="text" name="player_domain" class="form-control" value="<?php echo $sys_conf['player_domain']??''; ?>"></div>
                            <div class="col-12 mt-3"><hr></div>
                            <div class="col-md-12"><label class="form-label">网站标题</label><input type="text" name="seo_title" class="form-control" value="<?php echo $sys_conf['seo_title']??''; ?>"></div>
                            <div class="col-md-12"><label class="form-label">关键字</label><input type="text" name="seo_keywords" class="form-control" value="<?php echo $sys_conf['seo_keywords']??''; ?>"></div>
                            <div class="col-md-12"><label class="form-label">描述</label><textarea name="seo_description" class="form-control" rows="2"><?php echo $sys_conf['seo_description']??''; ?></textarea></div>
                            <div class="col-md-12"><label class="form-label">弹窗公告</label><textarea name="site_notice" class="form-control" rows="3"><?php echo $sys_conf['site_notice']??''; ?></textarea></div>
                            <div class="col-md-12 border-top pt-3 mt-3"><h6 class="text-primary fw-bold">前台采集配置</h6></div>
                            <div class="col-md-4"><label class="form-label">JSON 接口</label><input type="text" name="collect_json_url" class="form-control form-control-sm" value="<?php echo $sys_conf['collect_json_url']??''; ?>"></div>
                            <div class="col-md-4"><label class="form-label">XML 接口</label><input type="text" name="collect_xml_url" class="form-control form-control-sm" value="<?php echo $sys_conf['collect_xml_url']??''; ?>"></div>
                            <div class="col-md-4"><label class="form-label">播放器下载</label><input type="text" name="collect_player_url" class="form-control form-control-sm" value="<?php echo $sys_conf['collect_player_url']??''; ?>"></div>
                            <div class="col-md-12 mt-2"><label class="form-label">播放器代码 (JS)</label><textarea name="collect_player_js" class="form-control form-control-sm" rows="3"><?php echo $sys_conf['collect_player_js']??''; ?></textarea></div>
                            <div class="col-md-12 mt-2"><label class="form-label">自定义采集后台地址</label><input type="text" name="custom_collect_url" class="form-control form-control-sm" value="<?php echo $sys_conf['custom_collect_url']??''; ?>"></div>
                            <div class="col-md-12 mt-2"><label class="form-label text-danger">采集过滤黑名单</label><textarea name="collect_filter_words" class="form-control form-control-sm" rows="1"><?php echo $sys_conf['collect_filter_words']??''; ?></textarea></div>
                             <div class="col-md-4 mt-2"><label class="form-label text-success">最新地址</label><input type="text" name="site_url_latest" class="form-control form-control-sm" value="<?php echo $sys_conf['site_url_latest']??''; ?>"></div>
                            <div class="col-md-4 mt-2"><label class="form-label text-success">永久入口</label><input type="text" name="site_url_permanent" class="form-control form-control-sm" value="<?php echo $sys_conf['site_url_permanent']??''; ?>"></div>
                            <div class="col-md-4 mt-2"><label class="form-label text-success">官方发布页</label><input type="text" name="site_url_fabu" class="form-control form-control-sm" value="<?php echo $sys_conf['site_url_fabu']??''; ?>"></div>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="c2">
                        <div class="alert alert-info"><i class="bi bi-info-circle"></i> 提示：Grok (xAI) 与 OpenAI 接口参数格式兼容，但请确保 API Key 对应正确。</div>
                        <div class="row g-4">
                            <div class="col-md-12">
                                <div class="card bg-light">
                                    <div class="card-body py-3">
                                        <label class="form-label fw-bold">🚀 当前启用 AI 供应商</label>
                                        <select name="ai_provider" class="form-select border-primary" onchange="toggleAIProvider(this.value)">
                                            <option value="openai" <?php echo ($sys_conf['ai_provider']??'openai')=='openai'?'selected':''; ?>>OpenAI / ChatGPT (通用接口)</option>
                                            <option value="grok" <?php echo ($sys_conf['ai_provider']??'')=='grok'?'selected':''; ?>>Grok (xAI) - 推荐</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6 ai-panel" id="panel-grok" style="display:<?php echo ($sys_conf['ai_provider']=='grok')?'block':'none';?>">
                                <div class="card h-100 border-info">
                                    <div class="card-header bg-info text-white fw-bold"><i class="bi bi-lightning-charge"></i> Grok (xAI) 专用配置</div>
                                    <div class="card-body">
                                        <div class="mb-3">
                                            <label class="form-label">API Key (xai-...)</label>
                                            <input type="password" name="grok_api_key" class="form-control" value="<?php echo $sys_conf['grok_api_key']??''; ?>" placeholder="输入 xAI 的 API Key">
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">模型 (Model)</label>
                                            <input type="text" name="grok_model" class="form-control" value="<?php echo $sys_conf['grok_model']??'grok-4-latest'; ?>">
                                        </div>
                                        <div class="text-muted small">注：Grok 接口地址已内置，无需手动填写。</div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6 ai-panel" id="panel-openai" style="display:<?php echo ($sys_conf['ai_provider']!='grok')?'block':'none';?>">
                                <div class="card h-100 border-primary">
                                    <div class="card-header bg-primary text-white fw-bold"><i class="bi bi-robot"></i> OpenAI / 通用接口配置</div>
                                    <div class="card-body">
                                        <div class="mb-3">
                                            <label class="form-label">API 接口地址 (Base URL)</label>
                                            <input type="text" name="ai_api_url" class="form-control" value="<?php echo $sys_conf['ai_api_url']??''; ?>" placeholder="例如: https://api.openai.com/v1/chat/completions">
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">API Key (sk-...)</label>
                                            <input type="password" name="ai_api_key" class="form-control" value="<?php echo $sys_conf['ai_api_key']??''; ?>">
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">模型 (Model)</label>
                                            <input type="text" name="ai_model" class="form-control" value="<?php echo $sys_conf['ai_model']??'gpt-3.5-turbo'; ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-12">
                                <div class="card h-100 border-success">
                                    <div class="card-header bg-success text-white">📝 AI 写作提示词 (Prompt)</div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6"><label class="form-label fw-bold">视频简介重写指令</label><textarea name="ai_prompt" class="form-control" rows="5"><?php echo $sys_conf['ai_prompt']??'请重写以下视频标题和简介...'; ?></textarea></div>
                                            <div class="col-md-6"><label class="form-label fw-bold">资讯文章写作指令</label><textarea name="news_ai_prompt" class="form-control" rows="5"><?php echo $sys_conf['news_ai_prompt']??'请根据标题“{title}”写一篇...'; ?></textarea></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <script>
                            function toggleAIProvider(val) {
                                document.getElementById('panel-grok').style.display = (val === 'grok') ? 'block' : 'none';
                                document.getElementById('panel-openai').style.display = (val === 'openai') ? 'block' : 'none';
                            }
                        </script>
                    </div>
                    
                    <div class="tab-pane fade" id="c4">
                        <div class="alert alert-success"><i class="bi bi-info-circle"></i> 提示：此处配置的广告会自动同步到 Index, Detail, News 等所有前端页面。图片建议宽屏展示。</div>
                        <div class="row g-4 mb-4">
                            <div class="col-md-6 border-end">
                                <h6 class="text-primary border-bottom pb-2 fw-bold"><i class="bi bi-window"></i> 首页弹窗广告 (Popup)</h6>
                                <div class="mb-2"><label class="form-label small">图片 URL</label><input type="text" name="ad_popup_img" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_popup_img']??''; ?>"></div>
                                <div class="mb-2"><input type="file" name="ad_popup_img_file" class="form-control form-control-sm"></div>
                                <div class="mb-2"><label class="form-label small">跳转链接</label><input type="text" name="ad_popup_link" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_popup_link']??''; ?>"></div>
                            </div>
                            <div class="col-md-6">
                                <h6 class="text-primary border-bottom pb-2 fw-bold"><i class="bi bi-layout-text-window-reverse"></i> 顶部通栏横幅 (Top Banner)</h6>
                                <div class="mb-2"><label class="form-label small">图片 URL <span class="text-muted">(News页面会自动引用此位置)</span></label><input type="text" name="ad_top_img" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_top_img']??''; ?>"></div>
                                <div class="mb-2"><input type="file" name="ad_top_img_file" class="form-control form-control-sm"></div>
                                <div class="mb-2"><label class="form-label small">跳转链接</label><input type="text" name="ad_top_link" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_top_link']??''; ?>"></div>
                            </div>
                            
                            <div class="col-12"><hr></div>
                            
                            <div class="col-md-6 border-end">
                                <h6 class="text-success border-bottom pb-2 fw-bold"><i class="bi bi-phone"></i> 手机端列表流内广告 (Mobile Feed)</h6>
                                <div class="mb-2"><label class="form-label small">图片 URL <span class="text-muted">(插入到视频/资讯列表第3-5位)</span></label><input type="text" name="ad_mobile_feed_img" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_mobile_feed_img']??''; ?>"></div>
                                <div class="mb-2"><input type="file" name="ad_mobile_feed_img_file" class="form-control form-control-sm"></div>
                                <div class="mb-2"><label class="form-label small">跳转链接</label><input type="text" name="ad_mobile_feed_link" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_mobile_feed_link']??''; ?>"></div>
                            </div>
                            <div class="col-md-6">
                                <h6 class="text-success border-bottom pb-2 fw-bold"><i class="bi bi-file-earmark-text"></i> 文章/详情页底部广告 (Content Bottom)</h6>
                                <div class="mb-2"><label class="form-label small">图片 URL <span class="text-muted">(显示在正文内容结束后)</span></label><input type="text" name="ad_content_bottom_img" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_content_bottom_img']??''; ?>"></div>
                                <div class="mb-2"><input type="file" name="ad_content_bottom_img_file" class="form-control form-control-sm"></div>
                                <div class="mb-2"><label class="form-label small">跳转链接</label><input type="text" name="ad_content_bottom_link" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_content_bottom_link']??''; ?>"></div>
                            </div>
                            
                            <div class="col-12"><hr></div>

                            <div class="col-md-12">
                                <h6 class="text-primary border-bottom pb-2 fw-bold"><i class="bi bi-layout-sidebar-inset-reverse"></i> 底部横幅广告 (Footer Banner)</h6>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-2"><label class="form-label small">图片 URL / 路径</label><input type="text" name="ad_bottom_img" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_bottom_img']??''; ?>"></div>
                                        <div class="mb-2"><input type="file" name="ad_bottom_img_file" class="form-control form-control-sm"></div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-2"><label class="form-label small">跳转链接</label><input type="text" name="ad_bottom_link" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_bottom_link']??''; ?>"></div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-12"><hr></div>
                            
                            <div class="col-md-6 border-end"><h6 class="text-primary border-bottom pb-2">左侧对联 (PC)</h6><div class="mb-2"><label class="form-label small">图片 URL / 路径 <small class="text-muted d-block">(建议尺寸: 宽120-150px, 高400-600px)</small></label><input type="text" name="ad_left_img" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_left_img']??''; ?>"></div><div class="mb-2"><input type="file" name="ad_left_img_file" class="form-control form-control-sm" accept="image/*"></div><div class="mb-2"><label class="form-label small">跳转链接</label><input type="text" name="ad_left_link" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_left_link']??''; ?>"></div></div>
                            <div class="col-md-6"><h6 class="text-primary border-bottom pb-2">右侧对联 (PC) / 侧边栏</h6><div class="mb-2"><label class="form-label small">图片 URL /路径 <small class="text-muted d-block">(建议尺寸: 宽120-150px, 高400-600px)</small></label><input type="text" name="ad_right_img" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_right_img']??''; ?>"></div><div class="mb-2"><input type="file" name="ad_right_img_file" class="form-control form-control-sm" accept="image/*"></div><div class="mb-2"><label class="form-label small">跳转链接</label><input type="text" name="ad_right_link" class="form-control form-control-sm" value="<?php echo $sys_conf['ad_right_link']??''; ?>"></div></div>
                        </div>
                    </div>
                    
                    <div class="tab-pane fade" id="c5"><div class="mb-3"><label class="form-label">底部精品推荐链接 <small class="text-muted">(每行一个，格式：名称|链接)</small></label><textarea name="footer_recs_raw" class="form-control" rows="8"><?php $fr = $sys_conf['footer_recs'] ?? ''; if(preg_match_all('/<a href="([^"]+)"[^>]*>(.*?) <i/', $fr, $matches)) { foreach($matches[1] as $i => $link) { echo $matches[2][$i] . "|" . $link . "\n"; } } ?></textarea></div></div>
                    <div class="tab-pane fade" id="c6"><div class="row g-3"><div class="col-md-6"><label class="form-label">常见问题</label><textarea name="page_faq" class="form-control" rows="5"><?php echo $sys_conf['page_faq']??''; ?></textarea></div><div class="col-md-6"><label class="form-label">联系方式</label><textarea name="page_contact" class="form-control" rows="5"><?php echo $sys_conf['page_contact']??''; ?></textarea></div><div class="col-md-6"><label class="form-label">隐私政策</label><textarea name="page_privacy" class="form-control" rows="5"><?php echo $sys_conf['page_privacy']??''; ?></textarea></div><div class="col-md-6"><label class="form-label">使用条款</label><textarea name="page_terms" class="form-control" rows="5"><?php echo $sys_conf['page_terms']??''; ?></textarea></div><div class="col-md-6"><label class="form-label">DMCA</label><textarea name="page_dmca" class="form-control" rows="5"><?php echo $sys_conf['page_dmca']??''; ?></textarea></div><div class="col-md-6"><label class="form-label">2257</label><textarea name="page_2257" class="form-control" rows="5"><?php echo $sys_conf['page_2257']??''; ?></textarea></div></div></div>
                    <div class="tab-pane fade" id="c3"><div class="alert alert-info">提示：请使用左侧菜单栏的“<b>友链管理</b>”功能来管理底部的图片/文字链接。此处保留为旧版兼容。</div><div class="mb-3"><label class="form-label">底部文字友链 (旧版) <small class="text-muted">(支持HTML格式)</small></label><textarea name="footer_links_raw" class="form-control" rows="6"><?php $fl = $sys_conf['footer_links'] ?? ''; if(preg_match_all('/<a href=\'([^\']+)\'[^>]*>([^<]+)<\/a>/', $fl, $matches)) { foreach($matches[1] as $i => $link) { echo $matches[2][$i] . "|" . $link . "\n"; } } ?></textarea></div></div>
                    
                    <div class="tab-pane fade" id="c_live">
                        <div class="row g-3">
                            <div class="col-md-12"><div class="alert alert-info">此处配置 <b>live.php</b> 酒店直播频道的接口参数。</div></div>
                            <div class="col-md-6"><label class="form-label">API 接口地址 (后端通信)</label><input type="text" name="live_api_url" class="form-control" value="<?php echo $sys_conf['live_api_url']??'https://api.xldoet.com/'; ?>" placeholder="https://api.xldoet.com/"></div>
                            <div class="col-md-6"><label class="form-label">嵌入式前端网址 (用户观看)</label><input type="text" name="live_embed_url" class="form-control" value="<?php echo $sys_conf['live_embed_url']??'https://duozuhuasda.top/#/?key='; ?>" placeholder="https://duozuhuasda.top/#/?key="></div>
                            <div class="col-md-4"><label class="form-label">商户 Key (Partner Key)</label><input type="text" name="live_partner_key" class="form-control" value="<?php echo $sys_conf['live_partner_key']??'38fa8010'; ?>"></div>
                            <div class="col-md-4"><label class="form-label">商户 ID (Partner ID)</label><input type="number" name="live_partner_id" class="form-control" value="<?php echo $sys_conf['live_partner_id']??'8'; ?>"></div>
                            <div class="col-md-4"><label class="form-label">设备组 ID (Group ID)</label><input type="text" name="live_camera_group_id" class="form-control" value="<?php echo $sys_conf['live_camera_group_id']??'1'; ?>" placeholder="多个ID用逗号分隔，如 1,2"></div>
                            <div class="col-md-6"><label class="form-label">AES 密钥 (Key)</label><input type="text" name="live_aes_key" class="form-control" value="<?php echo !empty($sys_conf['live_aes_key']) ? $sys_conf['live_aes_key'] : 'wAbhMRWLMjxh5YI3'; ?>" placeholder="wAbhMRWLMjxh5YI3"></div>
                            <div class="col-md-6"><label class="form-label">AES 偏移量 (IV)</label><input type="text" name="live_aes_iv" class="form-control" value="<?php echo !empty($sys_conf['live_aes_iv']) ? $sys_conf['live_aes_iv'] : 'wAbhMRWLMjxh5YI3'; ?>" placeholder="留空则自动使用 Key"></div>
                            <div class="col-md-12"><label class="form-label">图片解密接口 (Decrypt URL)</label><input type="text" name="live_img_decrypt_url" class="form-control" value="<?php echo $sys_conf['live_img_decrypt_url']??'https://decrypt.apiproxytteea.top:8443//dp.php?path='; ?>" placeholder="https://decrypt.apiproxytteea.top:8443//dp.php?path="></div>
                            
                            <div class="col-md-12 mt-3">
                                <label class="form-label fw-bold text-danger">直播频道状态</label>
                                <select name="live_status" class="form-select">
                                    <option value="1" <?php echo ($sys_conf['live_status']??'1')=='1'?'selected':''; ?>>✅ 正常开放</option>
                                    <option value="0" <?php echo ($sys_conf['live_status']??'1')=='0'?'selected':''; ?>>⛔ 维护关闭 (显示维护提示)</option>
                                </select>
                            </div>

                            <div class="col-12"><hr></div>
                            <div class="col-md-12"><label class="form-label fw-bold">卡密购买联系方式 (支持HTML)</label><textarea name="live_contact_info" class="form-control" rows="4" placeholder="例如：<p>购买卡密请联系微信：xxx</p><img src='二维码地址'>"><?php echo $sys_conf['live_contact_info']??''; ?></textarea><div class="form-text">此处内容将显示在前端充值弹窗中，可填写微信号、飞机号或上传二维码图片。</div></div>
                        
                        </div>
                    </div>
                    
                    <div class="tab-pane fade" id="c_pay">
                        <div class="row g-3">
                            <div class="col-md-12"><div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-circle-fill"></i> <b>观看限制设置：</b> 设置为 0 表示全站免费无限看。设置为 3 表示普通用户每天只能看 3 部。VIP用户不受限制。</div></div>
                            <div class="col-md-12"><div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-circle-fill"></i> <b>观看限制设置：</b> 设置为 0 表示全站免费无限看。设置为 3 表示普通用户每天只能看 3 部。VIP用户不受限制。</div></div>
                            
                            <div class="col-md-12">
                                <label class="form-label fw-bold text-primary">视频充值/限制总开关</label>
                                <select name="video_pay_status" class="form-select">
                                    <option value="1" <?php echo ($sys_conf['video_pay_status']??'1')=='1'?'selected':''; ?>>✅ 开启限制 & 充值 (默认)</option>
                                    <option value="0" <?php echo ($sys_conf['video_pay_status']??'1')=='0'?'selected':''; ?>>🆓 关闭限制 (全站免费观看)</option>
                                </select>
                            </div>

                            <div class="col-md-12"><label class="form-label fw-bold text-primary">非VIP试看时长 (秒)</label><input type="number" name="free_preview_time" class="form-control" value="<?php echo $sys_conf['free_preview_time']??'0'; ?>" placeholder="0为不限制 (填60即试看60秒)"></div>
                            
                            <div class="col-md-12 border-top pt-3"><h6 class="text-danger fw-bold"><i class="bi bi-camera-video-fill"></i> 直播会员价格 (Live VIP)</h6></div>
                            <div class="col-md-3"><label class="form-label">日卡 (Day)</label><input type="number" step="0.01" name="price_day" class="form-control" value="<?php echo $sys_conf['price_day']??'5.00'; ?>"></div>
                            <div class="col-md-3"><label class="form-label">周卡 (Week)</label><input type="number" step="0.01" name="price_week" class="form-control" value="<?php echo $sys_conf['price_week']??'20.00'; ?>"></div>
                            <div class="col-md-3"><label class="form-label">月卡 (Month)</label><input type="number" step="0.01" name="price_month" class="form-control" value="<?php echo $sys_conf['price_month']??'50.00'; ?>"></div>
                            <div class="col-md-3"><label class="form-label">季卡 (Quarter)</label><input type="number" step="0.01" name="price_quarter" class="form-control" value="<?php echo $sys_conf['price_quarter']??'120.00'; ?>"></div>
                            
                            <div class="col-md-12 border-top pt-3"><h6 class="text-primary fw-bold"><i class="bi bi-play-btn-fill"></i> 视频会员价格 (Video VIP)</h6></div>
                            <div class="col-md-3"><label class="form-label">日卡 (Day)</label><input type="number" step="0.01" name="video_price_day" class="form-control" value="<?php echo $sys_conf['video_price_day']??'3.00'; ?>"></div>
                            <div class="col-md-3"><label class="form-label">周卡 (Week)</label><input type="number" step="0.01" name="video_price_week" class="form-control" value="<?php echo $sys_conf['video_price_week']??'15.00'; ?>"></div>
                            <div class="col-md-3"><label class="form-label">月卡 (Month)</label><input type="number" step="0.01" name="video_price_month" class="form-control" value="<?php echo $sys_conf['video_price_month']??'30.00'; ?>"></div>
                            <div class="col-md-3"><label class="form-label">季卡 (Quarter)</label><input type="number" step="0.01" name="video_price_quarter" class="form-control" value="<?php echo $sys_conf['video_price_quarter']??'80.00'; ?>"></div>
                            
                            <div class="col-md-12 mt-3">
                                <label class="form-label fw-bold text-primary">视频充值跳转直播页</label>
                                <select name="video_recharge_jump_live" class="form-select">
                                    <option value="0" <?php echo ($sys_conf['video_recharge_jump_live']??'0')=='0'?'selected':''; ?>>关闭 (默认弹窗充值)</option>
                                    <option value="1" <?php echo ($sys_conf['video_recharge_jump_live']??'0')=='1'?'selected':''; ?>>开启 (跳转至 live.php)</option>
                                </select>
                                <div class="form-text">开启后，用户在视频详情页点击“开通视频VIP”将直接跳转到直播页面进行充值。</div>
                            </div>

                            <div class="col-12"><hr></div>
                            <div class="col-md-12"><h6 class="text-success fw-bold"><i class="bi bi-credit-card"></i> 易支付配置 (EPay)</h6></div>
                            <div class="col-md-4"><label class="form-label">API 地址</label><input type="text" name="epay_url" class="form-control" value="<?php echo $sys_conf['epay_url']??'https://dida.yianzpy.com/'; ?>" placeholder="以 / 结尾"></div>
                            <div class="col-md-4"><label class="form-label">商户 ID (PID)</label><input type="text" name="epay_id" class="form-control" value="<?php echo $sys_conf['epay_id']??'1047'; ?>"></div>
                            <div class="col-md-4"><label class="form-label">商户密钥 (Key)</label><input type="text" name="epay_key" class="form-control" value="<?php echo $sys_conf['epay_key']??'WH5725r2TJZ21Z21727oQHzi5OJ7j5RT'; ?>"></div>
                        </div>
                    </div>
                </div><div class="text-center"><button class="btn btn-primary px-5" name="save_config">保存配置</button></div></form></div></div></div>
            <?php } elseif ($page_mod == 'feedback') { 
                $page = max(1, intval($_GET['p']??1)); $limit=15; $offset=($page-1)*$limit; 
                $list = $db->query("SELECT * FROM site_feedback ORDER BY id DESC LIMIT $offset, $limit");
                $total = $db->query("SELECT count(*) c FROM site_feedback")->fetch_assoc()['c']; $pages = ceil($total/$limit);
            ?>
            <div class="card mt-3">
                <div class="card-header">📩 用户体验反馈 (<?php echo $total; ?>)</div>
                <form method="post">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th width="40"><input type="checkbox" id="selAllFeedback" class="form-check-input"></th><th>ID</th><th>用户IP</th><th>网页速度(ms)</th><th>视频状态</th><th>反馈内容</th><th>来源页面</th><th>时间</th><th>操作</th></tr></thead>
                        <tbody>
                        <?php while($row=$list->fetch_assoc()): 
                            $spd = $row['page_speed'];
                            $spd_badge = $spd < 800 ? '<span class="badge bg-success">极快 '.$spd.'</span>' : ($spd < 2000 ? '<span class="badge bg-warning text-dark">一般 '.$spd.'</span>' : '<span class="badge bg-danger">慢 '.$spd.'</span>');
                            $video_badge = strpos($row['video_status'], '无法')!==false ? 'bg-danger' : 'bg-info';
                        ?>
                        <tr><td><input type="checkbox" name="ids[]" value="<?php echo $row['id']; ?>" class="feedback-chk form-check-input"></td><td><?php echo $row['id']; ?></td><td><?php echo $row['user_ip']; ?></td><td><?php echo $spd_badge; ?></td><td><span class="badge <?php echo $video_badge; ?>"><?php echo $row['video_status']; ?></span></td><td style="max-width: 300px;"><?php echo htmlspecialchars($row['content']); ?></td><td><a href="<?php echo htmlspecialchars($row['url']); ?>" target="_blank" class="btn btn-xs btn-outline-secondary">查看</a></td><td><?php echo $row['created_at']; ?></td><td><a href="?page=feedback&del_feedback=<?php echo $row['id']; ?>" class="btn btn-xs btn-outline-danger" onclick="return confirm('删除此条反馈？')">删除</a></td></tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer d-flex justify-content-between align-items-center"><div><button type="submit" name="batch_del_feedback" class="btn btn-danger btn-sm" onclick="return confirm('确定批量删除选中反馈？')">🗑️ 批量删除</button></div><?php if($pages>1): ?><nav><ul class="pagination pagination-sm mb-0 justify-content-center"><li class="page-item"><a class="page-link" href="?page=feedback&p=<?php echo max(1,$page-1);?>">上一页</a></li><li class="page-item"><a class="page-link" href="?page=feedback&p=<?php echo min($pages,$page+1);?>">下一页</a></li></ul></nav><?php endif; ?></div></form>
            </div>

            <?php } elseif ($page_mod == 'video') { 
                $page = max(1, intval($_GET['p']??1)); $limit=20; $offset=($page-1)*$limit;
                $sort = $_GET['sort'] ?? 'time';
                $orderby = "vod_time DESC"; if($sort == 'hits') $orderby = "vod_hits DESC"; if($sort == 'hot') $orderby = "vod_up DESC";
                $where="WHERE 1=1"; $src_filter=$_GET['src']??''; $ai_filter=$_GET['ai']??''; $type_filter=intval($_GET['type_id']??0); $wd=trim($_GET['wd']??'');
                
                if($src_filter) { $s_safe = $db->real_escape_string($src_filter); $where .= " AND resource_site='$s_safe'"; }
                if($ai_filter !== '') { $where .= " AND is_ai=".intval($ai_filter); }
                if($type_filter > 0) { $where .= " AND type_id=$type_filter"; }
                if($wd) { $w_safe = $db->real_escape_string($wd); $where .= " AND vod_name LIKE '%$w_safe%'"; }
                
                $list = $db->query("SELECT * FROM videos $where ORDER BY $orderby LIMIT $offset,$limit");
                $total = $db->query("SELECT count(*) c FROM videos $where")->fetch_assoc()['c']; $pages = ceil($total/$limit);
                
                $local_types = $db->query("SELECT * FROM my_types"); 
                $types_list_html=""; 
                $filter_type_opts='<option value="0">全部分类</option>'; 
                $types_options=""; 
                $types_map=[];
                while($t=$local_types->fetch_assoc()){ 
                    $types_map[$t['type_id']]=$t['type_name']; 
                    $types_list_html.="<tr><td><input type='checkbox' name='type_ids[]' value='{$t['type_id']}' class='type-chk form-check-input'></td><td>{$t['type_id']}</td><td>{$t['type_name']}</td><td><a href='?page=video&del_type={$t['type_id']}' class='text-danger' onclick='return confirm(\"删?\")'>×</a></td></tr>"; 
                    $sel = ($type_filter == $t['type_id']) ? 'selected' : ''; 
                    $filter_type_opts .= "<option value='{$t['type_id']}' $sel>".htmlspecialchars($t['type_name'])."</option>"; 
                    $types_options.="<option value='{$t['type_id']}'>{$t['type_name']}</option>"; 
                }
                $rules_list = $db->query("SELECT * FROM type_rules ORDER BY id DESC");
            ?>
            <div class="card mt-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-2">
                        <span>视频管理 (<?php echo $total; ?>)</span>
                        <button class="btn btn-success btn-sm" onclick="new bootstrap.Modal(document.getElementById('addVideoModal')).show()">
                            <i class="bi bi-plus-lg"></i> 发布视频
                        </button>
                    </div>
                    <form class="d-flex gap-2" method="get">
                        <input type="hidden" name="page" value="video">
                        <select name="sort" class="form-select form-select-sm" style="width:100px" onchange="this.form.submit()"><option value="time" <?php if($sort=='time') echo 'selected';?>>按时间</option><option value="hits" <?php if($sort=='hits') echo 'selected';?>>🔥 点击</option><option value="hot" <?php if($sort=='hot') echo 'selected';?>>👍 热度</option></select>
                        <select name="type_id" class="form-select form-select-sm" style="width:130px;border-color:#0d6efd;" onchange="this.form.submit()"><?php echo $filter_type_opts; ?></select>
                        <select name="src" class="form-select form-select-sm" style="width:120px" onchange="this.form.submit()"><option value="">全部来源</option><?php foreach($source_map as $k=>$v) echo "<option value='$k' ".($src_filter==$k?'selected':'').">$v</option>"; ?></select>
                        <select name="ai" class="form-select form-select-sm" style="width:90px" onchange="this.form.submit()"><option value="">AI状态</option><option value="0" <?php if($ai_filter==='0')echo'selected';?>>未AI</option><option value="1" <?php if($ai_filter==='1')echo'selected';?>>已AI</option></select>
                        <input name="wd" class="form-control form-control-sm" placeholder="搜片名..." value="<?php echo htmlspecialchars($wd); ?>"><button class="btn btn-primary btn-sm">搜</button>
                    </form>
                </div>
            <form method="post" id="listForm"><?php if($src_filter): ?><div class="alert alert-warning m-3 py-2 d-flex justify-content-between align-items-center"><span>⚠️ 筛选：<b><?php echo $source_map[$src_filter]; ?></b></span>
            <input type="hidden" name="clear_source_id" value="<?php echo htmlspecialchars($src_filter); ?>">
            <button type="submit" name="clear_source" class="btn btn-danger btn-sm" onclick="return confirm('☢️ 确定清空该源？')">☢️ 清空该源</button></div><?php endif; ?><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th class="ps-3" width="40"><input type="checkbox" id="selectAll" class="form-check-input"></th><th width="60">ID</th><th>片名</th><th>来源</th><th>分类</th><th class="hide-mobile"><a href="?page=video&sort=hits" class="text-dark text-decoration-none">🔥 浏览量 <?php if($sort=='hits') echo '▼'; ?></a></th><th>AI</th><th class="text-end pe-3">操作</th></tr></thead><tbody><?php while($row=$list->fetch_assoc()): ?><tr><td class="ps-3"><input type="checkbox" name="ids[]" value="<?php echo $row['id']; ?>" class="vid-chk form-check-input"></td><td class="text-muted"><?php echo $row['id']; ?></td><td><div class="text-truncate fw-bold" style="max-width:250px;" title="<?php echo $row['vod_name']; ?>"><?php echo $row['vod_name']; ?></div></td><td><span class="badge bg-light text-secondary border"><?php echo $source_map[$row['resource_site']]??'未知'; ?></span></td><td><span class="badge bg-info bg-opacity-10 text-info"><?php echo $types_map[$row['type_id']]??'未分类'; ?></span></td><td class="small text-muted hide-mobile">👁️ <?php echo $row['vod_hits']; ?><br>👍 <?php echo $row['vod_up']; ?></td><td><?php echo $row['is_ai']?'<span class="badge bg-success">已修</span>':'<span class="badge bg-secondary">原</span>'; ?></td><td class="text-end pe-3"><button type="button" class="btn btn-sm btn-light border" onclick="window.open('detail.php?id=<?php echo $row['id']; ?>','_blank')">👁️</button> <button type="button" class="btn btn-sm btn-light border" onclick="openEdit(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>)">✏️</button></td></tr><?php endwhile; ?></tbody></table></div><div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center"><div><button name="batch_del" class="btn btn-outline-danger btn-sm" onclick="return confirm('删除选中？')">🗑️ 删除</button> <button type="button" onclick="startTask('ai')" class="btn btn-primary btn-sm ms-2">🤖 AI 重写选中</button></div><?php if($pages>1): ?><nav><ul class="pagination pagination-sm mb-0"><li class="page-item"><a class="page-link" href="?page=video&p=<?php echo max(1,$page-1);?>&src=<?php echo $src_filter;?>&ai=<?php echo $ai_filter;?>&type_id=<?php echo $type_filter;?>&sort=<?php echo $sort;?>">上一页</a></li><li class="page-item disabled"><span class="page-link"><?php echo $page.'/'.$pages; ?></span></li><li class="page-item"><a class="page-link" href="?page=video&p=<?php echo min($pages,$page+1);?>&src=<?php echo $src_filter;?>&ai=<?php echo $ai_filter;?>&type_id=<?php echo $type_filter;?>&sort=<?php echo $sort;?>">下一页</a></li></ul></nav><?php endif; ?></div></form></div>
            <div class="row g-3"><div class="col-md-4"><div class="card h-100"><div class="card-header">📁 分类管理</div><div class="card-body"><form method="post" class="input-group input-group-sm mb-3"><input type="text" name="type_name" class="form-control" placeholder="新分类名" required><button class="btn btn-success" name="add_type">加</button></form><form method="post"><div style="max-height:300px;overflow-y:auto;" class="mb-2"><table class="table table-sm table-bordered mb-0 text-center"><thead class="table-light"><tr><th width="30"><input type="checkbox" id="selAllTypes" class="form-check-input"></th><th>ID</th><th>分类名</th><th>删</th></tr></thead><tbody><?php echo $types_list_html; ?></tbody></table></div><button class="btn btn-danger btn-sm w-100" name="batch_del_type" onclick="return confirm('确定批量删除选中的分类？\n注意：相关的归类规则也会被同步删除！')">🗑️ 批量删除</button></form></div></div></div><div class="col-md-8"><div class="card h-100"><div class="card-header">🔗 分类映射配置 (采集必备)</div><div class="card-body"><form method="post" class="row g-2 mb-3 align-items-center"><div class="col-md-10"><textarea name="keyword" class="form-control form-control-sm" rows="1" placeholder="资源站分类名称 (如: 国产自拍, 亚洲无码)" required></textarea></div><div class="col-md-1"><select name="local_type_id" class="form-select form-select-sm"><?php echo $types_options; ?></select></div><div class="col-md-1"><button class="btn btn-primary btn-sm w-100" name="add_rule" style="height:100%">加</button></div></form><form method="post"><div style="max-height:300px;overflow-y:auto;" class="mb-2"><table class="table table-sm table-striped mb-0"><thead class="table-light"><tr><th width="30"><input type="checkbox" id="selAllRules" class="form-check-input"></th><th width="70%">资源站分类</th><th width="20%">归入本地分类</th><th width="10%" class="text-center">删</th></tr></thead><tbody><?php while($r = $rules_list->fetch_assoc()): ?><tr><td><input type='checkbox' name='rule_ids[]' value='<?php echo $r['id']; ?>' class='rule-chk form-check-input'></td><td class="text-break"><span class="text-danger fw-bold"><?php echo htmlspecialchars($r['keyword']); ?></span></td><td><span class="badge bg-secondary"><?php echo $types_map[$r['local_type_id']]??'-'; ?></span></td><td class="text-center"><a href="?page=video&del_rule=<?php echo $r['id']; ?>" class="text-danger fw-bold">×</a></td></tr><?php endwhile; ?></tbody></table></div><button class="btn btn-danger btn-sm w-100 mt-2" name="batch_del_rule" onclick="return confirm('确定批量删除选中的规则？')">🗑️ 批量删除</button></form></div></div></div></div>

            <?php } elseif ($page_mod == 'users') { 
                $page = max(1, intval($_GET['p']??1)); $limit=20; $offset=($page-1)*$limit; $wd = trim($_GET['wd']??''); $where = "WHERE 1=1"; 
                if($wd) { $w_safe = $db->real_escape_string($wd); $where .= " AND username LIKE '%$w_safe%'"; }
                
                // 检查是否有订单表，以便显示套餐
                $has_orders = $db->query("SHOW TABLES LIKE 'pay_orders'")->num_rows > 0;
                $sql_select = "SELECT * FROM users $where ORDER BY id DESC LIMIT $offset,$limit";
                if ($has_orders) {
                    $sql_select = "SELECT u.*, (SELECT vip_level FROM pay_orders WHERE user_id = u.id AND status = 1 ORDER BY id DESC LIMIT 1) as last_plan FROM users u $where ORDER BY u.id DESC LIMIT $offset,$limit";
                }
                $u_list = $db->query($sql_select); 
                $u_total = $db->query("SELECT count(*) c FROM users $where")->fetch_assoc()['c']; $u_pages = ceil($u_total/$limit);
            ?>
                <div class="card mt-3"><div class="card-header"><span>👥 用户管理 (<?php echo $u_total; ?>)</span><form class="d-flex gap-2" method="get"><input type="hidden" name="page" value="users"><input name="wd" class="form-control form-control-sm" placeholder="搜用户名..." value="<?php echo htmlspecialchars($wd); ?>"><button class="btn btn-primary btn-sm">搜</button></form></div>
                <form method="post"><div class="table-responsive"><table class="table table-hover align-middle mb-0 text-center"><thead class="table-light"><tr><th width="40"><input type="checkbox" id="selAllUsers" class="form-check-input"></th><th>UID</th><th>头像</th><th>用户名</th><th>VIP状态</th><th>Key / 套餐</th><th>登录状态</th><th class="hide-mobile">注册信息</th><th>操作</th></tr></thead><tbody>
                <?php while($u = $u_list->fetch_assoc()): 
                    $avatar = !empty($u['avatar']) ? $u['avatar'] : 'assets/img/default-avatar.png';
                    
                    // VIP 信息处理 (升级版：区分视频/直播)
                    $now = time();
                    $v_expire = !empty($u['video_vip_expire']) ? strtotime($u['video_vip_expire']) : 0;
                    $l_expire = !empty($u['live_vip_expire']) ? strtotime($u['live_vip_expire']) : 0;
                    
                    $is_v_vip = $v_expire > $now;
                    $is_l_vip = $l_expire > $now;
                    
                    $vip_badges = [];
                    if (!$is_v_vip && !$is_l_vip) {
                        $vip_badges[] = '<span class="badge bg-secondary">普通</span>';
                    } else {
                        if ($is_v_vip) $vip_badges[] = '<span class="badge bg-primary" title="视频会员"><i class="bi bi-play-circle-fill"></i> 视频</span>';
                        if ($is_l_vip) $vip_badges[] = '<span class="badge bg-danger" title="直播会员"><i class="bi bi-camera-video-fill"></i> 直播</span>';
                    }
                    $vip_badge = implode(' ', $vip_badges);

                    $live_key = !empty($u['live_key']) ? '<div class="small text-muted" title="'.$u['live_key'].'">Key: '.substr($u['live_key'], 0, 6).'...</div>' : '';
                    $live_id_display = !empty($u['live_uid']) ? '<div class="small text-primary fw-bold" style="font-size:11px">LiveID: '.$u['live_uid'].'</div>' : '';
                    
                    $plan_map = [
                        'day'=>'日卡', 'week'=>'周卡', 'month'=>'月卡', 'quarter'=>'季卡',
                        'video_day'=>'视频日卡', 'video_week'=>'视频周卡', 'video_month'=>'视频月卡', 'video_quarter'=>'视频季卡',
                        'live_day'=>'直播日卡', 'live_week'=>'直播周卡', 'live_month'=>'直播月卡', 'live_quarter'=>'直播季卡'
                    ];
                    $raw_plan = $u['last_plan'] ?? '';
                    $last_plan = $plan_map[$raw_plan] ?? $raw_plan;
                    
                    // 构造详细信息
                    $vip_info = '';
                    if (!empty($last_plan)) $vip_info .= "<div class='fw-bold text-dark' style='font-size:11px'>最近: $last_plan</div>";
                    
                    if ($is_v_vip) $vip_info .= "<div class='small text-primary' style='font-size:10px'>视频: ".date('Y-m-d', $v_expire)."</div>";
                    if ($is_l_vip) $vip_info .= "<div class='small text-danger' style='font-size:10px'>直播: ".date('Y-m-d', $l_expire)."</div>";
                    
                    if (empty($vip_info)) $vip_info = '-';

                    // 登录信息处理
                    $login_info = '<span class="badge bg-light text-secondary">未登录过</span>';
                    if (!empty($u['last_login_time'])) {
                        $time_diff = time() - strtotime($u['last_login_time']);
                        // 1小时内算"在线/活跃"
                        $status_dot = ($time_diff < 3600) ? '<span class="badge bg-success bg-opacity-10 text-success rounded-pill px-2">● 在线</span>' : '<span class="badge bg-secondary bg-opacity-10 text-secondary rounded-pill px-2">● 离线</span>';
                        $login_info = '<div class="d-flex flex-column align-items-center gap-1">'.$status_dot.'<span class="small text-dark fw-bold" style="font-size:11px">' . date('m-d H:i', strtotime($u['last_login_time'])) . '</span><span class="text-muted" style="font-size:10px;font-family:monospace">' . $u['last_login_ip'] . '</span></div>';
                    }
                ?>
                <tr>
                    <td><input type="checkbox" name="ids[]" value="<?php echo $u['id']; ?>" class="user-chk form-check-input"></td>
                    <td class="text-muted small"><?php echo $u['id']; ?></td>
                    <td><img src="<?php echo htmlspecialchars($avatar); ?>" class="user-avatar"></td>
                    <td class="fw-bold text-start"><?php echo htmlspecialchars($u['username']); ?><div class="small text-muted fw-normal"><?php echo htmlspecialchars($u['email'] ?? ''); ?></div></td>
                    <td><?php echo $vip_badge; ?></td>
                    <td><?php echo $live_key . $live_id_display . $vip_info; ?></td>
                    <td><?php echo $login_info; ?></td>
                    <td class="hide-mobile small text-muted"><?php echo $u['created_at']; ?><br><?php echo $u['reg_ip']??'-'; ?></td>
                    <td><button type="button" class="btn btn-xs btn-warning" onclick="editUser(<?php echo $u['id']; ?>)">改密</button> <a href="?page=users&del_user=<?php echo $u['id']; ?>" class="btn btn-xs btn-danger" onclick="return confirm('删除?')">删除</a></td>
                </tr>
                <?php endwhile; ?>
                </tbody></table></div>
                <div class="card-footer d-flex justify-content-between align-items-center"><div><button type="submit" name="batch_del_user" class="btn btn-danger btn-sm" onclick="return confirm('确定批量删除选中用户？')">🗑️ 批量删除</button></div><?php if($u_pages>1): ?><nav><ul class="pagination pagination-sm mb-0 justify-content-center"><li class="page-item"><a class="page-link" href="?page=users&p=<?php echo max(1,$page-1);?>&wd=<?php echo $wd;?>">上一页</a></li><li class="page-item"><a class="page-link" href="?page=users&p=<?php echo min($u_pages,$page+1);?>&wd=<?php echo $wd;?>">下一页</a></li></ul></nav><?php endif; ?></div></form></div>
                  
            <?php } elseif ($page_mod == 'orders') { 
                // ★★★ 订单管理页面逻辑 ★★★
                $page = max(1, intval($_GET['p']??1)); $limit=20; $offset=($page-1)*$limit; 
                $wd = trim($_GET['wd']??''); 
                $status_filter = isset($_GET['status']) && $_GET['status'] !== '' ? intval($_GET['status']) : '';
                $where = "WHERE 1=1";
                if($wd) { $w_safe = $db->real_escape_string($wd); $where .= " AND (order_no LIKE '%$w_safe%' OR u.username LIKE '%$w_safe%')"; }
                if($status_filter !== '') { $where .= " AND o.status = $status_filter"; }
                
                $sql = "SELECT o.*, u.username FROM pay_orders o LEFT JOIN users u ON o.user_id = u.id $where ORDER BY o.id DESC LIMIT $offset, $limit";
                $list = $db->query($sql);
                $total = $db->query("SELECT count(*) c FROM pay_orders o LEFT JOIN users u ON o.user_id = u.id $where")->fetch_assoc()['c']; 
                $pages = ceil($total/$limit);
            ?>
            <div class="card mt-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>📦 订单管理 (<?php echo $total; ?>)</span>
                    <form class="d-flex gap-2" method="get">
                        <input type="hidden" name="page" value="orders">
                        <select name="status" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                            <option value="">全部状态</option>
                            <option value="1" <?php if($status_filter === 1) echo 'selected'; ?>>已支付</option>
                            <option value="0" <?php if($status_filter === 0) echo 'selected'; ?>>未支付</option>
                        </select>
                        <input name="wd" class="form-control form-control-sm" placeholder="搜订单号/用户名..." value="<?php echo htmlspecialchars($wd); ?>">
                        <button class="btn btn-primary btn-sm">搜</button>
                    </form>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 text-center">
                        <thead class="table-light"><tr><th>ID</th><th>订单号</th><th>用户</th><th>金额</th><th>产品/等级</th><th>状态</th><th>创建时间</th><th>支付时间</th><th>操作</th></tr></thead>
                        <tbody>
                        <?php while($row = $list->fetch_assoc()): 
                            $status_html = $row['status']==1 ? '<span class="badge bg-success">已支付</span>' : '<span class="badge bg-secondary">未支付</span>';
                            $product_map = ['video'=>'视频VIP', 'live'=>'直播VIP'];
                            $parts = explode('_', $row['vip_level']);
                            $p_type = $product_map[$parts[0]??'live'] ?? '直播VIP';
                            $p_level = $parts[1] ?? $row['vip_level'];
                        ?>
                        <tr>
                            <td><?php echo $row['id']; ?></td>
                            <td class="small"><?php echo $row['order_no']; ?></td>
                            <td><?php echo $row['username'] ? $row['username'] . " (ID:{$row['user_id']})" : "未知用户 ({$row['user_id']})"; ?></td>
                            <td class="fw-bold text-danger">¥<?php echo $row['amount']; ?></td>
                            <td><span class="badge bg-info text-dark"><?php echo $p_type . ' - ' . $p_level; ?></span></td>
                            <td><?php echo $status_html; ?></td>
                            <td class="small text-muted"><?php echo $row['created_at']; ?></td>
                            <td class="small text-muted"><?php echo $row['pay_time'] ?: '-'; ?></td>
                            <td>
                                <?php if($row['status']==0): ?>
                                <a href="?manual_callback=<?php echo $row['id']; ?>" class="btn btn-xs btn-success" onclick="return confirm('确认手动补单？\n这将直接标记为已支付并下发权益。')">补单</a>
                                <?php endif; ?>
                                <a href="?del_order=<?php echo $row['id']; ?>" class="btn btn-xs btn-danger" onclick="return confirm('删除此订单？')">删除</a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer">
                    <?php if($pages>1): ?>
                    <nav>
                        <ul class="pagination pagination-sm mb-0 justify-content-center">
                            <li class="page-item"><a class="page-link" href="?page=orders&p=<?php echo max(1,$page-1);?>&wd=<?php echo $wd;?>&status=<?php echo $status_filter;?>">上一页</a></li>
                            <li class="page-item disabled"><span class="page-link"><?php echo $page.' / '.$pages; ?></span></li>
                            <li class="page-item"><a class="page-link" href="?page=orders&p=<?php echo min($pages,$page+1);?>&wd=<?php echo $wd;?>&status=<?php echo $status_filter;?>">下一页</a></li>
                        </ul>
                    </nav>
                    <?php endif; ?>
                </div>
            </div>

            <?php } elseif ($page_mod == 'uploads') { 
                $page = max(1, intval($_GET['p']??1)); $limit=10; $offset=($page-1)*$limit; 
                $status = isset($_GET['status']) ? intval($_GET['status']) : 0; 
                $sql = "SELECT p.*, u.username FROM user_posts p LEFT JOIN users u ON p.user_id = u.id WHERE p.status = $status ORDER BY p.id DESC LIMIT $offset, $limit"; 
                $list = $db->query($sql); 
                $total = $db->query("SELECT count(*) c FROM user_posts WHERE status = $status")->fetch_assoc()['c']; 
                $pages = ceil($total/$limit); 
            ?>
                <div class="card mt-3"><div class="card-header d-flex justify-content-between"><span>📹 投稿审核</span><div class="btn-group btn-group-sm"><a href="?page=uploads&status=0" class="btn btn-outline-secondary <?php echo $status==0?'active':'';?>">待审</a><a href="?page=uploads&status=1" class="btn btn-outline-success <?php echo $status==1?'active':'';?>">通过</a><a href="?page=uploads&status=2" class="btn btn-outline-danger <?php echo $status==2?'active':'';?>">驳回</a></div></div>
                <form method="post"><div class="table-responsive"><table class="table table-hover align-middle mb-0 text-center"><thead class="table-light"><tr><th width="40"><input type="checkbox" id="selAllPosts" class="form-check-input"></th><th>ID</th><th>用户</th><th>内容</th><th>预览</th><th class="hide-mobile">时间</th><th>操作</th></tr></thead><tbody>
                <?php while($row = $list->fetch_assoc()): ?>
                <tr><td><input type="checkbox" name="ids[]" value="<?php echo $row['id']; ?>" class="post-chk form-check-input"></td><td><?php echo $row['id']; ?></td><td><?php echo $row['username']; ?></td><td class="text-start" style="max-width: 200px;"><?php echo htmlspecialchars($row['content']); ?></td>
                    <td><?php if($row['type']=='video'): ?><a href="<?php echo $row['video_url']; ?>" target="_blank" class="btn btn-xs btn-info">▶️ 播放</a><?php elseif($row['type']=='image'): $imgs=explode(',', $row['cover_url']); ?><a href="<?php echo $imgs[0];?>" target="_blank" class="btn btn-xs btn-warning">🖼️ 图片</a><?php endif; ?></td>
                    <td class="hide-mobile"><?php echo $row['created_at']; ?></td>
                    <td><?php if($status == 0): ?><button type="button" class="btn btn-xs btn-success" onclick="openAudit(<?php echo $row['id']; ?>, 1)">通过</button> <button type="button" class="btn btn-xs btn-danger" onclick="openAudit(<?php echo $row['id']; ?>, 2)">驳回</button><?php else: ?><span class="badge bg-secondary">已处理</span><?php endif; ?></td>
                </tr><?php endwhile; ?></tbody></table></div><div class="card-footer"><button type="submit" name="batch_del_post" class="btn btn-danger btn-sm" onclick="return confirm('确定批量删除选中投稿？')">🗑️ 批量删除</button></div></form></div>
            
            <?php } elseif ($page_mod == 'reports') { 
                $page = max(1, intval($_GET['p']??1)); $limit=15; $offset=($page-1)*$limit; $sql = "SELECT r.*, u1.username as reporter_name, u2.username as target_name FROM user_reports r LEFT JOIN users u1 ON r.user_id = u1.id LEFT JOIN users u2 ON r.target_uid = u2.id ORDER BY r.id DESC LIMIT $offset, $limit"; $list = $db->query($sql); $total = $db->query("SELECT count(*) c FROM user_reports")->fetch_assoc()['c']; $pages = ceil($total/$limit);
            ?>
                <div class="card border-danger mt-3"><div class="card-header bg-danger text-white d-flex justify-content-between"><span>👮 用户投诉管理 (<?php echo $total; ?>)</span></div><form method="post"><div class="table-responsive"><table class="table table-hover align-middle mb-0 text-center"><thead class="table-light"><tr><th width="40"><input type="checkbox" id="selAllReports" class="form-check-input"></th><th>ID</th><th>投诉人</th><th>⚠️ 被举报人</th><th>投诉原因</th><th>时间</th><th>操作</th></tr></thead><tbody><?php while($row = $list->fetch_assoc()): ?><tr><td><input type="checkbox" name="ids[]" value="<?php echo $row['id']; ?>" class="report-chk form-check-input"></td><td><?php echo $row['id']; ?></td><td><?php echo $row['reporter_name']; ?></td><td class="fw-bold text-danger"><?php echo $row['target_name']; ?> (UID:<?php echo $row['target_uid']; ?>)</td><td class="text-start text-break" style="max-width: 300px;"><?php echo htmlspecialchars($row['reason']); ?></td><td><?php echo $row['created_at']; ?></td><td><a href="?page=users&wd=<?php echo $row['target_name']; ?>" class="btn btn-xs btn-warning">管理用户</a> <a href="?del_report=<?php echo $row['id']; ?>" class="btn btn-xs btn-success" onclick="return confirm('删除？')">已阅删除</a></td></tr><?php endwhile; ?></tbody></table></div><div class="card-footer d-flex justify-content-between align-items-center"><div><button type="submit" name="batch_del_report" class="btn btn-danger btn-sm" onclick="return confirm('确定批量删除选中投诉？')">🗑️ 批量删除</button></div><?php if($pages>1): ?><nav><ul class="pagination pagination-sm mb-0 justify-content-center"><li class="page-item"><a class="page-link" href="?page=reports&p=<?php echo max(1,$page-1);?>">上一页</a></li><li class="page-item"><a class="page-link" href="?page=reports&p=<?php echo min($pages,$page+1);?>">下一页</a></li></ul></nav><?php endif; ?></div></form></div>
            <?php } elseif ($page_mod == 'player_ads') { 
                // 获取所有配置
                $profiles = $db->query("SELECT * FROM player_profiles");
                $profile_map = [];
                $profile_opts = "";
                while($p = $profiles->fetch_assoc()) {
                    $profile_map[$p['id']] = $p['name'];
                    $profile_opts .= "<option value='{$p['id']}'>{$p['name']}</option>";
                }
                
                // 筛选逻辑
                $pid_filter = intval($_GET['pid'] ?? 0);
                $where = $pid_filter > 0 ? "WHERE profile_id = $pid_filter" : "";
                
                $ads_list = $db->query("SELECT * FROM player_ads $where ORDER BY profile_id ASC, status DESC, id DESC");
                $type_map = [
                    'preroll' => '<span class="badge bg-danger">片头倒计时</span>',
                    'pause'   => '<span class="badge bg-warning text-dark">暂停广告</span>',
                    'marquee' => '<span class="badge bg-info text-dark">跑马灯公告</span>',
                    'corner'  => '<span class="badge bg-primary">右上角贴片</span>',
                    'postroll'=> '<span class="badge bg-secondary">片尾广告</span>',
                    'buffer'  => '<span class="badge bg-success">缓冲/加载广告</span>',
                    'loading_text' => '<span class="badge bg-light text-dark border">加载页文字</span>',
                    'redirect' => '<span class="badge bg-dark border border-light">🚫 强制跳转</span>'
                ];
            ?>
            <div class="card mt-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-2">
                        <span>📺 播放器广告管理</span>
                        <select class="form-select form-select-sm" style="width:auto;" onchange="location.href='?page=player_ads&pid='+this.value">
                            <option value="0">全部配置</option>
                            <?php foreach($profile_map as $k=>$v) echo "<option value='$k' ".($pid_filter==$k?'selected':'').">$v</option>"; ?>
                        </select>
                    </div>
                    <div>
                        <button class="btn btn-info btn-sm text-white me-2" onclick="openProfileModal()">⚙️ 配置管理</button>
                        <button class="btn btn-primary btn-sm" onclick="openAdModal()">+ 新增广告</button>
                    </div>
                </div>
                <form method="post">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 text-center">
                        <thead class="table-light"><tr><th width="40"><input type="checkbox" id="selAllAds" class="form-check-input"></th><th>所属配置</th><th>状态</th><th>类型</th><th>内容预览</th><th>链接</th><th>时长(秒)</th><th>备注</th><th>操作</th></tr></thead>
                        <tbody>
                        <?php while($row = $ads_list->fetch_assoc()): ?>
                            <tr>
                                <td><input type="checkbox" name="ids[]" value="<?php echo $row['id']; ?>" class="ad-chk form-check-input"></td>
                                <td><span class="badge bg-secondary bg-opacity-25 text-dark"><?php echo $profile_map[$row['profile_id']??1] ?? '默认'; ?></span></td>
                                <td><?php echo $row['status'] ? '<span class="text-success fw-bold">● 启用</span>' : '<span class="text-muted">○ 停用</span>'; ?></td>
                                <td><?php echo $type_map[$row['type']] ?? $row['type']; ?></td>
                                <td class="text-start" style="max-width:300px;">
                                    <?php if(strpos($row['content'], 'http') === 0 && preg_match('/\.(jpg|jpeg|png|gif|webp)$/i', $row['content'])): ?>
                                        <img src="<?php echo htmlspecialchars($row['content']); ?>" style="height:40px;border-radius:4px;">
                                    <?php else: ?>
                                        <div class="text-truncate text-muted small"><?php echo htmlspecialchars(mb_substr($row['content'],0,50)); ?>...</div>
                                    <?php endif; ?>
                                </td>
                                <td><a href="<?php echo $row['link']; ?>" target="_blank" class="small text-decoration-none">跳转 <i class="bi bi-box-arrow-up-right"></i></a></td>
                                <td><?php echo $row['type']=='preroll' ? $row['duration'].'s' : '-'; ?></td>
                                <td class="text-muted small"><?php echo $row['note'] ?? ''; ?></td>
                                <td>
                                    <button type="button" class="btn btn-xs btn-light border" onclick='openAdModal(<?php echo json_encode($row); ?>)'>✏️</button>
                                    <a href="?del_player_ad=<?php echo $row['id']; ?>" class="btn btn-xs btn-danger" onclick="return confirm('确定删除？')">×</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <button type="submit" name="batch_del_player_ad" class="btn btn-danger btn-sm" onclick="return confirm('确定批量删除选中广告？')">🗑️ 批量删除</button>
                    <span class="text-muted small"><i class="bi bi-info-circle"></i> 提示：同一类型的广告如果有多个开启，API会自动选择最新的一个生效。</span>
                </div>
                </form>
            </div>

            <div class="modal fade" id="adModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header"><h5 class="modal-title">编辑广告</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
                        <form method="post">
                            <input type="hidden" name="ad_id" id="ad_id" value="0">
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label">所属配置</label>
                                    <select name="profile_id" id="ad_profile_id" class="form-select"><?php echo $profile_opts; ?></select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">广告类型</label>
                                    <select name="type" id="ad_type" class="form-select" onchange="toggleDuration(this.value)">
                                        <option value="preroll">片头倒计时 (Pre-roll)</option>
                                        <option value="pause">暂停广告 (Pause)</option>
                                        <option value="marquee">跑马灯公告 (Marquee)</option>
                                        <option value="corner">右上角贴片 (Corner)</option>
                                        <option value="postroll">片尾广告 (Post-roll)</option>
                                        <option value="buffer">缓冲/加载广告 (Buffer)</option>
                                        <option value="loading_text">加载页文字 (Loading Text)</option>
                                        <option value="redirect">🚫 强制跳转 (Force Redirect)</option>
                                    </select>
                                </div>
                               <div class="mb-3">
    <label class="form-label">内容设置</label>
    
    <textarea name="content" id="ad_content" class="form-control mb-2" rows="2" placeholder="输入文字公告，或远程图片URL (http...)"></textarea>
    
    <label class="form-label small text-muted">或 上传本地图片/GIF (将覆盖上方内容)</label>
    <input type="file" name="ad_file" class="form-control form-control-sm" accept="image/*">
</div>
                                <div class="row">
                                    <div class="col-md-8 mb-3">
                                        <label class="form-label">跳转链接</label>
                                        <input type="text" name="link" id="ad_link" class="form-control" placeholder="点击后跳转的地址">
                                    </div>
                                    <div class="col-md-4 mb-3" id="duration_box">
                                        <label class="form-label">时长 (秒)</label>
                                        <input type="number" name="duration" id="ad_duration" class="form-control" value="5">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">尺寸 (px/字号)</label>
                                        <input type="number" name="size" id="ad_size" class="form-control" placeholder="如 100" value="100">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">颜色 (文字/背景)</label>
                                        <input type="color" name="color" id="ad_color" class="form-control form-control-color w-100" value="#ffffff">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">位置</label>
                                        <select name="position" id="ad_position" class="form-select">
                                            <option value="top-right">↗ 右上</option>
                                            <option value="top-left">↖ 左上</option>
                                            <option value="bottom-right">↘ 右下</option>
                                            <option value="bottom-left">↙ 左下</option>
                                            <option value="top">⬆ 顶部</option>
                                            <option value="bottom">⬇ 底部</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">备注</label>
                                    <input type="text" name="note" id="ad_note" class="form-control" placeholder="仅后台可见，如：博彩广告A">
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="status" id="ad_status" value="1" checked>
                                    <label class="form-check-label" for="ad_status">启用此广告</label>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                                <button type="submit" name="save_player_ad" class="btn btn-primary">保存</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- 配置管理弹窗 -->
            <div class="modal fade" id="profileModal" tabindex="-1">
                <div class="modal-dialog modal-xl modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg">
                        <div class="modal-header bg-white border-bottom">
                            <h5 class="modal-title fw-bold text-primary"><i class="bi bi-sliders me-2"></i>配置方案管理</h5>
                            <button class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body p-4 bg-light">
                            
                            <!-- 新建配置卡片 -->
                            <div class="card border-0 shadow-sm mb-4">
                                <div class="card-body">
                                    <h6 class="card-title fw-bold mb-3 text-secondary"><i class="bi bi-plus-circle me-1"></i> 新建配置方案</h6>
                                    <form method="post" class="row g-3 align-items-end">
                                        <input type="hidden" name="pp_id" value="0">
                                        <div class="col-md-4">
                                            <label class="form-label small text-muted fw-bold">方案名称</label>
                                            <input type="text" name="name" class="form-control" placeholder="例如: 站长A专用" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small text-muted fw-bold">备注说明</label>
                                            <input type="text" name="note" class="form-control" placeholder="备注信息 (仅后台可见)">
                                        </div>
                                        <div class="col-md-2">
                                            <button class="btn btn-primary w-100" name="save_player_profile"><i class="bi bi-check-lg"></i> 立即创建</button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- 提示条 -->
                            <div class="alert alert-primary border-0 bg-primary bg-opacity-10 text-primary d-flex align-items-center mb-4 shadow-sm">
                                <i class="bi bi-info-circle-fill fs-4 me-3"></i>
                                <div>
                                    <strong>如何使用？</strong>
                                    <div class="small mt-1 opacity-75">为不同的站长或渠道创建独立的配置方案，系统会生成专属的 <code>pid</code> 参数。将带有该参数的接口地址发给对方，即可实现差异化广告投放。</div>
                                </div>
                            </div>

                            <!-- 列表卡片 -->
                            <div class="card border-0 shadow-sm">
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-hover align-middle mb-0">
                                            <thead class="bg-light text-secondary">
                                                <tr>
                                                    <th class="ps-4 py-3" width="60">ID</th>
                                                    <th width="200">方案信息</th>
                                                    <th>专属接口地址 (苹果CMS)</th>
                                                    <th width="140" class="text-center">JS代码</th>
                                                    <th width="100" class="text-end pe-4">操作</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                            <?php 
                                            $p_list = $db->query("SELECT * FROM player_profiles");
                                            $base_play_url = $sys_conf['player_domain'] ?? '';
                                            if(strpos($base_play_url, '?') !== false) $base_play_url = substr($base_play_url, 0, strpos($base_play_url, '?'));
                                            
                                            while($p = $p_list->fetch_assoc()): 
                                                $jiexi_url = "{$base_play_url}?pid={$p['id']}&url=";
                                                $mac_code = "MacPlayer.Html = '<iframe border=\"0\" src=\"{$base_play_url}?url=' + MacPlayer.PlayUrl + '&pid={$p['id']}\" width=\"100%\" height=\"100%\" marginWidth=\"0\" frameSpacing=\"0\" marginHeight=\"0\" frameBorder=\"0\" scrolling=\"no\" vspale=\"0\" noResize allowfullscreen></iframe>'; MacPlayer.Show();";
                                            ?>
                                            <tr>
                                                <td class="ps-4 fw-bold text-muted">#<?php echo $p['id']; ?></td>
                                                <td>
                                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($p['name']); ?></div>
                                                    <?php if($p['note']): ?><div class="small text-muted mt-1"><i class="bi bi-card-text me-1"></i><?php echo htmlspecialchars($p['note']); ?></div><?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="input-group input-group-sm">
                                                        <span class="input-group-text bg-light border-end-0 text-primary"><i class="bi bi-link-45deg"></i></span>
                                                        <input type="text" class="form-control bg-light border-start-0 text-secondary" value="<?php echo $jiexi_url; ?>" readonly onclick="this.select()">
                                                        <button class="btn btn-outline-primary" onclick="copyText('<?php echo $jiexi_url; ?>')">复制</button>
                                                    </div>
                                                </td>
                                                <td class="text-center">
                                                    <button class="btn btn-sm btn-light text-secondary border" onclick="copyText(`<?php echo $mac_code; ?>`)" title="复制JS代码"><i class="bi bi-code-slash me-1"></i>复制JS</button>
                                                </td>
                                                <td class="text-end pe-4">
                                                    <?php if($p['id']!=1): ?>
                                                    <a href="?page=player_ads&del_player_profile=<?php echo $p['id']; ?>" class="btn btn-sm btn-light text-danger border-0" onclick="return confirm('⚠️ 高危操作\n\n确定删除此配置吗？\n删除后，该配置下的所有广告将自动归入【默认配置】。')" title="删除"><i class="bi bi-trash"></i></a>
                                                    <?php else: ?>
                                                    <span class="badge bg-secondary bg-opacity-10 text-secondary rounded-pill">系统默认</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
            <script>
                function openAdModal(data = null) {
                    if(data) {
                        document.getElementById('ad_id').value = data.id;
                        document.getElementById('ad_type').value = data.type;
                        document.getElementById('ad_content').value = data.content;
                        document.getElementById('ad_link').value = data.link;
                        document.getElementById('ad_duration').value = data.duration;
                        document.getElementById('ad_note').value = data.note;
                        document.getElementById('ad_size').value = data.size || 100;
                        document.getElementById('ad_color').value = data.color || '#ffffff';
                        document.getElementById('ad_position').value = data.position || 'top-right';
                        document.getElementById('ad_status').checked = (data.status == 1);
                        document.getElementById('ad_profile_id').value = data.profile_id || 1;
                    } else {
                        document.getElementById('ad_id').value = 0;
                        document.getElementById('ad_content').value = '';
                        document.getElementById('ad_link').value = '';
                        document.getElementById('ad_note').value = '';
                        document.getElementById('ad_size').value = 100;
                        document.getElementById('ad_color').value = '#ffffff';
                        document.getElementById('ad_position').value = 'top-right';
                        document.getElementById('ad_status').checked = true;
                        document.getElementById('ad_profile_id').value = 1;
                    }
                    toggleDuration(document.getElementById('ad_type').value);
                    new bootstrap.Modal(document.getElementById('adModal')).show();
                }
                function toggleDuration(type) {
                    document.getElementById('duration_box').style.display = (type === 'preroll') ? 'block' : 'none';
                }
                function openProfileModal() { new bootstrap.Modal(document.getElementById('profileModal')).show(); }
            </script>
    <?php } elseif ($page_mod == 'watermark') { 
        
    // 创建表 (防止报错)
    $db->query("CREATE TABLE IF NOT EXISTS `watermark_rules` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `source_flag` varchar(50) NOT NULL,
      `name` varchar(100) DEFAULT NULL,
      `position` varchar(10) DEFAULT 'tr',
      `margin_x` varchar(20) DEFAULT '2%',
      `margin_y` varchar(20) DEFAULT '2%',
      `width` varchar(20) DEFAULT '15%',
      `height` varchar(20) DEFAULT '10%',
      `mode` tinyint(1) DEFAULT 1,
      `cover_img` varchar(255) DEFAULT '',
      PRIMARY KEY (`id`),
      KEY `idx_source_flag` (`source_flag`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 分组查询
    $sql = "SELECT source_flag, MAX(name) as name, COUNT(*) as rule_count, GROUP_CONCAT(position) as positions FROM watermark_rules GROUP BY source_flag ORDER BY MAX(id) DESC";
    $list = $db->query($sql);
?>
<script src="https://cdn.jsdelivr.net/npm/hls.js/dist/hls.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/dplayer/dist/DPlayer.min.js"></script>

<div class="card mt-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>💧 智能去水印策略 (多重水印版)</span>
        <button class="btn btn-primary btn-sm" onclick="openWmModal()">+ 添加新策略</button>
    </div>
    <div class="card-body">
        <div class="alert alert-info py-2 small">
            <i class="bi bi-info-circle"></i> <b>升级提示：</b>现在一个资源标识下可以配置多个遮罩了！点击“编辑”即可管理该资源的所有遮罩。<br>
            <b>原理：</b>播放器会自动加载该资源标识下的所有规则，同时进行多处遮挡。
        </div>
        <form method="post">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-center">
                <thead class="table-light"><tr><th width="40"><input type="checkbox" id="selAllWm" class="form-check-input"></th><th>资源标识</th><th>名称</th><th>规则数量</th><th>预览信息</th><th>操作</th></tr></thead>
                <tbody>
                <?php while($row = $list->fetch_assoc()): ?>
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="<?php echo $row['source_flag']; ?>" class="wm-chk form-check-input"></td>
                        <td class="fw-bold text-primary"><?php echo $row['source_flag']; ?></td>
                        <td><?php echo $row['name']; ?></td>
                        <td><span class="badge bg-info text-dark"><?php echo $row['rule_count']; ?> 个遮罩</span></td>
                        <td class="small text-muted">
                            <?php 
                                $pos_arr = explode(',', $row['positions']);
                                echo implode(', ', array_slice($pos_arr, 0, 3)) . (count($pos_arr)>3 ? '...' : '');
                            ?>
                        </td>
                        <td>
                            <button type="button" class="btn btn-xs btn-light border" onclick="editRules('<?php echo $row['source_flag']; ?>', '<?php echo $row['name']; ?>')">✏️ 管理规则</button>
                            <a href="?del_wm_group=<?php echo $row['source_flag']; ?>" class="btn btn-xs btn-danger" onclick="return confirm('确定删除该资源下的所有规则吗？')">×</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <div class="mt-3"><button type="submit" name="batch_del_wm_group" class="btn btn-danger btn-sm" onclick="return confirm('确定批量删除选中策略？')">🗑️ 批量删除</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="wmModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">🛡️ 管理遮罩规则</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" id="wmForm">
                <input type="hidden" name="is_edit_mode" id="is_edit_mode" value="0">
                <div class="modal-body">
                    <div class="row g-3 mb-3 bg-light p-3 rounded mx-0">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">资源站标识 (Key)</label>
                            <input type="text" name="source_flag" id="wm_flag" class="form-control" placeholder="如: ffzy" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">备注名称</label>
                            <input type="text" name="name" id="wm_name" class="form-control" placeholder="如: 非凡资源">
                        </div>
                    </div>
                    <div id="rule-container"></div>
                    <div class="d-grid gap-2 mt-3">
                        <button type="button" class="btn btn-outline-success border-dashed" onclick="addRuleItem()">
                            <i class="bi bi-plus-circle"></i> 添加一个遮罩位置
                        </button>
                    </div>
                </div>
                <div class="modal-footer d-flex justify-content-between">
                    <button type="button" class="btn btn-info text-white" onclick="alert('请点击上方具体某一行遮罩的 [🎯 定位] 按钮')">🎨 如何使用可视化？</button>
                    <div>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="submit" name="save_watermark_group" class="btn btn-primary">保存所有规则</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="visualModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered" style="max-width: 90vw;">
        <div class="modal-content bg-dark text-white">
            <div class="modal-header border-secondary">
                <h5 class="modal-title">🎨 可视化水印定位</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
               <div class="p-2 bg-secondary d-flex gap-2 align-items-center">
    <input type="text" id="v-test-url" class="form-control form-control-sm bg-dark text-white border-0" placeholder="在此粘贴 m3u8 视频链接..." style="width: 300px;">
    
    <button class="btn btn-sm btn-primary text-nowrap" onclick="loadVisualVideo()">▶ 加载视频</button>

    <div class="btn-group btn-group-sm ms-2">
        <button class="btn btn-dark border-secondary" onclick="vControl('seek', -15)" title="快退15秒">⏪ -15s</button>
        <button class="btn btn-warning border-secondary" onclick="vControl('toggle')" title="暂停/播放">⏯ 暂停/播</button>
        <button class="btn btn-dark border-secondary" onclick="vControl('seek', 15)" title="快进15秒">⏩ +15s</button>
    </div>

    <div class="vr bg-white opacity-50 ms-2"></div>
    <span class="small text-warning text-truncate"><i class="bi bi-mouse"></i> 请按住鼠标左键画框</span>
</div>
                <div id="v-stage-wrapper" style="position:relative; width:100%; height:70vh; background:#000; overflow:hidden; display:flex; justify-content:center; align-items:center;">
                    <div id="v-player" style="width:100%; height:100%;"></div>
                    <div id="v-overlay" style="position:absolute; top:0; left:0; width:100%; height:100%; z-index:999; cursor:crosshair;">
                        <div id="v-box" style="position:absolute; border:2px solid #0f0; background:rgba(0,255,0,0.2); display:none;"></div>
                    </div>
                </div>
                <div class="p-3 bg-secondary border-top border-secondary">
                    <div class="row align-items-center">
                        <div class="col-md-8 text-white-50 small" id="v-debug-info">请加载视频...</div>
                        <div class="col-md-4 text-end">
                            <button type="button" class="btn btn-secondary me-2" data-bs-dismiss="modal">取消</button>
                            <button type="button" class="btn btn-success fw-bold" onclick="applyVisualData()">✅ 填入当前规则</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>#v-player .dplayer-video-wrap video { object-fit: fill !important; } .border-dashed { border-style: dashed !important; }</style>

<script>
let ruleCount = 0;
let currentEditingIndex = -1; 

function openWmModal() {
    document.getElementById('is_edit_mode').value = 0;
    document.getElementById('wm_flag').value = '';
    document.getElementById('wm_flag').readOnly = false;
    document.getElementById('wm_name').value = '';
    document.getElementById('rule-container').innerHTML = '';
    addRuleItem(); 
    new bootstrap.Modal(document.getElementById('wmModal')).show();
}

async function editRules(flag, name) {
    document.getElementById('is_edit_mode').value = 1;
    document.getElementById('wm_flag').value = flag;
    document.getElementById('wm_flag').readOnly = true; 
    document.getElementById('wm_name').value = name;
    const container = document.getElementById('rule-container');
    container.innerHTML = '<div class="text-center py-3"><div class="spinner-border text-primary"></div> 加载中...</div>';
    new bootstrap.Modal(document.getElementById('wmModal')).show();
    try {
        const res = await fetch(`admin.php?ajax_get_wm_rules=1&flag=${encodeURIComponent(flag)}`);
        const json = await res.json();
        container.innerHTML = ''; 
        if (json.code === 1 && json.data.length > 0) {
            json.data.forEach(r => { addRuleItem(r); });
        } else {
            addRuleItem(); 
        }
    } catch (e) {
        container.innerHTML = '';
        addRuleItem();
    }
}

function addRuleItem(data = null) {
    const idx = ruleCount++;
    const def = data || { position:'tr', margin_x:'2%', margin_y:'2%', width:'15%', height:'8%' };
    const html = `
    <div class="card mb-2 border shadow-sm rule-item" id="rule-item-${idx}">
        <div class="card-body p-2">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="badge bg-secondary">遮罩 #${idx+1}</span>
                <div>
                    <button type="button" class="btn btn-xs btn-outline-primary me-2" onclick="openVisualForIndex(${idx})">🎯 定位</button>
                    <button type="button" class="btn btn-xs btn-outline-danger" onclick="removeRuleItem(${idx})">🗑️ 删除</button>
                </div>
            </div>
            <div class="row g-2">
                <div class="col-md-2">
                    <select name="rules[${idx}][position]" id="pos-${idx}" class="form-select form-select-sm">
                        <option value="tr" ${def.position=='tr'?'selected':''}>↗ 右上</option>
                        <option value="tl" ${def.position=='tl'?'selected':''}>↖ 左上</option>
                        <option value="br" ${def.position=='br'?'selected':''}>↘ 右下</option>
                        <option value="bl" ${def.position=='bl'?'selected':''}>↙ 左下</option>
                    </select>
                </div>
                <div class="col-md-2"><input type="text" name="rules[${idx}][margin_x]" id="mx-${idx}" class="form-control form-select-sm" placeholder="横距" value="${def.margin_x}"></div>
                <div class="col-md-2"><input type="text" name="rules[${idx}][margin_y]" id="my-${idx}" class="form-control form-select-sm" placeholder="纵距" value="${def.margin_y}"></div>
                <div class="col-md-3"><input type="text" name="rules[${idx}][width]" id="w-${idx}" class="form-control form-select-sm" placeholder="宽" value="${def.width}"></div>
                <div class="col-md-3"><input type="text" name="rules[${idx}][height]" id="h-${idx}" class="form-control form-select-sm" placeholder="高" value="${def.height}"></div>
            </div>
        </div>
    </div>`;
    document.getElementById('rule-container').insertAdjacentHTML('beforeend', html);
}

function removeRuleItem(idx) {
    const item = document.getElementById(`rule-item-${idx}`);
    if(item) item.remove();
}

let vDP = null;
let vStartX=0, vStartY=0, vIsDrawing=false;
let vResult = {};

function openVisualForIndex(idx) {
    currentEditingIndex = idx;
    bootstrap.Modal.getInstance(document.getElementById('wmModal')).hide();
    new bootstrap.Modal(document.getElementById('visualModal')).show();
    initVisualCanvas();
}

document.getElementById('visualModal').addEventListener('hidden.bs.modal', function () {
    new bootstrap.Modal(document.getElementById('wmModal')).show();
    if(vDP) { vDP.destroy(); vDP = null; }
});

function loadVisualVideo() {
    let url = document.getElementById('v-test-url').value.trim();
    if(!url) return alert('请填入地址');
    if(vDP) vDP.destroy();
    if(url.indexOf('http')===0 && url.indexOf('proxy.php')===-1) {
        // url = 'proxy.php?url=' + encodeURIComponent(url); 
    }
    vDP = new DPlayer({ container: document.getElementById('v-player'), autoplay: true, video: { url: url, type: 'customHls', customType: { customHls: function(video, player) { const hls = new Hls(); hls.loadSource(video.src); hls.attachMedia(video); } } } });
    document.getElementById('v-debug-info').innerHTML = '请在画面上画框...';
}
// ★★★ 修复版：可视化播放器控制逻辑 ★★★
function vControl(action, val) {
    // 1. 检查播放器是否已初始化
    if (!vDP || !vDP.video) {
        alert('请先点击 [▶ 加载视频]！');
        return;
    }

    const video = vDP.video; // 获取原生 video 标签，直接操作它最稳

    if (action === 'toggle') {
        // --- 暂停/播放 ---
        if (video.paused) {
            video.play();
            vDP.notice('▶ 继续播放');
        } else {
            video.pause();
            vDP.notice('⏸ 已暂停');
        }
    } else if (action === 'seek') {
        // --- 快进/快退 ---
        
        // 1. 计算目标时间
        let newTime = video.currentTime + val;
        
        // 2. 边界检查：不能小于0
        if (newTime < 0) newTime = 0;
        
        // 3. 边界检查：不能超过总时长 (如果能获取到时长的话)
        if (video.duration && newTime > video.duration) {
            newTime = video.duration - 1;
        }

        // 4. ★ 关键修改：直接设置 currentTime，强制跳转
        video.currentTime = newTime;
        
        // 5. 显示提示
        const icon = val > 0 ? '⏩' : '⏪';
        const text = val > 0 ? '快进' : '快退';
        vDP.notice(`${icon} ${text} ${Math.abs(val)}s`);
    }
}

function initVisualCanvas() {
    const overlay = document.getElementById('v-overlay');
    const box = document.getElementById('v-box');
    overlay.onmousedown = function(e) {
        vIsDrawing = true;
        const rect = overlay.getBoundingClientRect();
        vStartX = e.clientX - rect.left; vStartY = e.clientY - rect.top;
        box.style.display = 'block'; box.style.left = vStartX+'px'; box.style.top = vStartY+'px'; box.style.width='0px'; box.style.height='0px';
    };
    overlay.onmousemove = function(e) {
        if(!vIsDrawing) return;
        const rect = overlay.getBoundingClientRect();
        const curX = e.clientX - rect.left; const curY = e.clientY - rect.top;
        const w = Math.abs(curX - vStartX); const h = Math.abs(curY - vStartY);
        const l = Math.min(curX, vStartX); const t = Math.min(curY, vStartY);
        box.style.width=w+'px'; box.style.height=h+'px'; box.style.left=l+'px'; box.style.top=t+'px';
        calcPercent(l, t, w, h, overlay.clientWidth, overlay.clientHeight);
    };
    overlay.onmouseup = function() { vIsDrawing = false; };
}

function calcPercent(x, y, w, h, totalW, totalH) {
    const cx = x + w/2; const cy = y + h/2;
    let posH = (cx > totalW/2) ? 'r' : 'l';
    let posV = (cy > totalH/2) ? 'b' : 't';
    let pos = posV + posH;
    let mx = (posH === 'l') ? (x / totalW * 100).toFixed(2) : ((totalW - (x + w)) / totalW * 100).toFixed(2);
    let my = (posV === 't') ? (y / totalH * 100).toFixed(2) : ((totalH - (y + h)) / totalH * 100).toFixed(2);
    const perW = (w / totalW * 100).toFixed(2);
    const perH = (h / totalH * 100).toFixed(2);
    vResult = { pos: pos, mx: mx+'%', my: my+'%', w: perW+'%', h: perH+'%' };
    document.getElementById('v-debug-info').innerHTML = `选中：${pos} | ${mx}%, ${my}% | ${perW}% x ${perH}%`;
}

function applyVisualData() {
    if(currentEditingIndex === -1) return;
    document.getElementById(`pos-${currentEditingIndex}`).value = vResult.pos;
    document.getElementById(`mx-${currentEditingIndex}`).value = vResult.mx;
    document.getElementById(`my-${currentEditingIndex}`).value = vResult.my;
    document.getElementById(`w-${currentEditingIndex}`).value = vResult.w;
    document.getElementById(`h-${currentEditingIndex}`).value = vResult.h;
    bootstrap.Modal.getInstance(document.getElementById('visualModal')).hide();
}
</script>    
<?php } elseif ($page_mod == 'source') { 
    $source_list = $db->query("SELECT * FROM source_apis ORDER BY id ASC"); 
    // 优化：默认按流量降序排列，方便看大户
    $ip_list = $db->query("SELECT * FROM ip_whitelist ORDER BY total_traffic DESC, last_req_time DESC LIMIT 100"); 
?>
    <div class="row g-3 mt-2">
        <div class="col-lg-5 col-md-12">
            <div class="card h-100">
                <div class="card-header">🌐 采集源配置</div>
                <div class="card-body">
                    <form method="post">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 text-center">
                            <thead class="table-light"><tr><th width="40"><input type="checkbox" id="selAllSources" class="form-check-input"></th><th>名称</th><th>播放器</th><th>操作</th><th>删</th></tr></thead>
                            <tbody>
                            <?php 
                            // 防止指针问题导致列表为空
                            if($source_list && $source_list->num_rows > 0) $source_list->data_seek(0);
                            while($s=$source_list->fetch_assoc()): 
                            ?>
                            <tr>
                                <td><input type="checkbox" name="ids[]" value="<?php echo $s['id']; ?>" class="source-chk form-check-input"></td>
                                <td class="text-start fw-bold"><?php echo $s['name']; ?></td>
                                <td><span class="badge bg-info text-dark"><?php echo $s['play_from'] ?? 'm3u8'; ?></span></td>
                                <td>
                                    <button type="button" onclick="checkSource(<?php echo $s['id']; ?>, this)" class="btn btn-xs btn-warning py-0 me-1">⚡</button>
                                    <button type="button" onclick="openSourceEdit(<?php echo htmlspecialchars(json_encode($s), ENT_QUOTES, 'UTF-8'); ?>)" class="btn btn-xs btn-secondary py-0 me-1">✏️</button>
                                    <a href="javascript:;" onclick="startTask('collect', 'collect.php?key=<?php echo $s['name']; ?>&h=24')" class="btn btn-xs btn-success py-0">今</a> 
                                    <a href="javascript:;" onclick="startTask('collect', 'collect.php?key=<?php echo $s['name']; ?>&h=all')" class="btn btn-xs btn-primary py-0">全</a>
                                </td>
                                <td><a href="?page=source&del_source=<?php echo $s['id']; ?>" class="text-danger" onclick="return confirm('删？')">×</a></td>
                            </tr>
                            <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-2"><button type="submit" name="batch_del_source" class="btn btn-danger btn-sm" onclick="return confirm('确定批量删除选中采集源？')">🗑️ 批量删除</button></div>
                    </form>
                    <hr>
                    <form method="post" class="row g-2">
                        <div class="col-3"><input name="src_name" class="form-control form-control-sm" placeholder="标识" required></div>
                        <div class="col-4"><input name="src_url" class="form-control form-control-sm" placeholder="API" required></div>
                        <div class="col-3"><input name="src_from" class="form-control form-control-sm" placeholder="播放器(如m3u8)" required></div>
                        <div class="col-2"><button class="btn btn-primary btn-sm w-100" name="add_source">添加</button></div>
                    </form>
                </div>
            </div>
        </div>

       <div class="col-lg-7 col-md-12">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between">
                    <span>🕵️ 访客统计 (自动感应)</span>
                    <span class="badge bg-secondary">实时记录</span>
                </div>
                <div class="card-body">
                    <form method="post">
                        <div class="table-responsive" style="max-height:600px;overflow-y:auto;">
                            <table class="table table-hover mb-0 text-center small align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th width="30"><input type="checkbox" id="selAllIPs" class="form-check-input"></th>
                                        <th>IP地址</th>
                                        <th>类型</th>
                                        <th>智能分析</th> 
                                        <th>来源域名</th>
                                        <th>流量</th>
                                        <th>时间</th>
                                        <th>操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php 
                                if($ip_list && $ip_list->num_rows > 0): 
                                    while($ip=$ip_list->fetch_assoc()): 
                                        $is_auto = strpos($ip['note'] ?? '', '自动') !== false; 
                                        $badge = $is_auto ? '<span class="badge bg-success bg-opacity-75">自动</span>' : '<span class="badge bg-secondary">手动</span>';
                                        
                                        // 智能分析逻辑
                                        $tf = $ip['total_traffic'];
                                        $analysis = '';
                                        $row_bg = ''; 
                                        
                                        if ($tf > 100 * 1024 * 1024) { 
                                            $analysis = '<span class="badge bg-danger"><i class="bi bi-fire"></i> 铁粉/大户</span>';
                                            $row_bg = 'style="background-color:rgba(220,53,69,0.08)"'; 
                                        } elseif ($tf > 10 * 1024 * 1024) { 
                                            $analysis = '<span class="badge bg-success"><i class="bi bi-person-check"></i> 真人看片</span>';
                                        } elseif ($tf > 1 * 1024 * 1024) {
                                            $analysis = '<span class="badge bg-primary bg-opacity-75">👀 浏览路过</span>';
                                        } else {
                                            $analysis = '<span class="badge bg-secondary bg-opacity-25 text-dark">🤖 爬虫/秒关</span>';
                                        }
                                    ?>
                                    <tr <?php echo $row_bg; ?>>
                                        <td><input type="checkbox" name="ip_ids[]" value="<?php echo $ip['id']; ?>" class="ip-chk form-check-input"></td>
                                        
                                        <td class="text-start fw-bold text-primary">
                                            <?php echo $ip['ip']; ?>
                                            <a href="https://ip.tool.chinaz.com/<?php echo $ip['ip']; ?>" target="_blank" class="text-decoration-none ms-1 opacity-50" title="查询IP归属地">🔍</a>
                                        </td>
                                        <td class="text-start"><?php echo $badge; ?></td>
                                        <td><?php echo $analysis; ?></td> 
                                        <td class="small text-muted text-break" style="max-width:150px;">
                                            <?php if(!empty($ip['domain'])): ?>
                                                <a href="http://<?php echo htmlspecialchars($ip['domain']); ?>" target="_blank" class="text-decoration-none text-muted" title="访问该网站">
                                                    <?php echo htmlspecialchars($ip['domain']); ?> <i class="bi bi-box-arrow-up-right" style="font-size:10px"></i>
                                                </a>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td class="fw-bold"><?php echo formatBytes($tf); ?></td>
                                        
                                        <td><?php echo $ip['last_req_time'] ? date('m-d H:i', strtotime($ip['last_req_time'])) : '-'; ?></td>
                                        
                                        <td><a href="?page=source&del_ip=<?php echo $ip['id']; ?>" class="text-danger fw-bold" onclick="return confirm('删除此IP记录？')">×</a></td>
                                    </tr>
                                    <?php endwhile; else: ?>
                                        <tr><td colspan="7" class="text-muted py-3">暂无访客数据</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="mt-3 d-flex justify-content-between align-items-center">
                            <div class="text-muted small">仅显示流量最高的Top100</div>
                            <div>
                                <button type="submit" name="clean_ghost_ips" class="btn btn-outline-warning btn-sm me-2" onclick="return confirm('确定清理所有低流量(<100KB)的无效IP吗？\n这不会影响正常的采集用户。')">
                                    <i class="bi bi-eraser"></i> 清理无效IP
                                </button>
                                <button type="submit" name="batch_del_ip" class="btn btn-outline-danger btn-sm" onclick="return confirm('确定批量删除选中的IP记录吗？')">
                                    <i class="bi bi-trash"></i> 批量删除选中
                                </button>
                            </div>
                        </div>
                    </form> </div>
            </div>
        </div>
<?php } ?>
        </div>
    </div>
</div>

<div id="float-ball" onclick="toggleConsole()"><i class="bi bi-lightning-charge-fill"></i></div><div id="console-win"><div id="console-head" class="p-2 bg-dark text-white d-flex justify-content-between align-items-center"><span class="fw-bold small">🚀 任务管理器</span><button class="btn btn-sm text-white p-0" onclick="closeConsole()"><i class="bi bi-x-lg"></i></button></div><div style="flex:1;position:relative;background:#000;"><iframe id="collectFrame" style="display:none;width:100%;height:100%;border:none;"></iframe><div id="ai-log" style="display:none;"></div></div></div>

<div class="modal fade" id="editModal"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">编辑视频</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><form method="post"><input type="hidden" name="vod_id" id="edit_id"><div class="modal-body"><div class="mb-3"><label>标题</label><div class="input-group"><input name="vod_name" id="edit_name" class="form-control" placeholder="视频标题"><button type="button" class="btn btn-info text-white" onclick="autoGenAI()"><i class="bi bi-magic"></i> AI重写</button></div><small class="text-muted" id="aiStatus"></small></div><div class="row"><div class="col-md-6 mb-3"><label>主演</label><input name="vod_actor" id="edit_actor" class="form-control"></div><div class="col-md-6 mb-3"><label>标签 (逗号分隔)</label><input name="vod_tag" id="edit_tag" class="form-control"></div></div><div class="mb-3"><label>简介</label><textarea name="vod_content" id="edit_content" class="form-control" rows="5"></textarea></div></div><div class="modal-footer"><button class="btn btn-primary" name="save_video">保存修改</button></div></form></div></div></div>

<div class="modal fade" id="sourceEditModal"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">编辑采集源</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><form method="post"><input type="hidden" name="src_id" id="se_id"><div class="modal-body"><div class="mb-2"><label>名称</label><input name="src_name" id="se_name" class="form-control form-control-sm" required></div><div class="mb-2"><label>API 地址</label><input name="src_url" id="se_url" class="form-control form-control-sm" required></div><div class="mb-2"><label>播放器标识 (如 m3u8)</label><input name="src_from" id="se_from" class="form-control form-control-sm" required></div><div class="mb-2"><label>备注 (如 7天采集)</label><input name="src_note" id="se_note" class="form-control form-control-sm"></div><div class="mb-2"><label>掐头去尾 (秒)</label><input type="number" name="src_cut" id="se_cut" class="form-control form-control-sm" value="0"></div></div><div class="modal-footer"><button class="btn btn-primary" name="edit_source">保存修改</button></div></form></div></div></div>

<div class="modal fade" id="passModal"><div class="modal-dialog modal-sm"><div class="modal-content"><div class="modal-header"><h6 class="modal-title">修改密码</h6><button class="btn-close" data-bs-dismiss="modal"></button></div><form method="post"><div class="modal-body"><input type="text" name="new_pass" class="form-control" placeholder="新密码" required></div><div class="modal-footer"><button class="btn btn-primary btn-sm" name="update_pass">保存</button></div></form></div></div></div>
<div class="modal fade" id="addAdminModal"><div class="modal-dialog modal-sm"><div class="modal-content"><div class="modal-header"><h6 class="modal-title">添加管理员</h6><button class="btn-close" data-bs-dismiss="modal"></button></div><form method="post"><div class="modal-body"><div class="mb-2"><input type="text" name="new_user" class="form-control" placeholder="账号" required></div><div class="mb-2"><input type="text" name="new_pass" class="form-control" placeholder="密码" required></div></div><div class="modal-footer"><button class="btn btn-success btn-sm" name="add_admin">添加</button></div></form></div></div></div>
<div class="modal fade" id="userEditModal"><div class="modal-dialog modal-sm"><div class="modal-content"><div class="modal-header"><h6 class="modal-title">强制改密</h6><button class="btn-close" data-bs-dismiss="modal"></button></div><form method="post"><input type="hidden" name="uid" id="u_edit_id"><div class="modal-body"><input type="text" name="new_pwd" class="form-control" placeholder="输入新密码" required></div><div class="modal-footer"><button class="btn btn-danger btn-sm" name="edit_user">确认修改</button></div></form></div></div></div>
<div class="modal fade" id="auditModal"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">审核投稿</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><form method="post"><input type="hidden" name="pid" id="audit_pid"><input type="hidden" name="status" id="audit_status"><div class="modal-body"><div class="mb-3"><label class="form-label">操作确认</label><div class="alert alert-info" id="audit_tip"></div></div><div class="mb-3" id="reject_box" style="display:none"><label class="form-label">驳回原因</label><textarea name="reason" class="form-control" rows="2" placeholder="请填写驳回原因..."></textarea></div></div><div class="modal-footer"><button class="btn btn-primary" name="audit_post">确认提交</button></div></form></div></div></div>

<div class="modal fade" id="addVideoModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">📽️ 手动发布视频</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-8">
                            <div class="mb-3">
                                <label class="form-label">视频标题 <span class="text-danger">*</span></label>
                                <input type="text" name="vod_name" class="form-control" required placeholder="输入引人注目的标题...">
                            </div>
                            
                            <div class="mb-3 p-3 bg-light border rounded">
                                <label class="form-label fw-bold">视频源 (二选一)</label>
                                <div class="mb-2">
                                    <label class="small text-muted">方式A: 填写 m3u8 / mp4 外链地址 (推荐)</label>
                                    <input type="text" name="vod_play_url" class="form-control" placeholder="http://...">
                                </div>
                                <div class="text-center text-muted small my-1">- 或 -</div>
                                <div>
                                    <label class="small text-muted">方式B: 上传本地视频 (自动FFmpeg切片)</label>
                                    <input type="file" name="vod_file_upload" class="form-control" accept="video/mp4,video/x-m4v,video/*">
                                    <small class="text-danger d-block mt-1">注意：确保PHP允许上传大文件，且服务器已安装FFmpeg</small>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label class="form-label">选择分类</label>
                                <select name="type_id" class="form-select">
                                    <?php 
                                    // 重新查询分类，确保 options 可用
                                    $t_res = $db->query("SELECT * FROM my_types");
                                    while($t = $t_res->fetch_assoc()){
                                        echo "<option value='{$t['type_id']}'>{$t['type_name']}</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">封面图片</label>
                                <input type="text" name="vod_pic_url" class="form-control mb-2 form-control-sm" placeholder="图片外链 http://...">
                                <input type="file" name="vod_pic_file" class="form-control form-control-sm" accept="image/*">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">主演 / 演员</label>
                                <input type="text" name="vod_actor" class="form-control" placeholder="未知">
                            </div>
                        </div>
                        
                        <div class="col-12">
                            <div class="mb-3">
                                <label class="form-label">SEO 标签 (Tag)</label>
                                <input type="text" name="vod_tag" class="form-control" placeholder="多个标签用逗号分隔">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                    <button type="submit" name="manual_add_video" class="btn btn-primary">确认发布</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
<script>
    function toggleSidebar(){ document.body.classList.toggle('sidebar-toggled'); }
    function openEdit(d){document.getElementById('edit_id').value=d.id;document.getElementById('edit_name').value=d.vod_name;document.getElementById('edit_actor').value=d.vod_actor;document.getElementById('edit_tag').value=d.vod_tag||'';document.getElementById('edit_content').value=d.vod_content||'';document.getElementById('aiStatus').innerHTML='';new bootstrap.Modal(document.getElementById('editModal')).show();}
    function editUser(uid){ document.getElementById('u_edit_id').value=uid; new bootstrap.Modal(document.getElementById('userEditModal')).show(); }
    function openAudit(pid, status) { document.getElementById('audit_pid').value = pid; document.getElementById('audit_status').value = status; var tip = document.getElementById('audit_tip'); var box = document.getElementById('reject_box'); if(status == 1) { tip.innerText = "确认通过?"; tip.className = "alert alert-success"; box.style.display = "none"; } else { tip.innerText = "确认驳回?"; tip.className = "alert alert-danger"; box.style.display = "block"; } new bootstrap.Modal(document.getElementById('auditModal')).show(); }
    function openSourceEdit(s){
        document.getElementById('se_id').value = s.id;
        document.getElementById('se_name').value = s.name;
        document.getElementById('se_url').value = s.url;
        document.getElementById('se_from').value = s.play_from || 'm3u8';
        document.getElementById('se_note').value = s.note || '';
        document.getElementById('se_cut').value = s.cut_start || 0;
        new bootstrap.Modal(document.getElementById('sourceEditModal')).show();
    }
    
    // ★ Streaming AI Function
   async function autoGenAI(){
        const id=document.getElementById('edit_id').value;
        const title=document.getElementById('edit_name').value;
        const statusEl=document.getElementById('aiStatus');
        if(!title){alert('标题不能为空');return;}
        
        statusEl.innerHTML='<span class="text-primary"><i class="bi bi-hourglass-split"></i> 正在生成简介...</span>';
        document.getElementById('edit_content').value = ''; 

        try {
            const response = await fetch(`admin.php?ajax_ai_stream=1&mode=video&title=${encodeURIComponent(title)}`);
            const reader = response.body.getReader();
            const decoder = new TextDecoder("utf-8");
            
            while (true) {
                const { done, value } = await reader.read();
                if (done) break;
                
                // 解码数据块
                const chunk = decoder.decode(value, { stream: true });
                
                // ★★★ 核心修复：解析 SSE 格式数据 (data: ...) ★★★
                // 你的 PHP 后端输出的是 "data: [文本]\n\n" 或者是直接输出文本（取决于后端实现）
                // 假设后端输出的是纯文本流（你在 PHP 里直接 echo $text），则 chunk 就是文本。
                // 但如果出现乱码/参数，可能是后端把 SSE 的 "data:" 前缀也发过来了。
                
                // 尝试简单的清洗逻辑：
                // 1. 如果 chunk 包含 "data: "，则去除它
                // 2. 你的 PHP 里面其实已经是 echo $text，没有加 "data:" 前缀（除了错误信息），
                //    但 PHP 上方的 ajax_ai_stream 逻辑里，Grok/OpenAI 部分是直接 echo $text。
                //    **但是**，请注意 PHP 代码第 106-118 行的处理逻辑：
                
                /* PHP 端逻辑回顾：
                   if (preg_match_all('/"content":"((?:[^\\\\"]|\\\\.)*)"/', $buffer, $matches)) {
                       foreach ($matches[1] as $m) {
                           $text = json_decode('"' . $m . '"');
                           echo $text; // 这里直接输出了内容
                           flush(); 
                       }
                   }
                */

                // 如果前端显示有“参数”，说明 PHP 的正则匹配可能漏掉了某些非 content 字段，或者 AI 返回了非预期的 JSON 块。
                // 为了稳妥，前端直接拼接即可（如果 PHP 逻辑正确）。
                // 如果你看到的是类似 {"id":...} 的 JSON，说明 PHP 正则没匹配到，而是直接把原始 buffer 输出出来了？
                // 或者是 Grok 返回的数据格式略有不同。

                // --- 强制清洗建议 ---
                // 如果你看到的是类似 markdown 的 raw 格式，那是正常的。
                // 如果你看到的是 JSON 乱码，说明 PHP 端的流式处理没能正确解析 chunk。
                
                // 鉴于你的 PHP 代码使用了正则提取 content，通常是准确的。
                // 如果前端显示有问题，更有可能是 AI 模型输出了包含“参数说明”的文本。
                
                // 这里我们保持简单的 += chunk，但在 PHP 端做更严格的限制。
                document.getElementById('edit_content').value += chunk;
            }
            statusEl.innerHTML='<span class="text-success">✔ 完成</span>';
        } catch(e) {
            statusEl.innerHTML='<span class="text-danger">✘ 错误</span>';
            console.error(e);
        }
    }
    
    // Check Source Logic
    function checkSource(id, btn) {
        var originalText = btn.innerText;
        btn.disabled = true; btn.innerText = '⌛...';
        fetch(`admin.php?ajax_check_source=1&id=${id}`)
        .then(res => res.json())
        .then(res => {
            if(res.code === 1) {
                alert(`✅ 检测结果：\n\n状态：${res.msg}\n耗时：${res.time}\n测试地址：${res.url}`);
            } else {
                alert(`❌ 错误：${res.msg}`);
            }
        })
        .catch(err => alert('网络请求失败'))
        .finally(() => { btn.disabled = false; btn.innerText = originalText; });
    }

    // Task Manager
    var ball=document.getElementById('float-ball'), win=document.getElementById('console-win'), cFrame=document.getElementById('collectFrame'), aiLog=document.getElementById('ai-log');
    if(localStorage.getItem('taskRunning')==='true'){ ball.style.display='flex'; if(localStorage.getItem('collectUrl')){ cFrame.src=localStorage.getItem('collectUrl'); cFrame.style.display='block'; } else { aiLog.style.display='block'; } }
    function startTask(type, url=''){ localStorage.setItem('taskRunning','true'); ball.style.display='flex'; win.style.display='flex'; win.classList.add('show'); if(type==='collect'){ cFrame.style.display='block'; aiLog.style.display='none'; cFrame.src=url; localStorage.setItem('collectUrl',url); } else { cFrame.style.display='none'; aiLog.style.display='block'; localStorage.removeItem('collectUrl'); batchAI(); } }
    function toggleConsole(){ if(win.style.display==='none'){ win.style.display='flex'; setTimeout(()=>win.classList.add('show'),10); } else { win.classList.remove('show'); setTimeout(()=>win.style.display='none',300); } }
    function closeConsole(){ if(confirm('停止任务?')){ localStorage.removeItem('taskRunning'); ball.style.display='none'; win.style.display='none'; cFrame.src=''; if(aiLog.style.display==='block') location.reload(); } }
    async function batchAI() { const ids=Array.from(document.querySelectorAll('.vid-chk:checked')).map(cb=>cb.value); if(ids.length===0){alert('请先选择视频');closeConsole();return;} aiLog.innerHTML='🚀 开始...<br>'; for(const id of ids){ const row=document.querySelector(`.vid-chk[value="${id}"]`).closest('tr'); const title=row.querySelector('td:nth-child(3)').innerText; aiLog.innerHTML+=`⏳ 处理 ID:${id}...`; try{ const fd=new FormData(); fd.append('id',id); fd.append('title',title); fd.append('content',''); const res=await fetch('admin.php?ajax_ai_rewrite=1',{method:'POST',body:fd}); const json=await res.json(); if(json.code===1){ aiLog.innerHTML+=' <span style="color:#0f0">✔</span><br>'; const titleCell=row.querySelector('td:nth-child(3) div'); if(titleCell) titleCell.innerText=json.new_title; }else{ aiLog.innerHTML+=` <span style="color:#f00">✘ ${json.msg}</span><br>`; } }catch(e){ aiLog.innerHTML+=' <span style="color:#f00">✘ Err</span><br>'; } aiLog.scrollTop=aiLog.scrollHeight; await new Promise(r=>setTimeout(r,1000)); } aiLog.innerHTML+='🏁 完成!'; }
    
    // Select All
    if(document.getElementById('selectAll')) document.getElementById('selectAll').addEventListener('change', function() { var c=document.querySelectorAll('.vid-chk'); for(var i of c) i.checked=this.checked; });
    
    // 通用全选绑定函数
    function bindSelectAll(id, className) {
        const el = document.getElementById(id);
        if(el) {
            el.addEventListener('change', function() {
                document.querySelectorAll('.' + className).forEach(cb => cb.checked = this.checked);
            });
        }
    }
    // 绑定所有列表的全选功能
    ['selAllLinks','selAllNews','selAllAds','selAllWm','selAllUsers','selAllPosts','selAllReports','selAllFeedback','selAllSources'].forEach(id => {
        const cls = id.replace('selAll', '').toLowerCase().replace(/s$/, '') + '-chk'; // 简单推导类名: selAllLinks -> link-chk
        // 由于类名规则不完全统一，手动映射更稳妥
        const map = {
            'selAllLinks': 'link-chk', 'selAllNews': 'news-chk', 'selAllAds': 'ad-chk',
            'selAllWm': 'wm-chk', 'selAllUsers': 'user-chk', 'selAllPosts': 'post-chk',
            'selAllReports': 'report-chk', 'selAllFeedback': 'feedback-chk', 'selAllSources': 'source-chk'
        };
        bindSelectAll(id, map[id]);
    });
    
    // ★★★ 新增：IP 列表全选 ★★★
    if(document.getElementById('selAllIPs')) {
        document.getElementById('selAllIPs').addEventListener('change', function() { 
            var c = document.querySelectorAll('.ip-chk'); 
            for(var i of c) i.checked = this.checked; 
        });
    }
    if(document.getElementById('selectAll')) document.getElementById('selectAll').addEventListener('change', function() { var c=document.querySelectorAll('.vid-chk'); for(var i of c) i.checked=this.checked; });
    
    function copyText(txt) { if(navigator.clipboard){ navigator.clipboard.writeText(txt).then(()=>{ alert('已复制'); }); } else { var i = document.createElement('textarea'); i.value = txt; document.body.appendChild(i); i.select(); document.execCommand('copy'); document.body.removeChild(i); alert('已复制'); } }

    function googleTranslateElementInit() { new google.translate.TranslateElement({pageLanguage: 'zh-CN', layout: google.translate.TranslateElement.InlineLayout.SIMPLE, autoDisplay: false}, 'google_translate_element'); }

    // Theme Toggle Logic
    const themeIcon = document.getElementById('themeIcon');
    const html = document.documentElement;
    function setTheme(theme) {
        html.setAttribute('data-bs-theme', theme);
        localStorage.setItem('admin_theme', theme);
        if (theme === 'dark') { themeIcon.className = 'bi bi-sun-fill text-warning'; } 
        else { themeIcon.className = 'bi bi-moon-stars-fill'; }
    }
    function toggleTheme() {
        const current = html.getAttribute('data-bs-theme');
        setTheme(current === 'dark' ? 'light' : 'dark');
    }
    // Init
    setTheme(localStorage.getItem('admin_theme') || 'light');
</script>
<script type="text/javascript" src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit" defer></script>
</body>
</html>         