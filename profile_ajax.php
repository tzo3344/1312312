<?php
// profile_ajax.php - V260.0 (含隐私设置保存)
session_start();
require_once 'load_config.php';
header('Content-Type: application/json');

if (!isset($_SESSION['uid'])) { echo json_encode(['code'=>0, 'msg'=>'登录过期']); exit; }
$uid = $_SESSION['uid'];
$act = $_POST['action'] ?? '';

// ... (保留之前的 upload_base64 函数) ...
function upload_base64($base64_string, $prefix) {
    global $uid, $sys_conf;
    if (empty($base64_string)) return false;
    if (preg_match('/^(data:\s*image\/(\w+);base64,)/', $base64_string, $result)) {
        $type = strtolower($result[2]); if ($type == 'jpeg') $type = 'jpg';
        if (!in_array($type, ['jpg', 'png', 'gif', 'webp'])) return false;
        $rel_path = "/uploads/users/$uid"; $abs_dir = __DIR__ . $rel_path;
        if (!is_dir($abs_dir)) mkdir($abs_dir, 0777, true);
        $filename = $prefix . "_" . time() . rand(1000,9999) . "." . $type;
        if (file_put_contents("$abs_dir/$filename", base64_decode(str_replace($result[1], '', $base64_string)))) return $rel_path . "/" . $filename;
    }
    return false;
}

try {
    if ($act === 'save_profile') {
        $sets = [];
        // 昵称/简介/密码 (保持不变)
        if (!empty($_POST['username'])) {
            $username = trim($_POST['username']);
            if ($username != $_SESSION['uname']) {
                $check = $db->query("SELECT id FROM users WHERE username='$username' AND id!=$uid");
                if ($check->num_rows > 0) { echo json_encode(['code'=>0, 'msg'=>'昵称被占用了']); exit; }
                $sets[] = "username='".$db->real_escape_string($username)."'";
                $_SESSION['uname'] = $username;
            }
        }
        if (isset($_POST['bio'])) $sets[] = "bio='".$db->real_escape_string($_POST['bio'])."'";
        if (!empty($_POST['new_password'])) {
            $np = trim($_POST['new_password']);
            if (strlen($np)<6) { echo json_encode(['code'=>0,'msg'=>'密码太短']); exit; }
            $sets[] = "password='".password_hash($np, PASSWORD_DEFAULT)."'";
        }
        if (!empty($_POST['avatar_data'])) { $url = upload_base64($_POST['avatar_data'], 'avatar'); if($url) { $sets[]="avatar='$url'"; $_SESSION['uavatar']=$url; } }
        if (!empty($_POST['banner_data'])) { $url = upload_base64($_POST['banner_data'], 'banner'); if($url) $sets[]="banner='$url'"; }

        // ★★★ 新增：隐私设置 ★★★
        // Checkbox 不选中时不传值，所以要判断 isset
        $p_fans = isset($_POST['privacy_fans']) ? 1 : 0;
        $p_follows = isset($_POST['privacy_follows']) ? 1 : 0;
        $sets[] = "privacy_fans=$p_fans";
        $sets[] = "privacy_follows=$p_follows";

        if (!empty($sets)) {
            $sql = "UPDATE users SET " . implode(',', $sets) . " WHERE id=$uid";
            if ($db->query($sql)) echo json_encode(['code'=>1, 'msg'=>'保存成功']);
            else echo json_encode(['code'=>0, 'msg'=>'保存失败']);
        } else {
            echo json_encode(['code'=>1, 'msg'=>'保存成功']);
        }
        exit;
    }
} catch (Exception $e) { echo json_encode(['code'=>0, 'msg'=>'Error']); }
?>