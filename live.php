    <?php
    // live.php - 酒店直播频道 (V6.0 - VIP集成版)
    // ★★★ 修复登录状态丢失：保持与 auth_ajax.php 一致的 Session 配置 ★★★
    ini_set('session.cookie_path', '/');
    ini_set('session.cookie_domain', ''); 
    ini_set('session.gc_maxlifetime', 86400 * 7); 
    session_set_cookie_params(86400 * 7, '/');
    session_start();
    // ★★★ 修复：强制禁止浏览器缓存，防止切换账号后显示旧的直播链接 ★★★
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Pragma: no-cache");
    require_once 'load_config.php'; // 加载主站配置
    require_once 'live_core.php';   // ★★★ 引入核心库 ★★★

    // ★★★ 维护模式检测 ★★★
    if (isset($sys_conf['live_status']) && $sys_conf['live_status'] == '0') {
        die('<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>系统维护</title><style>body{background:#0f0f13;color:#fff;display:flex;flex-direction:column;justify-content:center;align-items:center;height:100vh;margin:0;font-family:sans-serif;text-align:center;}.icon{font-size:60px;margin-bottom:20px;}h1{margin:0 0 10px;font-size:24px;}p{color:#888;margin-bottom:30px;}.btn{color:#fff;text-decoration:none;border:1px solid rgba(255,255,255,0.2);padding:10px 30px;border-radius:50px;transition:0.3s;}.btn:hover{background:#fff;color:#000;}</style></head><body><div class="icon">🚧</div><h1>直播频道维护中</h1><p>系统正在进行升级维护，请稍后访问。</p><a href="/" class="btn">返回首页</a></body></html>');
    }

    // ================= 配置区域 =================
    $api_config = [
        'base_url'    => $sys_conf['live_api_url']     ?? 'https://api.xldoet.com/',       // API 地址
        'embed_url'   => !empty($sys_conf['live_embed_url']) ? $sys_conf['live_embed_url'] : 'https://duozuhuasda.top/#/?key=', // ★ 修复：防止后台配置为空字符串导致黑屏
        'ws_url'      => 'wss://api.xldoet.com:9502',                                  // ★ WebSocket 地址 (通常是API域名+端口)
        'partner_key' => $sys_conf['live_partner_key'] ?? '38fa8010',         // 接口密钥 (API Key)
        'partner_id'  => $sys_conf['live_partner_id']  ?? 8,                  // 商户 ID
        'group_id'    => $sys_conf['live_camera_group_id'] ?? 1,              // 设备组 ID
        'aes_key'     => !empty($sys_conf['live_aes_key']) ? $sys_conf['live_aes_key'] : 'wAbhMRWLMjxh5YI3', // AES Key (强制修正)
        'aes_iv'      => !empty($sys_conf['live_aes_iv'])  ? $sys_conf['live_aes_iv']  : 'wAbhMRWLMjxh5YI3', // AES IV (默认与Key相同)
        'decrypt'     => $sys_conf['live_img_decrypt_url'] ?? 'https://decrypt.apiproxytteea.top:8443//dp.php?path=',      // 图片解密前缀
        'debug'       => false,                                                        // 调试模式
        'enable_card' => ($sys_conf['pay_mode_card'] ?? '1') === '1',                  // 是否开启卡密
        'enable_epay' => ($sys_conf['pay_mode_epay'] ?? '0') === '1',                  // 是否开启易支付
        'contact_info'=> $sys_conf['live_contact_info'] ?? ''                          // 联系方式
    ];
    // ============================================================

    // --- 内部工具：API 请求封装 ---
    function call_api($endpoint, $method = 'GET', $data = [], $token = null) {
        global $api_config;
        $url = rtrim($api_config['base_url'], '/') . $endpoint;
        
        $ch = curl_init();
        if ($method === 'GET' && !empty($data)) {
            $url .= '?' . http_build_query($data);
        }
        
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10); // 超时设置短一点，避免卡死
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        
        $headers = ["Content-Type: application/json"];
        if ($token) {
            $headers[] = "Authorization: " . $token;
        }
        
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        
        $result = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) return ['code' => -1, 'message' => 'Curl Error: ' . $error];
        return json_decode($result, true) ?: ['code' => -1, 'message' => 'Invalid JSON', 'raw' => $result];
    }

    // --- 内部工具：AES 解密 ---
    function api_decrypt($data) {
        global $api_config;
        if (empty($data) || !is_string($data)) return $data;
        
        // 1. 准备 Key (AES-128 必须是 16 位)
        $keyRaw = $api_config['aes_key'] ?: $api_config['partner_key'];
        $key = substr(str_pad($keyRaw, 16, "\0"), 0, 16);

        // 2. 准备 IV 尝试列表
        $attempts = [];
        
        if (!empty($api_config['aes_iv'])) {
            $attempts[] = substr(str_pad($api_config['aes_iv'], 16, "\0"), 0, 16);
        }
        // 补充尝试：IV = Key (方案A，诊断验证成功)
        $attempts[] = $key;
        // 补充尝试：IV = 0 (方案B)
        $attempts[] = str_repeat("\0", 16);

        // 3. 循环尝试解密
        foreach ($attempts as $iv) {
            $decrypted = openssl_decrypt($data, 'AES-128-CBC', $key, 0, $iv);
            $json = json_decode($decrypted, true);
            if ($json && is_array($json)) return $json;
        }

        return false; 
    }

    // --- 核心逻辑：获取身份 (绑定模式) ---
    function get_identity() {
        global $api_config, $db, $sys_conf; // ★★★ 修复：补充 $sys_conf 全局变量 ★★★

        // 场景 A: 已登录用户 (永久绑定)
        if (isset($_SESSION['uid'])) {
            $uid = intval($_SESSION['uid']);
            
            // ★★★ 使用 LiveAPI 类统一处理 ★★★
            $live = new LiveAPI($db, $sys_conf);
            $res = $live->getUserIdentity($uid);
            
            if (isset($res['key'])) return $res;
            return ['error' => $res['error'] ?? '获取身份失败'];
        }
        
        // 场景 B: 游客 (Session 临时)
        // ★ 如果您希望【强制登录才能看】，请取消下面这行的注释：
        return ['error' => '请先登录']; 

        if (!empty($_SESSION['live_access_key'])) return ['key' => $_SESSION['live_access_key'], 'uid' => $_SESSION['live_access_uid']];
        
        $equip_id = 'Guest_' . substr(session_id(), 0, 8) . '_' . time() . '_' . rand(1000, 9999);
        $reg = register_live_user($equip_id);
        
        if ($reg['success']) {
            $_SESSION['live_access_key'] = $reg['key'];
            $_SESSION['live_access_uid'] = $reg['uid'];
            return ['key' => $reg['key'], 'uid' => $reg['uid']];
        }
        return ['error' => $reg['msg']];
    }

    // 注册辅助函数
    function register_live_user($equipment_id) {
        global $api_config;
        $reg_res = call_api('/api/v1/user/register', 'POST', [
            'equipment' => $equipment_id,
            'partner_key' => $api_config['partner_key']
        ]);
        if (isset($reg_res['data'])) $reg_res['data'] = api_decrypt($reg_res['data']);
        if (($reg_res['code'] ?? -1) != 0 || !is_array($reg_res['data']) || empty($reg_res['data']['key'])) {
            return ['success' => false, 'msg' => '注册失败: ' . ($reg_res['message'] ?? 'Unknown')];
        }
        return ['success' => true, 'key' => $reg_res['data']['key'], 'uid' => $reg_res['data']['user_id']];
    }

    // --- 检查 VIP 状态 (修复 Undefined variable 错误) ---
    $vip_status = 'none'; // none, live, video, both
    $vip_expire_date = '';
    
    if (isset($_SESSION['uid'])) {
        $uid = intval($_SESSION['uid']);
        // 确保字段存在 (防止报错)
        $db->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS live_vip_expire DATETIME DEFAULT NULL");
        $db->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS video_vip_expire DATETIME DEFAULT NULL");
        
        $chk = $db->query("SELECT live_vip_expire, video_vip_expire FROM users WHERE id=$uid");
        if ($chk && $u = $chk->fetch_assoc()) {
            $has_live = (!empty($u['live_vip_expire']) && strtotime($u['live_vip_expire']) > time());
            $has_video = (!empty($u['video_vip_expire']) && strtotime($u['video_vip_expire']) > time());
            
            if ($has_live && $has_video) {
                $vip_status = 'both';
                $vip_expire_date = max($u['live_vip_expire'], $u['video_vip_expire']);
            } elseif ($has_live) {
                $vip_status = 'live';
                $vip_expire_date = $u['live_vip_expire'];
            } elseif ($has_video) {
                $vip_status = 'video';
                $vip_expire_date = $u['video_vip_expire'];
            }
        }
    }

    // --- 执行 ---
    // 退出登录
    if (isset($_GET['logout'])) {
        session_unset();
        session_destroy();
        header("Location: live.php");
        exit;
    }
    // 如果是强制刷新请求
    if (isset($_GET['refresh'])) {
        if (isset($_SESSION['uid'])) {
            // ★★★ 新增：刷新时自动同步一次 VIP 状态 ★★★
            $live = new LiveAPI($db, $sys_conf);
            $live->getUserIdentity($_SESSION['uid']); // 这会触发本地 Key 的检查和潜在修复
            
            // ★★★ 核心修复：如果本地是VIP，尝试强制同步远程授权 (自我修复) ★★★
            // ★★★ 修复BUG：移除刷新时的自动补单逻辑，防止无限叠加时长 ★★★
            // 刷新功能只应负责同步身份 (getUserIdentity 已在上方执行)
            // 权益发放仅在支付回调时进行，此处不再重复发放
        }
        unset($_SESSION['live_access_key']); // 清空 Session
        // ★ 加时间戳参数，防止浏览器缓存了之前的“百度跳转页面”
        header("Location: live.php?t=" . time());
        exit;
    }

    $identity = get_identity();
    $current_live_uid = $identity['uid'] ?? 0;

    // ★★★ 调试模式：访问 live.php?debug=1 (基础) 或 live.php?debug=scan (深度) ★★★
    if (isset($_GET['debug'])) {
        header("Content-Type: text/plain");
        
        if ($_GET['debug'] === 'scan') {
            echo "=== 🕵️‍♂️ 深度 API 扫描报告 (尝试反推前端地址) ===\n";
            echo "正在模拟完整登录流程，检查 API 是否返回了分享链接或域名...\n\n";

            // 1. 注册
            echo "[1/4] 注册临时账号...\n";
            $equip_id = 'Scan_' . time() . '_' . rand(100,999);
            $reg_res = call_api('/api/v1/user/register', 'POST', [
                'equipment' => $equip_id,
                'partner_key' => $api_config['partner_key']
            ]);
            if (isset($reg_res['data']) && is_string($reg_res['data'])) $reg_res['data'] = api_decrypt($reg_res['data']);
            
            if (empty($reg_res['data']['key'])) die("❌ 注册失败: " . json_encode($reg_res, JSON_UNESCAPED_UNICODE));
            $key = $reg_res['data']['key'];
            echo "✅ 拿到 Key: $key\n\n";

            // 2. 登录
            echo "[2/4] 使用 Key 登录获取 Token...\n";
            $login_res = call_api('/api/v1/user/login', 'POST', ['key' => $key]);
            if (isset($login_res['data']) && is_string($login_res['data'])) $login_res['data'] = api_decrypt($login_res['data']);
            
            if (empty($login_res['data']['token'])) die("❌ 登录失败: " . json_encode($login_res, JSON_UNESCAPED_UNICODE));
            $token = $login_res['data']['token'];
            if (strpos($token, 'Bearer') === false) $token = 'Bearer ' . $token;
            echo "✅ 拿到 Token: " . substr($token, 0, 15) . "...\n\n";

            // 3. 查用户信息 (最可能包含分享链接)
            echo "[3/4] 查询用户信息 (UserInfo)...\n";
            $user_res = call_api('/api/v1/user/userinfo', 'GET', [], $token);
            if (isset($user_res['data']) && is_string($user_res['data'])) $user_res['data'] = api_decrypt($user_res['data']);
            
            echo "⬇️⬇️⬇️ 请仔细检查下方数据 ⬇️⬇️⬇️\n";
            print_r($user_res);
            echo "⬆️⬆️⬆️ 重点寻找: share_url, invite_link, domain, website 等字段\n\n";

            // 4. 查设备组 (可能包含封面图域名)
            echo "[4/4] 查询设备组列表...\n";
            $group_res = call_api('/api/v1/camera/camera_group_list', 'GET', [], $token);
            if (isset($group_res['data']) && is_string($group_res['data'])) $group_res['data'] = api_decrypt($group_res['data']);
            print_r($group_res);
            
            echo "\n=== 扫描结束 ===\n";
            echo "提示：如果 'UserInfo' 里有 share_url (例如 https://h5.xxx.com/reg?c=123)，\n";
            echo "那么前端地址通常就是 https://h5.xxx.com/#/?key=\n";
        } else {
            // 原有简单调试
            echo "=== 基础调试信息 ===\n";
            echo "1. API 地址: " . $api_config['base_url'] . "\n";
            echo "2. 前端地址: " . $api_config['embed_url'] . "\n";
            echo "3. 身份状态: " . (isset($identity['error']) ? "❌ " . $identity['error'] : "✅ 正常") . "\n";
            if (!isset($identity['error'])) echo "4. 当前 Key: " . $identity['key'] . "\n";
            echo "5. 拼接链接: " . $api_config['embed_url'] . ($identity['key'] ?? '') . "\n";
            echo "\n💡 提示：访问 live.php?debug=scan 可开启深度扫描模式，尝试反推前端地址。";
        }
        exit;
    }

    $embedded_url = '';
    $error_msg = '';

    if (isset($identity['error'])) {
        $error_msg = $identity['error'];
    } else {
        // ★ 修复：智能构建 URL，防止配置错误导致链接失效
        $url_base = $api_config['embed_url'];
        // 如果配置里没有 key=，尝试自动补全
        if (strpos($url_base, 'key=') === false) {
            $join = (strpos($url_base, '?') !== false) ? '&' : '?';
            $url_base = rtrim($url_base, '/') . $join . 'key=';
        }
        // ★★★ 修复：增加随机时间戳，强制播放器重新加载，防止串号 ★★★
        $embedded_url = $url_base . $identity['key'] . '&_t=' . time() . '&_u=' . ($uid ?? 0);
    }

    $seo_title = "酒店直播 Live - 988资源"; 
    ?>
    <!DOCTYPE html>
    <html lang="zh-CN" data-bs-theme="dark">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
        <title>🔴 <?php echo $seo_title; ?></title>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
        <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@500;700&display=swap" rel="stylesheet">
        <style>
            :root {
                --primary-color: #d900ff;
                --primary-gradient: linear-gradient(135deg, #d900ff 0%, #6600ff 100%);
                --glass-bg: rgba(20, 20, 30, 0.75);
                --glass-border: 1px solid rgba(255, 255, 255, 0.1);
                --text-main: #ffffff;
                --text-muted: #a0a0a0;
                --neon-glow: 0 0 15px rgba(217, 0, 255, 0.4);
            }
            
            /* 全局呼吸背景 */
            body {
                background: linear-gradient(-45deg, #0f0c29, #302b63, #24243e, #141414);
                background-size: 400% 400%;
                animation: gradientBG 15s ease infinite;
                color: var(--text-main);
                font-family: 'Inter', system-ui, -apple-system, sans-serif;
                overflow: hidden; 
                margin: 0;
                height: 100vh; /* 强制全屏 */
            }
            @keyframes gradientBG { 
                0% { background-position: 0% 50%; } 
                50% { background-position: 100% 50%; } 
                100% { background-position: 0% 50%; } 
            }

            /* 滚动条隐藏 (沉浸式) */
            ::-webkit-scrollbar { width: 0px; background: transparent; }
            
            /* 顶部导航 - 玻璃拟态 */
            .navbar-custom {
                position: fixed; top: 0; width: 100%; z-index: 1000;
                background: rgba(15, 15, 25, 0.8);
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
                border-bottom: var(--glass-border);
                height: 64px;
                padding: 0 1.5rem;
                transition: all 0.3s ease;
            }
            
            .brand-logo {
                font-size: 1.5rem; font-weight: 800; color: #fff; text-decoration: none;
                display: flex; align-items: center; gap: 8px; font-family: 'Rajdhani', sans-serif;
                text-shadow: 0 0 10px rgba(255,255,255,0.3);
            }
            
            .live-badge {
                background: #ff0055; color: white; font-size: 0.65rem; padding: 2px 6px;
                border-radius: 4px; text-transform: uppercase; letter-spacing: 1px;
                animation: pulse-red 1.5s infinite; font-weight: 700; vertical-align: middle;
            }
            @keyframes pulse-red {
                0% { box-shadow: 0 0 0 0 rgba(255, 0, 85, 0.7); }
                70% { box-shadow: 0 0 0 6px rgba(255, 0, 85, 0); }
                100% { box-shadow: 0 0 0 0 rgba(255, 0, 85, 0); }
            }

            /* 按钮样式 - 呼吸感 */
            .btn-gradient {
                background: var(--primary-gradient);
                border: none; color: white; border-radius: 50px;
                font-weight: 600; padding: 0.4rem 1.2rem;
                box-shadow: 0 4px 15px rgba(102, 0, 255, 0.3);
                transition: all 0.3s ease;
                position: relative; overflow: hidden;
            }
            .btn-gradient:hover {
                transform: translateY(-2px);
                box-shadow: 0 6px 20px rgba(102, 0, 255, 0.5);
                color: white;
            }
            /* 呼吸动画类 */
            .animate-breathe {
                animation: breathe-btn 3s infinite ease-in-out;
            }
            @keyframes breathe-btn {
                0%, 100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(217, 0, 255, 0.7); }
                50% { transform: scale(1.05); box-shadow: 0 0 15px rgba(217, 0, 255, 0.5); }
            }

            .nav-btn-text {
                background: rgba(255,255,255,0.08);
                border: 1px solid rgba(255,255,255,0.1);
                color: #ddd; padding: 6px 16px; border-radius: 50px;
                font-size: 0.9rem; transition: 0.3s; text-decoration: none;
                display: inline-flex; align-items: center; gap: 6px;
            }
            .nav-btn-text:hover {
                background: rgba(255,255,255,0.2); color: #fff;
                border-color: rgba(255,255,255,0.3);
            }

            /* 嵌入式播放器容器 */
            .embed-wrapper {
                position: absolute; top: 64px; left: 0; width: 100%; 
                height: calc(100% - 64px); /* PC默认高度 */
                background: #000; z-index: 1;
                transition: height 0.3s ease;
            }
            .embed-wrapper iframe { width: 100%; height: 100%; border: none; }

            /* 移动端底部导航 */
            .mobile-bottom-nav {
                display: none; /* PC隐藏 */
                position: fixed; bottom: 0; left: 0; width: 100%; height: 60px;
                background: rgba(20, 20, 30, 0.95);
                backdrop-filter: blur(20px);
                border-top: 1px solid rgba(255,255,255,0.1);
                z-index: 1000;
                justify-content: space-around; align-items: center;
                padding-bottom: env(safe-area-inset-bottom);
            }
            .nav-item-m {
                display: flex; flex-direction: column; align-items: center; justify-content: center;
                color: #888; text-decoration: none; font-size: 10px; width: 25%;
                transition: all 0.3s;
            }
            .nav-item-m i { font-size: 22px; margin-bottom: 2px; transition: 0.3s; }
            .nav-item-m.active { color: #fff; }
            .nav-item-m.active i { 
                color: #d900ff; 
                transform: translateY(-3px);
                filter: drop-shadow(0 0 8px rgba(217, 0, 255, 0.6));
            }

            /* 响应式适配 */
            @media (max-width: 768px) {
                .navbar-custom { padding: 0 1rem; }
                .navbar-custom .d-flex.gap-3 { display: none !important; } /* 隐藏PC顶部按钮 */
                .mobile-bottom-nav { display: flex; }
                .embed-wrapper { height: calc(100% - 64px - 60px); } /* 减去顶部和底部 */
                /* 针对全面屏手机底部安全区微调 */
                .embed-wrapper { height: calc(100% - 64px - 60px - env(safe-area-inset-bottom)); }
            }

            /* VIP 弹窗美化 */
            .modal-content {
                background: rgba(30, 30, 40, 0.95);
                backdrop-filter: blur(25px);
                border: 1px solid rgba(255,255,255,0.1);
                border-radius: 24px;
                box-shadow: 0 25px 50px rgba(0,0,0,0.5);
                color: #fff;
            }
            .modal-header { border-bottom: 1px solid rgba(255,255,255,0.05); padding: 1.5rem; }
            .btn-close-white { filter: invert(1) grayscale(100%) brightness(200%); }
            
            .vip-card {
                background: linear-gradient(145deg, rgba(255,255,255,0.05) 0%, rgba(255,255,255,0.01) 100%);
                border: 1px solid rgba(255,255,255,0.05);
                border-radius: 16px;
                padding: 1.5rem 1rem;
                text-align: center;
                cursor: pointer;
                transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
                position: relative;
                overflow: hidden;
            }
            .vip-card:hover {
                transform: translateY(-5px);
                background: rgba(255,255,255,0.08);
            }
            .vip-card.active {
                background: linear-gradient(135deg, rgba(217, 0, 255, 0.15), rgba(102, 0, 255, 0.15));
                border: 1px solid #d900ff;
                box-shadow: 0 0 20px rgba(217, 0, 255, 0.25);
            }
            .vip-card.active::after {
                content: '✔'; position: absolute; top: 5px; right: 10px;
                color: #d900ff; font-weight: bold; font-size: 1.2rem;
            }
            .price-tag { font-size: 1.8rem; font-weight: 800; margin: 0.5rem 0; color: #fff; }
            .price-tag small { font-size: 1rem; font-weight: normal; margin-right: 2px; }
            .plan-name { font-size: 1rem; color: #aaa; font-weight: 600; }
            .vip-card.active .plan-name { color: #d900ff; }
            
            /* Loading Spinner */
            .iframe-loader {
                position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%);
                display: flex; flex-direction: column; align-items: center; gap: 15px;
                z-index: 5; pointer-events: none;
            }
            .spinner-ring {
                width: 50px; height: 50px; 
                border: 3px solid rgba(255,255,255,0.1); 
                border-top-color: #d900ff; 
                border-radius: 50%; 
                animation: spin 1s linear infinite;
            }
            @keyframes spin { to { transform: rotate(360deg); } }
            .loading-text { font-size: 0.9rem; color: rgba(255,255,255,0.5); letter-spacing: 1px; }

            /* Error Box */
            .debug-box {
                position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%);
                background: rgba(20, 20, 25, 0.9); backdrop-filter: blur(30px);
                padding: 40px; border-radius: 24px; border: 1px solid rgba(255,255,255,0.1);
                text-align: center; max-width: 90%; width: 400px; z-index: 10;
                box-shadow: 0 25px 60px rgba(0,0,0,0.6);
            }

            /* Auth Modal */
            .auth-tab { padding: 1rem; text-align: center; color: var(--text-muted); cursor: pointer; border-bottom: 2px solid transparent; transition: 0.3s; font-weight: 600; }
            .auth-tab.active { color: white; border-bottom-color: #d900ff; }
            .auth-form { display: none; padding: 20px 0; }
            .auth-form.active { display: block; }
            
            .form-control-dark {
                background: rgba(0, 0, 0, 0.3); border: var(--glass-border); color: white; padding: 0.8rem 1rem; border-radius: 10px;
            }
            .form-control-dark:focus {
                background: rgba(0, 0, 0, 0.5); border-color: #d900ff; box-shadow: 0 0 0 4px rgba(217, 0, 255, 0.1); color: white;
            }

            /* Toast */
            .toast-container { z-index: 11000; }
            .toast { background: rgba(30,30,40,0.95); backdrop-filter: blur(10px); border: var(--glass-border); color: white; }
            
            /* 滚动播报 */
            .marquee-box { background: rgba(0,0,0,0.3); border-radius: 8px; padding: 8px 15px; margin-bottom: 15px; overflow: hidden; white-space: nowrap; font-size: 13px; color: #ccc; }
            .marquee-content { display: inline-block; animation: marquee 15s linear infinite; }
            @keyframes marquee { 0% { transform: translateX(100%); } 100% { transform: translateX(-100%); } }
            
            /* === 新增：未登录模糊背景 === */
            .login-bg {
                position: fixed; top: 0; left: 0; width: 100%; height: 100%;
                background: url('https://images.unsplash.com/photo-1492684223066-81342ee5ff30?q=80&w=2070&auto=format&fit=crop') no-repeat center center;
                background-size: cover;
                filter: blur(15px) brightness(0.6);
                z-index: 0;
                transform: scale(1.1); /* 防止模糊边缘露白 */
            }

            /* === 优化：登录弹窗 UI === */
            #authModal .modal-content { background: rgba(30, 30, 35, 0.95); border: 1px solid rgba(255,255,255,0.1); box-shadow: 0 0 50px rgba(0,0,0,0.8); }
            #authModal .auth-tab { font-size: 16px; padding: 15px 0; color: #888; position: relative; border-bottom: none; }
            #authModal .auth-tab.active { color: #fff; }
            #authModal .auth-tab.active::after { content: ''; position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 30px; height: 3px; background: #d900ff; border-radius: 3px; }
            #authModal input.form-control-dark { background: rgba(0,0,0,0.4); border-color: rgba(255,255,255,0.15); height: 46px; font-size: 15px; transition: 0.3s; }
            #authModal input.form-control-dark:focus { border-color: #d900ff; box-shadow: 0 0 0 3px rgba(217, 0, 255, 0.15); background: rgba(0,0,0,0.6); }
            #authModal .btn-primary, #authModal .btn-success { height: 46px; font-size: 16px; letter-spacing: 1px; background: linear-gradient(90deg, #d900ff, #6600ff); border: none; box-shadow: 0 5px 15px rgba(102, 0, 255, 0.3); transition: 0.3s; }
            #authModal .btn-primary:hover, #authModal .btn-success:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(102, 0, 255, 0.5); }
            #authModal .input-group-text { background: rgba(255,255,255,0.05); border-color: rgba(255,255,255,0.15); color: #aaa; }
        </style>
    </head>
    <body>

        <div class="toast-container position-fixed top-0 start-50 translate-middle-x p-3">
            <div id="liveToast" class="toast align-items-center text-white border-0" role="alert">
                <div class="d-flex"><div class="toast-body" id="toastMsg"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>
            </div>
        </div>

        <nav class="navbar navbar-custom">
            <div class="container-fluid d-flex justify-content-between">
                <a href="/" class="brand-logo">
                    <span style="color:#fff">988</span><span style="color:#d900ff">LIVE</span><span class="live-badge ms-2">● LIVE</span>
                </a>
                <div class="d-flex gap-3 align-items-center">
                    <?php if(isset($_SESSION['uid'])): ?>
                        <?php if($vip_status !== 'none'): ?>
                            <?php 
                                $badge_text = "VIP";
                                if($vip_status == 'live') $badge_text = "直播VIP";
                                if($vip_status == 'video') $badge_text = "点播VIP";
                                if($vip_status == 'both') $badge_text = "至尊VIP";
                            ?>
                            <span class="badge bg-dark border border-secondary text-warning d-none d-lg-inline-block px-3 py-2 rounded-pill">
                                <i class="bi bi-crown-fill me-1"></i> <?php echo $badge_text; ?> (ID:<?php echo $uid; ?>)
                            </span>
                            <button class="nav-btn-text" onclick="syncVip()" title="同步最新状态"><i class="bi bi-arrow-repeat"></i> 同步</button>
                            <button class="btn btn-sm btn-gradient rounded-pill px-3 fw-bold" onclick="openVipModal()"><i class="bi bi-gem me-1"></i><span class="btn-text-mobile">续费</span></button>
                            <a href="live.php?refresh=1" class="btn btn-sm btn-outline-light rounded-pill ms-1" title="如果无法观看请点此修复"><i class="bi bi-wrench-adjustable"></i> 修复权限</a>
                        <?php else: ?>
                            <button class="btn btn-sm btn-gradient rounded-pill px-3 fw-bold animate-breathe" onclick="openVipModal()"><i class="bi bi-gem me-1"></i> <span class="btn-text-mobile">开通会员</span></button>
                        <?php endif; ?>
                        <!-- PC端头像 (仅展示，不跳转) -->
                        <div class="d-none d-sm-block text-center">
                            <img src="<?php echo $_SESSION['uavatar']; ?>" class="rounded-circle border border-2 border-secondary p-1" width="38" height="38" style="object-fit:cover;">
                            <div style="font-size:10px;color:#888;margin-top:-2px;">ID:<?php echo $uid; ?></div>
                        </div>
                        <a href="live.php?logout=1" class="nav-btn-text text-danger" title="退出登录"><i class="bi bi-power"></i> 退出</a>
                    <?php else: ?>
                        <button class="nav-btn-text bg-primary border-primary" onclick="openAuthModal()"><i class="bi bi-person-fill"></i> 登录</button>
                    <?php endif; ?>
                    
                    <a href="live.php?refresh=1" class="nav-btn-text" title="刷新线路 / 解决重复登录报错"><i class="bi bi-arrow-clockwise"></i> 刷新</a>
                    <a href="/" class="nav-btn-text" title="返回大厅"><i class="bi bi-house-door-fill"></i> 大厅</a>
                </div>
            </div>
        </nav>

        <!-- 移动端底部导航 -->
        <div class="mobile-bottom-nav">
            <a href="/" class="nav-item-m"><i class="bi bi-house-door"></i>首页</a>
            <a href="javascript:;" onclick="location.reload()" class="nav-item-m"><i class="bi bi-arrow-clockwise"></i>刷新</a>
            <a href="javascript:;" onclick="openVipModal()" class="nav-item-m active"><i class="bi bi-gem-fill"></i>会员</a>
            <a href="live.php?logout=1" class="nav-item-m text-danger"><i class="bi bi-power"></i>退出</a>
        </div>

        <?php if(!empty($error_msg)): ?>
        <div class="login-bg"></div>
        <div class="container">
            <div class="debug-box">
                <div class="mb-4"><i class="bi bi-lock-fill text-white" style="font-size: 4rem; opacity:0.8; text-shadow: 0 0 20px rgba(255,255,255,0.3);"></i></div>
                <h4 class="fw-bold">连接中断</h4>
                <p class="text-white-50 mt-3 mb-4 px-4"><?php echo htmlspecialchars($error_msg); ?></p>
                <a href="live.php?refresh=1" class="btn btn-primary rounded-pill px-4">尝试重新连接</a>
            </div>
            
            <?php if($error_msg == '请先登录'): ?>
            <script>
                // 如果是未登录错误，自动弹出登录框
                window.onload = function() { openAuthModal(); };
            </script>
            <?php endif; ?>
        </div>
        <?php else: ?>
            <!-- 嵌入式模式界面 -->
            <div class="embed-wrapper">
                <?php if ($vip_status !== 'none'): ?>
                    <!-- ★★★ VIP用户：正常加载播放器 ★★★ -->
                    <div class="iframe-loader" id="iframeLoader">
                        <div class="spinner-ring"></div>
                        <div class="loading-text">正在连接直播信号...</div>
                    </div>
                    <iframe src="<?php echo $embedded_url; ?>" allow="autoplay; encrypted-media" allowfullscreen onload="document.getElementById('iframeLoader').style.display='none'"></iframe>
                <?php else: ?>
                    <!-- ★★★ 非VIP用户：显示锁屏拦截 (防止上游接口默认放行) ★★★ -->
                    <div id="paywallBox" class="d-flex flex-column align-items-center justify-content-center h-100 text-center" style="background:#000; color:#fff; z-index:10; position:relative;">
                        <div class="mb-4 animate__animated animate__pulse animate__infinite">
                            <i class="bi bi-lock-fill" style="font-size: 4rem; color: #d900ff; text-shadow: 0 0 20px rgba(217,0,255,0.5);"></i>
                        </div>
                        <h3 class="fw-bold mb-2">会员专享频道</h3>
                        <p class="text-white-50 mb-4 px-3">开通会员即可解锁 4K 高清直播 + 历史回放</p>
                        
                        <button class="btn btn-gradient rounded-pill px-5 py-3 fw-bold shadow-lg mb-3" onclick="openVipModal()">
                            <i class="bi bi-gem me-2"></i> 立即开通会员
                        </button>
                        
                        <div class="text-white-50 small cursor-pointer" onclick="startTrial()">
                            <i class="bi bi-play-circle me-1"></i> <u>免费试看 30 秒</u>
                        </div>
                    </div>
                    
                    <!-- 试看容器 (默认隐藏) -->
                    <div id="trialContainer" style="display:none; width:100%; height:100%; position:absolute; top:0; left:0; z-index:5;"></div>
                <?php endif; ?>
            </div>
            
            <!-- 针对点播会员的浮动提示 -->
            <?php if($vip_status === 'video'): ?>
            <div style="position: absolute; top: 70px; left: 50%; transform: translateX(-50%); z-index: 100; pointer-events: none;">
                <div class="tips-bar animate__animated animate__fadeInDown">
                    <i class="bi bi-info-circle-fill"></i> 您当前是点播会员，请在播放器内点击 <b>【回放】</b> 或 <b>【视频】</b> 标签观看。
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- 支付成功弹窗 -->
        <div class="modal fade" id="successModal" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered modal-sm">
                <div class="modal-content text-center p-4 border-success">
                    <div class="mb-3"><i class="bi bi-check-circle-fill text-success" style="font-size: 4rem;"></i></div>
                    <h4 class="fw-bold text-white">充值成功!</h4>
                    <p class="text-white-50 small">VIP 权益已自动到账</p>
                    <button class="btn btn-success w-100 rounded-pill mt-3" onclick="location.href='live.php?refresh=1'">立即观看</button>
                </div>
            </div>
        </div>

        <!-- VIP 购买弹窗 -->
        <div class="modal fade" id="vipModal" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="vipModalTitle"><i class="bi bi-gem-fill text-warning me-2"></i>开通全能会员 (直播+回放)</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <!-- VIP状态提示 -->
                        <div id="vipStatusAlert" class="alert alert-success border-0 bg-opacity-25 bg-success text-white d-none mb-4 d-flex align-items-center">
                            <i class="bi bi-check-circle-fill me-2 fs-4"></i>
                            <div>
                                <div class="fw-bold">尊贵的 VIP 会员</div>
                                <div class="small opacity-75">有效期至：<span id="vipExpireDisplay"></span></div>
                            </div>
                        </div>

                        <p class="text-center text-white-50 mb-4 small"><i class="bi bi-shield-check text-success me-1"></i> 一键解锁：实时直播 + 历史回放 + 4K画质</p>
                        
                        <!-- 滚动播报 -->
                        <div class="marquee-box"><div class="marquee-content" id="buyTicker">正在获取最新购买记录...</div></div>
                        
                        <!-- 套餐选择区域 (始终显示，用于选择价格) -->
                        <div class="row g-3 mb-4">
                            <div class="col-6">
                                <div class="vip-card active" onclick="selectVip(this, 'day')">
                                    <div class="plan-name">日卡体验</div>
                                    <div class="price-tag"><small>¥</small><?php echo floatval($sys_conf['price_day']??5); ?></div>
                                    <div class="plan-desc">24小时无限看</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="vip-card" onclick="selectVip(this, 'week')">
                                    <div class="plan-name">周卡畅享</div>
                                    <div class="price-tag"><small>¥</small><?php echo floatval($sys_conf['price_week']??20); ?></div>
                                    <div class="plan-desc">7天不限次</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="vip-card" onclick="selectVip(this, 'month')">
                                    <div class="plan-name" style="color:#d900ff">月卡超值</div>
                                    <div class="price-tag" style="color:#d900ff"><small>¥</small><?php echo floatval($sys_conf['price_month']??50); ?></div>
                                    <div class="plan-desc">平均1.6元/天</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="vip-card" onclick="selectVip(this, 'quarter')">
                                    <div class="plan-name" style="color:#00d2ff">季卡尊享</div>
                                    <div class="price-tag" style="color:#00d2ff"><small>¥</small><?php echo floatval($sys_conf['price_quarter']??120); ?></div>
                                    <div class="plan-desc">90天至尊体验</div>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" id="vipLevel" value="day">
                        
                        <?php if($api_config['enable_epay']): ?>
                        <button id="btnAlipay" class="btn btn-gradient w-100 py-3 rounded-pill fw-bold fs-5 shadow-lg mb-3" onclick="initPayment('alipay')"><i class="bi bi-alipay me-2"></i> 支付宝支付</button>
                        <button id="btnUsdt" class="btn btn-success w-100 py-3 rounded-pill fw-bold fs-5 shadow-lg mb-3" onclick="initPayment('usdt')"><i class="bi bi-currency-exchange me-2"></i> USDT 支付</button>
                        <?php endif; ?>
                        
                        <?php if(!empty($api_config['contact_info'])): ?>
                        <div class="bg-black bg-opacity-25 p-3 rounded-3 border border-secondary border-opacity-10 mb-3">
                            <div class="small text-warning mb-2 fw-bold"><i class="bi bi-cart-fill me-1"></i> 购买卡密请联系：</div>
                            <div class="text-white small" style="line-height:1.6;">
                                <?php echo $api_config['contact_info']; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div class="d-flex justify-content-between align-items-center mt-3 px-1">
                            <a href="javascript:;" onclick="openOrderModal()" class="text-white-50 small text-decoration-none"><i class="bi bi-clock-history"></i> 充值记录</a>
                            <a href="javascript:;" onclick="new bootstrap.Modal(document.getElementById('payHelpModal')).show()" class="text-info small text-decoration-none"><i class="bi bi-info-circle"></i> 支付说明</a>
                            <a href="javascript:;" onclick="checkOrder(this)" class="text-warning small text-decoration-none"><i class="bi bi-question-circle"></i> 支付遇到问题？</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 订单记录弹窗 -->
        <div class="modal fade" id="orderModal" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom border-secondary border-opacity-25">
                        <h5 class="modal-title fw-bold">充值记录</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-0">
                        <div id="orderList" class="list-group list-group-flush" style="max-height: 400px; overflow-y: auto;"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 支付帮助弹窗 -->
        <div class="modal fade" id="payHelpModal" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-bottom border-secondary border-opacity-25">
                        <h5 class="modal-title fw-bold text-info"><i class="bi bi-info-circle-fill me-2"></i>支付说明</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4 text-center">
                        <p class="mb-3">充值成功后，如果提示没有权限：</p>
                        <p class="mb-3 fw-bold text-warning">请尝试重新登录</p>
                        <p class="mb-3">如果还是失败，请联系站长：</p>
                        <div class="bg-dark bg-opacity-50 p-3 rounded border border-secondary border-opacity-25 text-start d-inline-block">
                            <div class="mb-2"><i class="bi bi-telegram text-primary me-2"></i> 飞机: <span class="text-white user-select-all">@jiubabakefu</span></div>
                            <div><i class="bi bi-envelope-fill text-danger me-2"></i> 邮箱: <span class="text-white user-select-all">yechen534121@gmail.com</span></div>
                        </div>
                    </div>
                    <div class="modal-footer border-top border-secondary border-opacity-25 justify-content-center">
                        <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-dismiss="modal">我知道了</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 登录/注册弹窗 (集成) -->
        <div class="modal fade" id="authModal" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered modal-sm">
                <div class="modal-content">
                    <div class="modal-header border-0 pb-0"><div class="d-flex w-100 justify-content-around"><div class="auth-tab active" onclick="switchAuth('login')">登录</div><div class="auth-tab" onclick="switchAuth('register')">注册</div></div></div>
                    <div class="modal-body">
                        <form id="loginForm" class="auth-form active" onsubmit="handleAuth(event, 'login')">
                            <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-person"></i></span><input type="text" name="username" class="form-control form-control-dark" placeholder="用户名" required></div></div>
                            <div class="mb-4"><div class="input-group"><span class="input-group-text"><i class="bi bi-lock"></i></span><input type="password" name="password" class="form-control form-control-dark" placeholder="密码" required></div></div>
                            <div class="d-flex justify-content-end mb-3"><a href="javascript:;" onclick="switchAuth('reset')" class="text-muted small text-decoration-none">忘记密码?</a></div>
                            <button class="btn btn-primary w-100 rounded-pill py-2">立即登录</button>
                        </form>
                        <form id="regForm" class="auth-form" onsubmit="handleAuth(event, 'register')">
                            <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-person-plus"></i></span><input type="text" name="username" class="form-control form-control-dark" placeholder="设置用户名 (英文/数字)" required></div></div>
                            <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-envelope"></i></span><input type="email" name="email" id="regEmail" class="form-control form-control-dark" placeholder="输入邮箱" required><button type="button" class="btn btn-outline-light border-secondary" onclick="sendRegEmailCode(this)">验证码</button></div></div>
                            <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-shield-check"></i></span><input type="text" name="email_code" class="form-control form-control-dark" placeholder="邮箱验证码" required></div></div>
                            <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-key"></i></span><input type="password" name="password" class="form-control form-control-dark" placeholder="设置密码" required></div></div>
                            <div class="mb-4"><div class="input-group"><span class="input-group-text"><i class="bi bi-check2-circle"></i></span><input type="password" name="repassword" class="form-control form-control-dark" placeholder="确认密码" required></div></div>
                            <button class="btn btn-success w-100 rounded-pill py-2">立即注册</button>
                        </form>
                        <form id="resetForm" class="auth-form" onsubmit="handleAuth(event, 'reset_password')">
                            <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-envelope"></i></span><input type="email" name="email" id="resetEmail" class="form-control form-control-dark" placeholder="注册邮箱" required><button type="button" class="btn btn-outline-light border-secondary" onclick="sendResetEmailCode(this)">验证码</button></div></div>
                            <div class="mb-3"><div class="input-group"><span class="input-group-text"><i class="bi bi-shield-check"></i></span><input type="text" name="verify_code" class="form-control form-control-dark" placeholder="邮箱验证码" required></div></div>
                            <div class="mb-4"><div class="input-group"><span class="input-group-text"><i class="bi bi-key"></i></span><input type="password" name="password" class="form-control form-control-dark" placeholder="设置新密码" required></div></div>
                            <button class="btn btn-primary w-100 rounded-pill py-2">重置密码</button>
                            <div class="text-center mt-3"><a href="javascript:;" onclick="switchAuth('login')" class="text-muted small text-decoration-none">返回登录</a></div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <script src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
        <script>
            function showToast(msg, type='success') {
                try {
                    var t = document.getElementById('liveToast');
                    t.className = `toast align-items-center text-white bg-${type} border-0`;
                    document.getElementById('toastMsg').innerText = msg;
                    new bootstrap.Toast(t).show();
                } catch(e) {
                    alert(msg); // 如果 Toast 失败，强制使用 alert 弹窗
                }
            }

            // 登录逻辑
            function openAuthModal() { if(typeof bootstrap === 'undefined'){alert('资源加载中，请稍后...');return;} new bootstrap.Modal(document.getElementById('authModal')).show(); }
            function switchAuth(type) { 
                document.querySelectorAll('.auth-tab').forEach(el => el.classList.remove('active')); 
                document.querySelectorAll('.auth-form').forEach(el => el.classList.remove('active')); 
                if(type==='login'){ document.querySelectorAll('.auth-tab')[0].classList.add('active'); document.getElementById('loginForm').classList.add('active'); } 
                else if(type==='register') { document.querySelectorAll('.auth-tab')[1].classList.add('active'); document.getElementById('regForm').classList.add('active'); } 
                else if(type==='reset') { document.getElementById('resetForm').classList.add('active'); }
            }
            function sendRegEmailCode(btn) {
                const email = document.getElementById('regEmail').value;
                if (!email || !email.includes('@')) { showToast("请输入有效的邮箱", 'danger'); return; }
                btn.disabled = true; let seconds = 60; const originalText = btn.innerText; btn.innerText = `${seconds}s`;
                const timer = setInterval(() => { seconds--; if (seconds <= 0) { clearInterval(timer); btn.disabled = false; btn.innerText = originalText; } else { btn.innerText = `${seconds}s`; } }, 1000);
                fetch('/auth_ajax.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: `action=send_code&email=${encodeURIComponent(email)}` }).then(r => r.json()).then(res => { 
                    if(res.code===1) showToast(res.msg, 'success'); else showToast(res.msg, 'danger'); 
                }).catch(e => { showToast("网络错误", 'danger'); clearInterval(timer); btn.disabled = false; btn.innerText = originalText; });
            }
            function sendResetEmailCode(btn) {
                const email = document.getElementById('resetEmail').value;
                if (!email || !email.includes('@')) { showToast("请输入有效的邮箱", 'danger'); return; }
                btn.disabled = true; let seconds = 60; const originalText = btn.innerText; btn.innerText = `${seconds}s`;
                const timer = setInterval(() => { seconds--; if (seconds <= 0) { clearInterval(timer); btn.disabled = false; btn.innerText = originalText; } else { btn.innerText = `${seconds}s`; } }, 1000);
                fetch('/auth_ajax.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: `action=send_reset_code&email=${encodeURIComponent(email)}` }).then(r => r.json()).then(res => { 
                    if(res.code===1) showToast(res.msg, 'success'); else showToast(res.msg, 'danger'); 
                }).catch(e => { showToast("网络错误", 'danger'); clearInterval(timer); btn.disabled = false; btn.innerText = originalText; });
            }
            function handleAuth(e, action) { 
                e.preventDefault(); 
                var formData = new FormData(e.target); 
                formData.append('action', action); 
                fetch('/auth_ajax.php', { method: 'POST', body: formData }).then(r => r.json()).then(res => { 
                    if(res.code === 1) {
                        if (action === 'reset_password') {
                            showToast(res.msg, 'success');
                            switchAuth('login');
                        } else {
                            showToast(action === 'register' ? '注册成功，请登录' : '登录成功', 'success');
                            if(action === 'login') setTimeout(() => location.reload(), 1000);
                            else switchAuth('login');
                        }
                    } else { showToast(res.msg, 'danger'); } 
                }).catch(e => { showToast("请求失败: " + e, 'danger'); }); 
            }

            // VIP 逻辑
            function openVipModal() { 
                const isVip = <?php echo $vip_status !== 'none' ? 'true' : 'false'; ?>;
                const expire = "<?php echo $vip_expire_date; ?>";
                if(isVip) {
                    document.getElementById('vipModalTitle').innerHTML = '<i class="bi bi-gem-fill text-warning me-2"></i>会员续费';
                    document.getElementById('vipStatusAlert').classList.remove('d-none');
                    document.getElementById('vipExpireDisplay').innerText = expire;
                }
                new bootstrap.Modal(document.getElementById('vipModal')).show(); 
                loadTicker();
            }
            function selectVip(el, level) {
                document.querySelectorAll('.vip-card').forEach(c => c.classList.remove('active'));
                el.classList.add('active');
                document.getElementById('vipLevel').value = level;
            }
            
            // 加载滚动播报
            function loadTicker() {
                fetch('/live_ajax.php', { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: 'action=get_recent_buys' })
                .then(r => r.json())
                .then(res => {
                    if(res.code === 1 && res.data) {
                        document.getElementById('buyTicker').innerHTML = res.data.join(' &nbsp;&nbsp;&nbsp; | &nbsp;&nbsp;&nbsp; ');
                    }
                });
            }
            
            // 手动查单
            function checkOrder(btnElement) {
                // 兼容自动调用和点击调用
                let btn = btnElement;
                let orgText = '';
                
                if (btn) {
                    orgText = btn.innerHTML;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> 查询中...';
                    btn.style.pointerEvents = 'none'; // 防止重复点击
                }
                
                fetch('/live_ajax.php', { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: 'action=check_pay' })
                .then(r => r.json())
                .then(res => {
                    if(res.code === 1) {
                        // ★★★ 修复：显示成功弹窗，而不是直接跳转 ★★★
                        bootstrap.Modal.getInstance(document.getElementById('vipModal'))?.hide();
                        new bootstrap.Modal(document.getElementById('successModal')).show();
                        // 3秒后自动刷新
                        setTimeout(() => window.location.href = 'live.php?refresh=1', 3000);
                    } else {
                        showToast(res.msg, 'warning');
                        if(btn) { btn.innerHTML = orgText; btn.style.pointerEvents = 'auto'; }
                    }
                })
                .catch(e => { if(btn) { btn.innerHTML = orgText; btn.style.pointerEvents = 'auto'; } });
            }

            // 打开订单记录
            function openOrderModal() {
                bootstrap.Modal.getInstance(document.getElementById('vipModal')).hide();
                new bootstrap.Modal(document.getElementById('orderModal')).show();
                
                const list = document.getElementById('orderList');
                list.innerHTML = '<div class="text-center p-4 text-muted"><div class="spinner-border spinner-border-sm"></div> 加载中...</div>';
                
                fetch('/live_ajax.php', { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: 'action=get_order_history' })
                .then(r => r.json())
                .then(res => {
                    if(res.code === 1 && res.data.length > 0) {
                        let html = '';
                        res.data.forEach(o => {
                            const status = o.status == 1 ? '<span class="badge bg-success">成功</span>' : '<span class="badge bg-secondary">未支付</span>';
                            const date = o.pay_time ? o.pay_time : o.created_at;
                            html += `<div class="list-group-item bg-transparent text-white border-secondary border-opacity-25 p-3"><div class="d-flex justify-content-between align-items-center"><div><div class="fw-bold text-warning">${o.level_name}</div><div class="small text-white-50">${date}</div></div><div class="text-end"><div class="fw-bold">¥${o.amount}</div>${status}</div></div></div>`;
                        });
                        list.innerHTML = html;
                    } else {
                        list.innerHTML = '<div class="text-center p-5 text-muted"><i class="bi bi-inbox display-4 d-block mb-3 opacity-50"></i>暂无充值记录</div>';
                    }
                });
            }

            // 新增：同步权益函数
            function syncVip() {
                const btn = document.querySelector('.btn-glass'); // 简单的loading效果
                if(btn) btn.innerHTML = '<i class="bi bi-hourglass-split"></i>';
                
                fetch('/live_ajax.php', { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: 'action=sync_vip' })
                .then(r => r.json())
                .then(res => {
                    showToast(res.msg, res.code===1 ? 'success' : 'danger');
                    if(res.code===1) setTimeout(() => location.reload(), 1000);
                });
            }
            
            // ★★★ 仅保留支付返回自动查单 ★★★
            document.addEventListener('DOMContentLoaded', function() {
                const urlParams = new URLSearchParams(window.location.search);
                if (urlParams.has('out_trade_no') || urlParams.has('trade_status') || urlParams.has('check_order')) {
                    // 自动打开查单提示
                    showToast('正在确认支付结果...', 'info');
                    checkOrder(null); // 自动触发查单
                }
            });

            // 发起易支付
            function initPayment(type) {
                <?php if(!isset($_SESSION['uid'])): ?> try { openAuthModal(); } catch(e) { location.href='login.php'; } return; <?php endif; ?>
                
                const level = document.getElementById('vipLevel').value;
                // ★★★ 修复：正确获取按钮并显示加载状态 ★★★
                // 根据类型获取对应按钮
                let btnId = 'btnAlipay';
                if (type === 'wxpay') btnId = 'btnWxpay';
                if (type === 'usdt') btnId = 'btnUsdt';
                const btn = document.getElementById(btnId);
                if (!btn) return;
                const originalHtml = btn.innerHTML;
                btn.disabled = true; 
                btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> 正在创建订单...';
                
                fetch('/live_ajax.php', { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: 'action=init_epay&level=' + level + '&type=' + type })
                .then(r => r.json())
                .then(res => {
                    if(res.code === 1) {
                        window.location.href = res.pay_url; // 跳转到支付页面
                        // ★★★ 修复：3秒后自动恢复按钮，防止用户点击后退时按钮卡死 ★★★
                        setTimeout(() => {
                            btn.disabled = false;
                            btn.innerHTML = originalHtml;
                        }, 3000);
                    } else {
                        console.error("支付接口报错:", res); // ★ 在控制台打印详细错误
                        showToast(res.msg + (res.raw ? ' (' + res.raw + ')' : ''), 'danger');
                        btn.disabled = false; btn.innerHTML = originalHtml;
                    }
                })
                .catch(e => {
                    showToast('网络请求错误', 'danger');
                    btn.disabled = false; btn.innerHTML = originalHtml;
                });
            }

            // ★★★ 新增：页面显示时重置按钮状态 (解决浏览器后退导致按钮卡死) ★★★
            window.addEventListener('pageshow', function(event) {
                const btnAli = document.getElementById('btnAlipay');
                if(btnAli) {
                    btnAli.disabled = false;
                    btnAli.innerHTML = '<i class="bi bi-alipay me-2"></i> 支付宝支付';
                }
                const btnWx = document.getElementById('btnWxpay');
                if(btnWx) {
                    btnWx.disabled = false;
                    btnWx.innerHTML = '<i class="bi bi-wechat me-2"></i> 微信支付';
                }
                const btnUsdt = document.getElementById('btnUsdt');
                if(btnUsdt) {
                    btnUsdt.disabled = false;
                    btnUsdt.innerHTML = '<i class="bi bi-currency-exchange me-2"></i> USDT 支付';
                }
            });

            function buyVip() {
                <?php if(!isset($_SESSION['uid'])): ?> 
                    // 尝试打开登录框，如果报错则跳转
                    try { openAuthModal(); } catch(e) { location.href='login.php'; }
                    return; 
                <?php endif; ?>
                const level = document.getElementById('vipLevel').value;
                const btn = document.querySelector('#vipModal .btn-vip');
                const originalText = btn.innerText;
                btn.disabled = true; btn.innerText = '处理中...';
                
                const fd = new FormData();
                fd.append('action', 'buy_vip');
                fd.append('level', level);
                
                fetch('/live_ajax.php', { method: 'POST', body: fd })
                .then(r => r.text()) // 先获取文本，防止 JSON 解析失败导致无反应
                .then(text => {
                    try {
                        const res = JSON.parse(text);
                        showToast(res.msg, res.code === 1 ? 'success' : 'danger');
                        if(res.code === 1) setTimeout(() => location.reload(), 1000);
                        else { btn.disabled = false; btn.innerText = originalText; }
                    } catch (e) {
                        console.error('Server Error:', text);
                        alert('服务器返回异常，请联系管理员'); // 强制弹窗
                        btn.disabled = false; btn.innerText = originalText;
                    }
                })
                .catch(err => {
                    alert('网络请求失败: ' + err); // 强制弹窗
                    btn.disabled = false; btn.innerText = originalText;
                });
            }

            // ★★★ 新增：试看逻辑 ★★★
            function startTrial() {
                const container = document.getElementById('trialContainer');
                const paywall = document.getElementById('paywallBox');
                const url = "<?php echo $embedded_url; ?>";
                
                if(confirm('每人仅限试看一次，确定开始吗？')) {
                    paywall.style.display = 'none';
                    container.style.display = 'block';
                    container.innerHTML = `<iframe src="${url}" style="width:100%;height:100%;border:none;" allow="autoplay"></iframe><div style="position:absolute;top:10px;right:10px;background:rgba(255,0,0,0.8);color:#fff;padding:5px 10px;border-radius:4px;font-size:12px;z-index:20;">试看倒计时: <span id="trialTimer">30</span>s</div>`;
                    
                    let seconds = 30;
                    const timer = setInterval(() => {
                        seconds--;
                        document.getElementById('trialTimer').innerText = seconds;
                        if(seconds <= 0) {
                            clearInterval(timer);
                            container.innerHTML = ''; // 销毁播放器
                            container.style.display = 'none';
                            paywall.style.display = 'flex';
                            alert('试看结束，请开通会员继续观看！');
                            openVipModal();
                        }
                    }, 1000);
                }
            }
        </script>
    </body>
    </html>