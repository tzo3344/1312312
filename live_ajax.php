<?php
// live_ajax.php - 支付发起与补单 (修复版：增强防掉单机制)
error_reporting(0);
ini_set('display_errors', 0);
ini_set('session.cookie_path', '/');
ini_set('session.cookie_domain', ''); 
ini_set('session.gc_maxlifetime', 86400 * 7); 
session_start();
require_once 'load_config.php';
require_once 'live_core.php'; 

while (ob_get_level()) ob_end_clean();
header('Content-Type: application/json');
$act = $_POST['action'] ?? '';
$uid = $_SESSION['uid'] ?? 0;

if ($uid == 0) { echo json_encode(['code'=>0, 'msg'=>'请先登录']); exit; }

// 1. 发起支付 (Init Payment)
if ($act === 'init_epay') {
    $level = $_POST['level'] ?? 'day';
    $type = $_POST['type'] ?? 'alipay';
    $product = $_POST['product'] ?? 'live'; 
    
    if ($product === 'video') {
        $prices = [
            'day' => $sys_conf['video_price_day'] ?? 3,
            'week' => $sys_conf['video_price_week'] ?? 15,
            'month' => $sys_conf['video_price_month'] ?? 30,
            'quarter' => $sys_conf['video_price_quarter'] ?? 80
        ];
        $name_prefix = "VideoVIP-";
    } else {
        $prices = [
            'day' => $sys_conf['price_day'] ?? 5,
            'week' => $sys_conf['price_week'] ?? 20,
            'month' => $sys_conf['price_month'] ?? 50,
            'quarter' => $sys_conf['price_quarter'] ?? 120
        ];
        $name_prefix = "LiveVIP-";
    }
    
    $amount = $prices[$level] ?? 5;
    $order_no = date('YmdHis') . rand(1000,9999);
    $db_level = $product . '_' . $level;

    $stmt = $db->prepare("INSERT INTO pay_orders (user_id, order_no, amount, vip_level, status, created_at) VALUES (?, ?, ?, ?, 0, NOW())");
    $stmt->bind_param("isds", $uid, $order_no, $amount, $db_level);
    $stmt->execute();

    // 易支付参数
    $epay_url = $sys_conf['epay_url'] ?? 'https://dida.yianzpy.com/';
    $base_url = preg_replace('/\/[^\/]+\.(php|html)$/i', '', $epay_url);
    $gateway = rtrim($base_url, '/') . '/submit.php';
    
    $pid = $sys_conf['epay_id'] ?? '1047';
    $key = $sys_conf['epay_key'] ?? 'WH5725r2TJZ21Z21727oQHzi5OJ7j5RT';
    
    $pay_type = 'alipay';
    if ($type == 'wxpay') $pay_type = 'wxpay';
    if ($type == 'usdt') $pay_type = 'qqpay'; 

    // 自动获取当前域名 (优先使用后台配置，否则使用当前访问域名)
    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https://" : "http://";
    $domain = $sys_conf['site_domain'] ?? ($protocol . $_SERVER['HTTP_HOST']);

    $data = [
        "pid"          => $pid,
        "type"         => $pay_type,
        "out_trade_no" => $order_no,
        "notify_url"   => rtrim($domain, '/') . '/epay_notify.php',
        "return_url"   => rtrim($domain, '/') . ($product === 'video' ? '/detail.php' : '/live.php'),
        "name"         => $name_prefix . $level,
        "money"        => $amount,
        "sitename"     => "988Live"
    ];

    ksort($data);
    $str = "";
    foreach ($data as $k => $v) {
        if ($v !== '' && $k != 'sign' && $k != 'sign_type') {
            $str .= $k . "=" . $v . "&";
        }
    }
    $str = substr($str, 0, -1) . $key;
    $data['sign'] = md5($str);
    $data['sign_type'] = 'MD5';

    $pay_url = $gateway . '?' . http_build_query($data);
    echo json_encode(['code'=>1, 'pay_url'=>$pay_url]);
    exit;
}
// live_ajax.php
if ($act === 'sync_vip') {
    $live = new LiveAPI($db, $sys_conf);
    $res = $live->getUserIdentity($uid);
    
    if (isset($res['key'])) {
        // ★★★ 强制重新查询数据库，不读缓存 ★★★
        $u = $db->query("SELECT is_vip, live_vip_expire, video_vip_expire FROM users WHERE id=$uid")->fetch_assoc();
        
        // 重新判断 VIP 逻辑
        $is_vip = false;
        if (!empty($u['live_vip_expire']) && strtotime($u['live_vip_expire']) > time()) $is_vip = true;
        if (!empty($u['video_vip_expire']) && strtotime($u['video_vip_expire']) > time()) $is_vip = true;

        if ($is_vip) {
             $_SESSION['is_vip'] = 1; // 更新 Session
             echo json_encode(['code'=>1, 'msg'=>'同步成功，您是尊贵的VIP (ID:'.$uid.')']);
        } else {
             $_SESSION['is_vip'] = 0;
             echo json_encode(['code'=>1, 'msg'=>'同步成功，当前为普通用户 (ID:'.$uid.')']);
        }
    } else {
        echo json_encode(['code'=>0, 'msg'=>'同步失败: ' . ($res['error']??'未知错误')]);
    }
    exit;
}
// 2. 补单/查单 (Check Pay)
if ($act === 'check_pay') {
    $time_limit = date('Y-m-d H:i:s', time() - 600);
    $order = null;

    // ★★★ 获取用户注册时间 (防止ID复用导致继承旧订单) ★★★
    $u_info = $db->query("SELECT created_at, live_vip_expire, video_vip_expire FROM users WHERE id=$uid")->fetch_assoc();
    $reg_time = $u_info['created_at'] ?? '2000-01-01 00:00:00';

    // 1. 先查【已支付】订单
    // ★★★ 增加条件：订单创建时间必须 >= 用户注册时间 ★★★
    $paid_order = $db->query("SELECT * FROM pay_orders WHERE user_id=$uid AND status=1 AND created_at > '$time_limit' AND created_at >= '$reg_time' ORDER BY id DESC LIMIT 1")->fetch_assoc();
    
    if ($paid_order) {
        // ★★★ 核心修复：即使订单已支付，也要检查用户是否真的拿到了 VIP 时间 ★★★
        // $u_check = ... (已在上方获取 $u_info)
        $is_vip_active = false;
        
        $parts = explode('_', $paid_order['vip_level']);
        $product_type = $parts[0] ?? 'live';
        
        if ($product_type === 'video') {
             if (!empty($u_info['video_vip_expire']) && strtotime($u_info['video_vip_expire']) > time()) $is_vip_active = true;
        } else {
             if (!empty($u_info['live_vip_expire']) && strtotime($u_info['live_vip_expire']) > time()) $is_vip_active = true;
        }
        
        if ($is_vip_active) {
            echo json_encode(['code'=>1, 'msg'=>'支付成功，权益已到账']);
            exit;
        } else {
            // 订单已支付但 VIP 没到账，强制进入下方的发货逻辑进行“补单”
            $order = $paid_order;
        }
    }

    // 2. 如果没查到已支付订单，查【未支付】订单并尝试远程核销
    if (!$order) {
        // ★★★ 同样增加注册时间校验 ★★★
        $sql_unpaid = "SELECT * FROM pay_orders WHERE user_id=$uid AND status=0 AND created_at > '$time_limit' AND created_at >= '$reg_time' ORDER BY id DESC LIMIT 1";
        $unpaid_order = $db->query($sql_unpaid)->fetch_assoc();
        
        if ($unpaid_order) {
            // 远程查单
            $epay_url = $sys_conf['epay_url'] ?? 'https://dida.yianzpy.com/';
            $pid = $sys_conf['epay_id'] ?? '1047';
            $key = $sys_conf['epay_key'] ?? 'WH5725r2TJZ21Z21727oQHzi5OJ7j5RT';
            
            $base_url = preg_replace('/\/[^\/]+\.(php|html)$/i', '', $epay_url);
            $query_url = rtrim($base_url, '/') . "/api.php?act=order&pid=$pid&key=$key&out_trade_no=" . $unpaid_order['order_no'];
            
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $query_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            $res = curl_exec($ch);
            curl_close($ch);
            
            $json = json_decode($res, true);
            
            if (isset($json['code']) && $json['code'] == 1 && isset($json['status']) && $json['status'] == 1) {
                $db->query("UPDATE pay_orders SET status=1, pay_time=NOW() WHERE id={$unpaid_order['id']}");
                $order = $unpaid_order; 
            }
        }
    }

    // 3. 执行发货逻辑
    if ($order) {
        $parts = explode('_', $order['vip_level']);
        $product_type = $parts[0] ?? 'live'; 
        $real_level = $parts[1] ?? $order['vip_level'];
        
        if ($product_type === 'video') {
            // 视频会员发货
            $db->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS video_vip_expire DATETIME DEFAULT NULL");
            $days_map = ['day'=>1, 'week'=>7, 'month'=>30, 'quarter'=>90];
            $days = $days_map[$real_level] ?? 1;
            
            $u = $db->query("SELECT video_vip_expire FROM users WHERE id=$uid")->fetch_assoc();
            $current_expire = (!empty($u['video_vip_expire'])) ? strtotime($u['video_vip_expire']) : 0;
            $start_time = ($current_expire > time()) ? $current_expire : time();
            $new_expire = date('Y-m-d H:i:s', $start_time + $days * 86400);
            
            $db->query("UPDATE users SET video_vip_expire='$new_expire', is_vip=1 WHERE id=$uid");
            echo json_encode(['code'=>1, 'msg'=>'视频会员已到账，有效期至：'.$new_expire]);
            
        } else {
            // 直播VIP发货
            $live = new LiveAPI($db, $sys_conf);
            $res = $live->grantVip($uid, $real_level);
            
            if ($res) {
                $_SESSION['is_vip'] = 1;
                echo json_encode(['code'=>1, 'msg'=>'直播权益已同步，请刷新观看']);
            } else {
                echo json_encode(['code'=>0, 'msg'=>'支付成功但授权延迟，请稍后刷新或联系客服']);
            }
        }
    } else {
        // 4. 兜底
        $u = $db->query("SELECT video_vip_expire, live_vip_expire FROM users WHERE id=$uid")->fetch_assoc();
        $is_valid = false;
        if ($u) {
            if (!empty($u['video_vip_expire']) && strtotime($u['video_vip_expire']) > time()) $is_valid = true;
            if (!empty($u['live_vip_expire']) && strtotime($u['live_vip_expire']) > time()) $is_valid = true;
        }
        
        if ($is_valid) {
            echo json_encode(['code'=>1, 'msg'=>'您目前是尊贵会员 (无新支付)']);
        } else {
            echo json_encode(['code'=>0, 'msg'=>'未找到支付成功的订单']);
        }
    }
    exit;
}

// 3. 同步 VIP 状态
if ($act === 'sync_vip') {
    $live = new LiveAPI($db, $sys_conf);
    $res = $live->getUserIdentity($uid);
    
    if (isset($res['key'])) {
        $u = $db->query("SELECT is_vip, live_vip_expire FROM users WHERE id=$uid")->fetch_assoc();
        if ($u['is_vip']) {
             echo json_encode(['code'=>1, 'msg'=>'同步成功，您是尊贵的VIP']);
        } else {
             echo json_encode(['code'=>1, 'msg'=>'同步成功，当前为普通用户']);
        }
    } else {
        echo json_encode(['code'=>0, 'msg'=>'同步失败: ' . ($res['error']??'未知错误')]);
    }
    exit;
}

// 4. 获取最近购买记录
if ($act === 'get_recent_buys') {
    $data = [];
    $names = ['张**','李**','王**','赵**','陈**','刘**','周**','吴**'];
    $actions = ['开通了日卡','开通了月卡','开通了季卡','续费了周卡'];
    for($i=0; $i<10; $i++) {
        $data[] = $names[array_rand($names)] . ' ' . $actions[array_rand($actions)] . ' ' . date('H:i');
    }
    echo json_encode(['code'=>1, 'data'=>$data]);
    exit;
}

// 5. 获取充值记录
if ($act === 'get_order_history') {
    $sql = "SELECT * FROM pay_orders WHERE user_id=$uid ORDER BY id DESC LIMIT 20";
    $res = $db->query($sql);
    $list = [];
    $levels = ['day'=>'日卡','week'=>'周卡','month'=>'月卡','quarter'=>'季卡'];
    while($row = $res->fetch_assoc()) {
        $row['level_name'] = $levels[$row['vip_level']] ?? $row['vip_level'];
        $list[] = $row;
    }
    echo json_encode(['code'=>1, 'data'=>$list]);
    exit;
}
?>
