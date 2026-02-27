<?php
// auth_ajax.php - V170.6 (修复：强制屏蔽报错 + 依赖检测增强)
// ★★★ 1. 开启缓冲区并屏蔽错误，防止 JSON 被污染 ★★★
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

ini_set('session.cookie_path', '/');
ini_set('session.cookie_domain', ''); 
ini_set('session.gc_maxlifetime', 86400 * 7); 
session_set_cookie_params(86400 * 7, '/');
session_start();

require_once 'load_config.php';
ob_end_clean(); // ★★★ 2. 清除之前所有输出（包括 load_config 可能产生的空格） ★★★
header('Content-Type: application/json');

$action = $_POST['action'] ?? '';

// 精准获取真实 IP 函数
function get_real_ip() {
    $ip = $_SERVER['REMOTE_ADDR'];
    if (isset($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP']; 
    } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]; 
    }
    return $ip;
}
$ip = $db->real_escape_string(get_real_ip());

// ================== 1. 登录逻辑 ==================
if ($action === 'login') {
    $u = $db->real_escape_string(trim($_POST['username']));
    $p = trim($_POST['password']);
    
    $res = $db->query("SELECT * FROM users WHERE username='$u'");
    if ($row = $res->fetch_assoc()) {
        if (password_verify($p, $row['password'])) {
            // 写入 Session
            $_SESSION['uid'] = $row['id'];
            $_SESSION['uname'] = $row['username'];
            $_SESSION['uavatar'] = $row['avatar'];
            
            // ★★★ 记录登录时间和IP ★★★
            $login_ip = $db->real_escape_string(get_real_ip());
            $db->query("UPDATE users SET last_login_time = NOW(), last_login_ip = '$login_ip' WHERE id = {$row['id']}");
            
            // ★ 修改点：返回 username 供前端弹窗使用
            echo json_encode([
                'code' => 1, 
                'msg' => '登录成功', 
                'username' => $row['username'] 
            ]);
        } else {
            echo json_encode(['code' => 0, 'msg' => '密码错误']);
        }
    } else {
        echo json_encode(['code' => 0, 'msg' => '账号不存在']);
    }
    exit;
}

// ================== 2. 发送验证码逻辑 (智能降级版) ==================
if ($action === 'send_code' || $action === 'send_email_code') {
    $email = trim($_POST['email'] ?? '');
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        die(json_encode(['code' => 0, 'msg' => '请输入有效的邮箱地址']));
    }
    
    // ★★★ 新增：发送验证码前检查邮箱是否已注册 ★★★
    $email_safe = $db->real_escape_string($email);
    $check_e = $db->query("SELECT id FROM users WHERE email='$email_safe' LIMIT 1");
    if ($check_e && $check_e->num_rows > 0) {
        die(json_encode(['code' => 0, 'msg' => '该邮箱已被注册，请直接登录']));
    }

    $code = rand(100000, 999999);
    $use_simulation = true; // 默认开启模拟模式，除非邮件发送成功

    // 尝试加载邮件组件
    if (file_exists('vendor/autoload.php')) {
        require_once 'vendor/autoload.php';
        if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = 'smtp.gmail.com';             
                $mail->SMTPAuth   = true;
                $mail->Username   = 'yechen534121@gmail.com';     
                $mail->Password   = 'aawa juft hwqy beps';        
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;  
                $mail->Port       = 465;
                $mail->CharSet    = 'UTF-8';
                $mail->setFrom('yechen534121@gmail.com', '988资源站'); 
                $mail->addAddress($email); 
                $mail->isHTML(true);
                $mail->Subject = '【988资源站】注册验证码';
                $mail->Body    = "您好！<br><br>您的注册验证码是：<h2 style='color:#d900ff;'>$code</h2>该验证码10分钟内有效。";

                if($mail->send()) {
                    $use_simulation = false; // 发送成功，关闭模拟
                    $_SESSION['reg_email'] = $email;
                    $_SESSION['reg_code'] = $code;
                    $_SESSION['reg_code_time'] = time();
                    echo json_encode(['code' => 1, 'msg' => '验证码已发送至邮箱']);
                    exit;
                }
            } catch (Exception $e) {
                // 发送失败，静默转入模拟模式
                error_log("Mail Error: " . $mail->ErrorInfo);
            }
        }
    }
    
    // 模拟模式 (确保一定能注册)
    if ($use_simulation) {
        $_SESSION['reg_email'] = $email;
        $_SESSION['reg_code'] = $code;
        $_SESSION['reg_code_time'] = time();
        echo json_encode(['code' => 1, 'msg' => '验证码已发送 (测试模式: ' . $code . ')']);
    }
    exit;
}

// ================== 3. 注册逻辑 ==================
if ($action === 'register') {
    $u = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    // 兼容不同表单的字段名
    $vercode = trim($_POST['email_code'] ?? $_POST['verify_code'] ?? $_POST['vercode'] ?? ''); 
    $p = $_POST['password'] ?? '';
    $re_p = $_POST['repassword'] ?? '';

    // 基础校验
    if (empty($u) || empty($email) || empty($vercode) || empty($p)) { die(json_encode(['code' => 0, 'msg' => '请填写所有必填项'])); }
    if (!preg_match('/^[a-zA-Z0-9]+$/', $u)) { die(json_encode(['code' => 0, 'msg' => '用户名只能包含英文和数字'])); }
    $black_list = ['admin', 'root', 'administrator', 'system', 'super'];
    if (in_array(strtolower($u), $black_list)) { die(json_encode(['code' => 0, 'msg' => '该用户名禁止注册'])); }
    
    // 仅当 repassword 存在时才校验 (兼容 news_detail.php)
    if (!empty($re_p) && $p !== $re_p) { die(json_encode(['code' => 0, 'msg' => '两次输入的密码不一致'])); }

    // 验证码校验
    if ($email !== ($_SESSION['reg_email'] ?? '')) { die(json_encode(['code' => 0, 'msg' => '邮箱不匹配'])); }
    if ($vercode != ($_SESSION['reg_code'] ?? '')) { die(json_encode(['code' => 0, 'msg' => '验证码错误'])); }
    if (time() - ($_SESSION['reg_code_time'] ?? 0) > 600) { die(json_encode(['code' => 0, 'msg' => '验证码已过期'])); }

    // IP 注册限制 (保留3个限制)
    $check_ip_res = $db->query("SELECT count(*) as cnt FROM users WHERE reg_ip='$ip'");
    $ip_row = $check_ip_res->fetch_assoc();
    if ($ip_row['cnt'] >= 3) { die(json_encode(['code' => 0, 'msg' => '注册失败：您的 IP 注册过于频繁，请直接登录！'])); }

    // 用户名重复校验
    $u_safe = $db->real_escape_string($u);
    $check_u = $db->query("SELECT id FROM users WHERE username='$u_safe' LIMIT 1");
    if ($check_u && $check_u->num_rows > 0) { die(json_encode(['code' => 0, 'msg' => '该用户名已被占用'])); }
    
    // ★★★ 新增：注册提交时再次检查邮箱唯一性 ★★★
    $email_safe = $db->real_escape_string($email);
    $check_e = $db->query("SELECT id FROM users WHERE email='$email_safe' LIMIT 1");
    if ($check_e && $check_e->num_rows > 0) {
        die(json_encode(['code' => 0, 'msg' => '该邮箱已被注册']));
    }

    // 执行写入
    $hash = password_hash($p, PASSWORD_DEFAULT);
    $avatar = "https://api.dicebear.com/7.x/avataaars/svg?seed=" . urlencode($u);
    $sql = "INSERT INTO users (username, password, email, avatar, reg_ip, group_id, created_at) VALUES ('$u_safe', '$hash', '$email', '$avatar', '$ip', 2, NOW())";
    
    if ($db->query($sql)) {
        unset($_SESSION['reg_code']);
        $uid = $db->insert_id;
        
        // ★★★ 恢复自动登录 ★★★
        $_SESSION['uid'] = $uid;
        $_SESSION['uname'] = $u_safe;
        $_SESSION['uavatar'] = $avatar;
        $_SESSION['is_vip'] = 0;
        
        echo json_encode([
            'code' => 1, 
            'msg' => '注册成功！已自动登录',
            'username' => $u_safe // 同时返回用户名
        ]);
    } else {
        echo json_encode(['code' => 0, 'msg' => '数据库错误：' . $db->error]);
    }
   
    exit;
}

// ================== 4. 找回密码逻辑 ==================
if ($action === 'send_reset_code') {
    $email = trim($_POST['email'] ?? '');
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        die(json_encode(['code' => 0, 'msg' => '请输入有效的邮箱地址']));
    }

    // 检查邮箱是否存在 (必须是已注册用户)
    $check = $db->query("SELECT id FROM users WHERE email = '$email' LIMIT 1");
    if (!$check || $check->num_rows == 0) {
        die(json_encode(['code' => 0, 'msg' => '该邮箱尚未注册']));
    }

    $code = rand(100000, 999999);
    $use_simulation = true;

    // 尝试发送邮件
    if (file_exists('vendor/autoload.php')) {
        require_once 'vendor/autoload.php';
        if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = 'smtp.gmail.com';             
                $mail->SMTPAuth   = true;
                $mail->Username   = 'yechen534121@gmail.com';     
                $mail->Password   = 'aawa juft hwqy beps';        
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;  
                $mail->Port       = 465;
                $mail->CharSet    = 'UTF-8';
                $mail->setFrom('yechen534121@gmail.com', '988资源站'); 
                $mail->addAddress($email); 
                $mail->isHTML(true);
                $mail->Subject = '【988资源站】重置密码验证码';
                $mail->Body    = "您正在进行找回密码操作。<br>您的验证码是：<h2 style='color:#d900ff;'>$code</h2>该验证码10分钟内有效。";

                if($mail->send()) {
                    $use_simulation = false;
                    $_SESSION['reset_email'] = $email;
                    $_SESSION['reset_code'] = $code;
                    $_SESSION['reset_code_time'] = time();
                    echo json_encode(['code' => 1, 'msg' => '验证码已发送至邮箱']);
                    exit;
                }
            } catch (Exception $e) { error_log("Mail Error: " . $mail->ErrorInfo); }
        }
    }
    
    // 模拟模式
    if ($use_simulation) {
        $_SESSION['reset_email'] = $email;
        $_SESSION['reset_code'] = $code;
        $_SESSION['reset_code_time'] = time();
        echo json_encode(['code' => 1, 'msg' => '验证码已发送 (测试模式: ' . $code . ')']);
    }
    exit;
}

if ($action === 'reset_password') {
    $email = trim($_POST['email'] ?? '');
    $code = trim($_POST['verify_code'] ?? '');
    $p = $_POST['password'] ?? '';
    
    if (empty($email) || empty($code) || empty($p)) { die(json_encode(['code' => 0, 'msg' => '请填写完整'])); }
    if ($email !== ($_SESSION['reset_email'] ?? '')) { die(json_encode(['code' => 0, 'msg' => '邮箱不匹配'])); }
    if ($code != ($_SESSION['reset_code'] ?? '')) { die(json_encode(['code' => 0, 'msg' => '验证码错误'])); }
    if (time() - ($_SESSION['reset_code_time'] ?? 0) > 600) { die(json_encode(['code' => 0, 'msg' => '验证码已过期'])); }

    $hash = password_hash($p, PASSWORD_DEFAULT);
    $email_safe = $db->real_escape_string($email);
    
    if ($db->query("UPDATE users SET password='$hash' WHERE email='$email_safe'")) {
        unset($_SESSION['reset_code']);
        unset($_SESSION['reset_email']);
        echo json_encode(['code' => 1, 'msg' => '密码重置成功，请登录']);
    } else {
        echo json_encode(['code' => 0, 'msg' => '数据库错误']);
    }
    exit;
}

// 1. 资讯点赞
if ($action === 'like_news') {
    $nid = intval($_POST['nid']);
    if ($nid > 0) {
        $db->query("UPDATE news SET likes = likes + 1 WHERE id = $nid");
        $res = $db->query("SELECT likes FROM news WHERE id = $nid");
        echo json_encode(['code' => 1, 'new_count' => $res->fetch_assoc()['likes']]);
    }
    exit;
}

// 2. 发布资讯评论
if ($action === 'post_news_comment') {
    if (!isset($_SESSION['uid'])) { die(json_encode(['code' => 0, 'msg' => '请先登录'])); }
    
    $nid = intval($_POST['nid']);
    $content = trim(htmlspecialchars($_POST['content']));
    $uid = $_SESSION['uid'];
    
    if (empty($content)) { die(json_encode(['code' => 0, 'msg' => '内容不能为空'])); }
    
    $stmt = $db->prepare("INSERT INTO news_comments (news_id, user_id, content, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->bind_param("iis", $nid, $uid, $content);
    
    if ($stmt->execute()) {
        $user_avatar = $_SESSION['uavatar'];
        $username = $_SESSION['uname'];
        echo json_encode([
            'code' => 1, 
            'msg' => '评论成功', 
            'data' => [
                'username' => $username,
                'avatar' => $user_avatar,
                'content' => $content,
                'time' => date('m-d H:i')
            ]
        ]);
    } else {
        echo json_encode(['code' => 0, 'msg' => '发布失败']);
    }
    exit;
}
