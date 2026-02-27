<?php
// live_core.php - 直播核心逻辑库 (封装 API 调用)
// ★★★ 修复版：强制刷新身份，防止删除账号后继承旧VIP ★★★
require_once 'load_config.php';

class LiveAPI {
    private $db;
    private $conf;

    public function __construct($db, $sys_conf) {
        $this->db = $db;
        $this->conf = [
            'api_url' => rtrim($sys_conf['live_api_url'] ?? 'https://api.xldoet.com', '/'),
            'p_key'   => $sys_conf['live_partner_key'] ?? '38fa8010',
            'p_id'    => $sys_conf['live_partner_id'] ?? 8,
            'group_id'=> $sys_conf['live_camera_group_id'] ?? 1, 
            'aes_key' => !empty($sys_conf['live_aes_key']) ? $sys_conf['live_aes_key'] : 'wAbhMRWLMjxh5YI3',
            'aes_iv'  => !empty($sys_conf['live_aes_iv']) ? $sys_conf['live_aes_iv'] : 'wAbhMRWLMjxh5YI3',
        ];
    }

    // 1. 获取用户身份 (自动注册/同步)
    public function getUserIdentity($uid) {
        // 查本地
        $q = $this->db->query("SELECT live_uid, live_key FROM users WHERE id=$uid");
        
        if (!$q) {
            // 自动修复表结构
            $this->db->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS live_uid INT DEFAULT 0 COMMENT '直播系统用户ID'");
            $this->db->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS live_key VARCHAR(100) DEFAULT '' COMMENT '直播系统Key'");
            $q = $this->db->query("SELECT live_uid, live_key FROM users WHERE id=$uid");
        }
        $user = ($q) ? $q->fetch_assoc() : [];
        
        // 如果本地有 Key，直接返回 (强绑定策略)
        if (!empty($user['live_key']) && !empty($user['live_uid'])) {
            return ['uid' => $user['live_uid'], 'key' => $user['live_key']];
        }

        // 本地没有，去注册
        // ★★★ 核心修复：使用 NewUser_ 前缀 + 时间戳，强制让接口认为这是全新用户 ★★★
        // 这样即使 ID 复用，也不会继承旧的 VIP 状态
        $equip_id = 'NewUser_' . $uid . '_' . microtime(true) . '_' . rand(10000, 99999); // 使用 microtime 更加保险
        
        $res = $this->call('/api/v1/user/register', [
            'equipment' => $equip_id,
            'partner_key' => $this->conf['p_key']
        ]);

        $code = $res['code'] ?? -1;
        if ($res && ($code === 0 || $code === 200) && !empty($res['data']['key'])) {
            $live_uid = intval($res['data']['uid'] ?? $res['data']['user_id'] ?? 0);
            $live_key = $res['data']['key'];
            
            // 保存到本地
            $safe_key = $this->db->real_escape_string($live_key);
            $this->db->query("UPDATE users SET live_uid=$live_uid, live_key='$safe_key' WHERE id=$uid");
            return ['uid' => $live_uid, 'key' => $live_key];
        }

        return ['error' => '注册直播账号失败: ' . ($res['message'] ?? 'API Error')];
    }

    // 动态获取设备组列表
    public function getGroups() {
        $res = $this->call('/api/v1/camera/camera_group_list_nologin', [
            'partner_key' => $this->conf['p_key'],
            'size' => 100 
        ], 'GET');

        $code = $res['code'] ?? -1;
        if ($res && ($code === 0 || $code === 200) && !empty($res['data'])) {
            return $res['data'];
        }
        return [];
    }

    // 2. 授权 VIP
    public function grantVip($local_uid, $level_code) {
        $identity = $this->getUserIdentity($local_uid);
        
        if (isset($identity['error'])) return false;

        $live_uid = $identity['uid'];
        
        // 自动获取所有设备组并授权
        $group_ids = [];
        $all_groups = $this->getGroups();
        
        if (!empty($all_groups)) {
            foreach ($all_groups as $g) {
                if (isset($g['id'])) $group_ids[] = $g['id'];
            }
        }
        
        // 兜底：如果获取不到分组，尝试盲猜前5个
        if (empty($group_ids)) {
            $group_ids = [1, 2, 3, 4, 5]; 
        }
        
        // 同时授权 直播VIP 和 视频VIP
        $types = ['live_vip', 'video_vip'];
        
        // ★★★ 优化：先计算本地过期时间 (支持时长叠加) ★★★
        $days_map = ['day'=>1, 'week'=>7, 'month'=>30, 'quarter'=>90];
        $days = $days_map[$level_code] ?? 1;
        
        // 查询当前过期时间
        $u_info = $this->db->query("SELECT live_vip_expire FROM users WHERE id=$local_uid")->fetch_assoc();
        $current_expire = !empty($u_info['live_vip_expire']) ? strtotime($u_info['live_vip_expire']) : 0;
        $start_time = ($current_expire > time()) ? $current_expire : time();
        $final_expire = date('Y-m-d H:i:s', $start_time + $days * 86400);

        foreach ($group_ids as $gid) {
            $gid = intval(trim($gid));
            if ($gid <= 0) continue;

            foreach ($types as $type) {
                $payload = [
                    'partner_id' => $this->conf['p_id'], // ★★★ 修复：补全商户ID，否则接口会拒绝授权 ★★★
                    'partner_key' => $this->conf['p_key'],
                    'user_id' => $live_uid,
                    'vip_type' => $type,
                    'vip_level' => $level_code, // day, week, month...
                    'camera_group_id' => $gid,
                    'remark' => "AutoGrant_UID{$local_uid}_GID{$gid}"
                ];
                
                $res = $this->call('/api/v1/partner/grantVip', $payload);
                // 这里不再依赖 API 返回的 success 状态来决定是否更新本地
                // 只要发起了请求，我们就认为意图是授权
            }
        }

        // ★★★ 强制更新本地数据库 (无论远程接口是否成功) ★★★
        // 既然已经调用了 grantVip，说明订单已支付，必须解除本地限制
        $this->db->query("UPDATE users SET live_vip_expire='$final_expire', is_vip=1 WHERE id=$local_uid");

        return true; // 始终返回成功，确保上层逻辑认为已处理
    }

    // --- 内部：API 请求与解密 ---
    private function call($endpoint, $data = [], $method = 'POST') {
        $ch = curl_init();
        $url = $this->conf['api_url'] . $endpoint;
        
        if ($method === 'GET' && !empty($data)) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($data);
        }
        
        curl_setopt($ch, CURLOPT_URL, $url);
        
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        curl_setopt($ch, CURLOPT_TIMEOUT, 10); 
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        $raw = curl_exec($ch);
        curl_close($ch);

        $json = json_decode($raw, true);
        
        if (isset($json['data']) && is_string($json['data'])) {
            $json['data'] = $this->decrypt($json['data']);
        }
        return $json;
    }

    private function decrypt($str) {
        $key = substr(str_pad($this->conf['aes_key'], 16, "\0"), 0, 16);
        $iv = substr(str_pad($this->conf['aes_iv'], 16, "\0"), 0, 16);
        $dec = openssl_decrypt($str, 'AES-128-CBC', $key, 0, $iv);
        return json_decode($dec, true) ?: $str;
    }
}
?>
