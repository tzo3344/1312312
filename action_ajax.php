<?php
// action_ajax.php - V360.10 (全能互动版：含登录注册、资讯互动、视频社区)
error_reporting(0); // ★★★ 核心修复：屏蔽所有报错，防止破坏 JSON 格式 ★★★
ini_set('display_errors', 0);
session_start();
require_once 'load_config.php';
header('Content-Type: application/json');

$act = $_POST['action'] ?? '';

// ============================================================
// ★★★ 1. 公开接口 (无需登录即可调用) ★★★
// ============================================================

// 1.1 无限加载推荐 (视频/帖子)
if ($act === 'load_related') {
    $tid = intval($_POST['tid'] ?? 0);
    $vid = intval($_POST['vid'] ?? 0);
    $page = intval($_POST['page'] ?? 1);
    $limit = 10;
    $offset = ($page - 1) * $limit;
    
    $data = [];

    // --- 情况 A：如果是社区视频 (tid=0) ---
    if ($tid == 0) {
        $sql = "SELECT p.id, p.content as title, p.cover_url as pic, p.created_at as time, p.views, u.username as up 
                FROM user_posts p 
                LEFT JOIN users u ON p.user_id = u.id 
                WHERE p.status = 1 AND p.visibility = 1 AND p.id != $vid 
                ORDER BY RAND() LIMIT $limit";
        $res = $db->query($sql);
        
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $item = [
                    'id' => $row['id'],
                    'title' => $row['title'] ? mb_substr($row['title'], 0, 30) : '用户动态',
                    'pic' => $row['pic'],
                    'time' => date('m-d', strtotime($row['time'])),
                    'views' => number_format($row['views']),
                    'type' => '社区', 
                    'up' => $row['up'],
                    'is_community' => true 
                ];
                $data[] = $item;
            }
        }
    } 
    // --- 情况 B：如果是官方视频 ---
    else {
        $sql = "SELECT v.id, v.vod_name, v.vod_pic, v.vod_time, v.vod_hits, v.vod_area, t.type_name, v.user_id 
                FROM videos v 
                LEFT JOIN my_types t ON v.type_id=t.type_id 
                WHERE v.type_id=$tid AND v.id != $vid 
                ORDER BY v.vod_time DESC LIMIT $offset, $limit";
        $res = $db->query($sql);
        
        if (!$res || $res->num_rows == 0) {
            $sql = "SELECT v.id, v.vod_name, v.vod_pic, v.vod_time, v.vod_hits, v.vod_area, t.type_name, v.user_id 
                    FROM videos v 
                    LEFT JOIN my_types t ON v.type_id=t.type_id 
                    WHERE v.id != $vid 
                    ORDER BY v.vod_time DESC LIMIT $offset, $limit";
            $res = $db->query($sql);
        }
        
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $item = [
                    'id' => $row['id'],
                    'title' => $row['vod_name'],
                    'pic' => $row['vod_pic'],
                    'time' => date('m-d', strtotime($row['vod_time'])),
                    'views' => number_format($row['vod_hits']),
                    'type' => $row['type_name'] ?? 'HD',
                    'up' => '管理员',
                    'is_community' => false
                ];
                if (isset($row['user_id']) && $row['user_id'] > 0) {
                    $u = $db->query("SELECT username FROM users WHERE id={$row['user_id']}")->fetch_assoc();
                    if($u) $item['up'] = $u['username'];
                }
                $data[] = $item;
            }
        }
    }
    
    echo json_encode(['code'=>1, 'data'=>$data]);
    exit;
}

// 1.2 发送邮件验证码 (模拟/真实)
if ($act === 'send_email_code') {
    $email = trim($_POST['email']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['code'=>0, 'msg'=>'邮箱格式不正确']); exit;
    }

    // 检查邮箱是否已被注册
    $check = $db->query("SELECT id FROM users WHERE email = '$email' LIMIT 1");
    if ($check && $check->num_rows > 0) {
        echo json_encode(['code'=>0, 'msg'=>'该邮箱已被注册，请直接登录']); exit;
    }

    // 生成6位验证码
    $code = rand(100000, 999999);
    $_SESSION['email_code'] = $code;
    $_SESSION['email_addr'] = $email;
    $_SESSION['code_time'] = time();

    // ★★★ 提示：正式环境请在此处接入 PHPMailer 发送邮件 ★★★
    // 当前为模拟模式，直接返回成功，验证码在下方提示中查看
    
    echo json_encode(['code' => 1, 'msg' => '验证码已发送 (测试码: '.$code.')']);
    exit;
}

// 1.3 用户注册
if ($act === 'register') {
    $username = $db->real_escape_string(trim($_POST['username']));
    $password = trim($_POST['password']);
    $email = $db->real_escape_string(trim($_POST['email']));
    $code = trim($_POST['verify_code'] ?? '');

    // 基础校验
    if (empty($username) || empty($password)) { echo json_encode(['code'=>0, 'msg'=>'账号密码不能为空']); exit; }

    // 校验验证码 (如果session里有才校验，防止直接绕过)
    if (isset($_SESSION['email_code'])) {
        if ($code != $_SESSION['email_code']) {
            echo json_encode(['code'=>0, 'msg'=>'验证码错误']); exit;
        }
        if ($email != $_SESSION['email_addr']) {
            echo json_encode(['code'=>0, 'msg'=>'邮箱不匹配']); exit;
        }
    }

    // 校验用户名唯一性
    $check = $db->query("SELECT id FROM users WHERE username = '$username' LIMIT 1");
    if ($check && $check->num_rows > 0) {
        echo json_encode(['code'=>0, 'msg'=>'用户名已存在']); exit;
    }

    // 密码加密
    $pwd_hash = password_hash($password, PASSWORD_DEFAULT);
    $ip = $_SERVER['REMOTE_ADDR'];
    $avatar = 'assets/img/default-avatar.png'; 

    $sql = "INSERT INTO users (username, password, email, avatar, reg_ip, created_at) 
            VALUES ('$username', '$pwd_hash', '$email', '$avatar', '$ip', NOW())";

    if ($db->query($sql)) {
        $uid = $db->insert_id;
        // 自动登录
        $_SESSION['uid'] = $uid;
        $_SESSION['uname'] = $username; // 统一 Session 键名
        $_SESSION['username'] = $username;
        $_SESSION['uavatar'] = $avatar;
        $_SESSION['user_avatar'] = $avatar;
        
        unset($_SESSION['email_code']);
        echo json_encode(['code' => 1, 'msg' => '注册成功']);
    } else {
        echo json_encode(['code' => 0, 'msg' => '数据库错误']);
    }
    exit;
}

// 1.4 用户登录
if ($act === 'login') {
    $user = $db->real_escape_string(trim($_POST['username']));
    $pwd = trim($_POST['password']);

    $sql = "SELECT * FROM users WHERE username = '$user' OR email = '$user' LIMIT 1";
    $query = $db->query($sql);

    if ($query && $query->num_rows > 0) {
        $row = $query->fetch_assoc();
        // 兼容 MD5 (旧用户) 和 Password_Hash (新用户)
        if (password_verify($pwd, $row['password']) || md5($pwd) === $row['password']) {
            $_SESSION['uid'] = $row['id'];
            $_SESSION['uname'] = $row['username'];
            $_SESSION['username'] = $row['username'];
            $_SESSION['uavatar'] = $row['avatar'];
            $_SESSION['user_avatar'] = $row['avatar'];
            
            echo json_encode(['code' => 1, 'msg' => '登录成功']);
        } else {
            echo json_encode(['code' => 0, 'msg' => '密码错误']);
        }
    } else {
        echo json_encode(['code' => 0, 'msg' => '账号不存在']);
    }
    exit;
}

// 1.5 资讯点赞 (无需登录也可点赞，用Cookie限制)
if ($act === 'like_news') {
    $nid = intval($_POST['nid']);
    if (isset($_COOKIE['liked_news_'.$nid])) {
        echo json_encode(['code'=>0, 'msg'=>'已赞过']); exit;
    }
    
    $db->query("UPDATE news SET likes = likes + 1 WHERE id = $nid");
    setcookie('liked_news_'.$nid, '1', time()+86400*30, '/');
    
    $new_count = $db->query("SELECT likes FROM news WHERE id=$nid")->fetch_assoc()['likes'];
    echo json_encode(['code' => 1, 'new_count' => $new_count]);
    exit;
}


// ============================================================
// ★★★ 2. 需登录接口 (安全拦截) ★★★
// ============================================================
if (!isset($_SESSION['uid'])) {
    echo json_encode(['code'=>0, 'msg'=>'请先登录']); exit;
}

$uid = $_SESSION['uid'];
$uname = $_SESSION['uname'];
$uavatar = $_SESSION['uavatar'];
$vid = intval($_POST['vid'] ?? $_POST['pid'] ?? 0); // 兼容 pid 和 vid

// 通用通知函数
function send_notify($db, $to_uid, $type, $src_id, $content) {
    if ($to_uid == $_SESSION['uid']) return; 
    $c = $db->real_escape_string($content);
    $db->query("INSERT INTO notifications (user_id, type, source_id, content, created_at) VALUES ($to_uid, '$type', $src_id, '$c', NOW())");
}

// 2.1 资讯评论
if ($act === 'post_news_comment') {
    $nid = intval($_POST['nid']);
    $content = $db->real_escape_string(strip_tags($_POST['content']));
    
    if (empty($content)) { echo json_encode(['code'=>0, 'msg'=>'内容为空']); exit; }
    
    $sql = "INSERT INTO news_comments (news_id, user_id, content, created_at) VALUES ($nid, $uid, '$content', NOW())";
    if ($db->query($sql)) {
        $res_data = [
            'username' => $uname,
            'avatar' => $uavatar,
            'content' => htmlspecialchars($_POST['content'])
        ];
        echo json_encode(['code' => 1, 'data' => $res_data]);
    } else {
        echo json_encode(['code' => 0, 'msg' => '发布失败']);
    }
    exit;
}

// 2.2 视频/帖子点赞
if ($act === 'like_video' || $act === 'like_post') {
    $check = $db->query("SELECT id FROM video_likes WHERE video_id=$vid AND user_id=$uid");
    
    if ($check->num_rows > 0) {
        $row = $check->fetch_assoc();
        $db->query("DELETE FROM video_likes WHERE id={$row['id']}");
        $db->query("UPDATE videos SET vod_up = GREATEST(vod_up - 1, 0) WHERE id=$vid");
        $db->query("UPDATE user_posts SET likes = GREATEST(likes - 1, 0) WHERE id=$vid");
        $msg = '已取消';
        $status = 'unliked';
    } else {
        $db->query("INSERT INTO video_likes (video_id, user_id, created_at) VALUES ($vid, $uid, NOW())");
        $db->query("UPDATE videos SET vod_up = vod_up + 1 WHERE id=$vid");
        $db->query("UPDATE user_posts SET likes = likes + 1 WHERE id=$vid");
        
        // 发送通知逻辑
        $v_info = $db->query("SELECT user_id FROM videos WHERE id=$vid");
        if ($v_info->num_rows > 0) {
            $info = $v_info->fetch_assoc();
            if ($info['user_id'] > 0) send_notify($db, $info['user_id'], 'like', $vid, "$uname 赞了你的视频");
        } else {
            $p_info = $db->query("SELECT user_id FROM user_posts WHERE id=$vid");
            if ($p_info->num_rows > 0) {
                $info = $p_info->fetch_assoc();
                send_notify($db, $info['user_id'], 'like', $vid, "$uname 赞了你的动态");
            }
        }
        $msg = '点赞成功';
        $status = 'liked';
    }
    
    $new_count = 0;
    $res1 = $db->query("SELECT vod_up FROM videos WHERE id=$vid");
    if($res1->num_rows > 0) { $new_count = $res1->fetch_assoc()['vod_up']; }
    else {
        $res2 = $db->query("SELECT likes FROM user_posts WHERE id=$vid");
        if($res2->num_rows > 0) { $new_count = $res2->fetch_assoc()['likes']; }
    }
    
    echo json_encode(['code'=>1, 'msg'=>$msg, 'status'=>$status, 'new_count'=>$new_count]);
    exit;
}

// 2.3 视频/帖子评论
if ($act === 'post_comment') {
    $content = trim($_POST['content'] ?? '');
    $pid = intval($_POST['pid'] ?? 0); 
    $reply_uid = intval($_POST['reply_uid'] ?? 0); 
    $is_community = isset($_POST['type']) && $_POST['type'] === 'community';

    if (mb_strlen($content) < 1) { echo json_encode(['code'=>0, 'msg'=>'内容为空']); exit; }
    $safe_content = htmlspecialchars($db->real_escape_string($content));
    
    $sql = "INSERT INTO comments (video_id, user_id, content, parent_id, reply_to_uid, created_at) 
            VALUES ($vid, $uid, '$safe_content', $pid, $reply_uid, NOW())";
    
    if ($db->query($sql)) {
        $new_id = $db->insert_id;
        
        if ($is_community) {
            try {
                $db->query("UPDATE user_posts SET comments_count = comments_count + 1 WHERE id=$vid");
            } catch (Exception $e) {
                $db->query("ALTER TABLE user_posts ADD COLUMN comments_count INT DEFAULT 0");
                $db->query("UPDATE user_posts SET comments_count = comments_count + 1 WHERE id=$vid");
            }
        }

        if ($pid > 0 && $reply_uid > 0) {
            send_notify($db, $reply_uid, 'reply', $vid, "用户 $uname 回复了你的评论");
        } else {
            $target_uid = 0;
            if ($is_community) {
                $p_info = $db->query("SELECT user_id FROM user_posts WHERE id=$vid")->fetch_assoc();
                $target_uid = $p_info['user_id'] ?? 0;
            } else {
                $v_info = $db->query("SELECT user_id FROM videos WHERE id=$vid")->fetch_assoc();
                $target_uid = $v_info['user_id'] ?? 0;
            }
            if ($target_uid > 0) send_notify($db, $target_uid, 'comment', $vid, "用户 $uname 评论了你的内容");
        }
        
        echo json_encode([
            'code' => 1, 
            'msg' => '发布成功', 
            'data' => [
                'id' => $new_id,
                'user_id' => $uid,
                'username' => $uname, 
                'avatar' => $uavatar, 
                'content' => $safe_content, 
                'created_at' => date('Y-m-d H:i:s'),
                'time' => '刚刚'
            ]
        ]);
    } else {
        echo json_encode(['code'=>0, 'msg'=>'发布失败']);
    }
    exit;
}

// 2.4 关注/取关
if ($act === 'toggle_follow' || $act === 'follow_user') {
    $to_uid = intval($_POST['target_id'] ?? $_POST['to_uid']); 
    if ($to_uid == $uid) { echo json_encode(['code'=>0, 'msg'=>'不能关注自己']); exit; }
    
    $check = $db->query("SELECT id FROM user_follows WHERE follower_id=$uid AND following_id=$to_uid");
    
    if ($check->num_rows > 0) {
        $db->query("DELETE FROM user_follows WHERE follower_id=$uid AND following_id=$to_uid");
        $status = 'unfollowed';
        $msg = '已取消关注';
    } else {
        $db->query("INSERT INTO user_follows (follower_id, following_id) VALUES ($uid, $to_uid)");
        send_notify($db, $to_uid, 'follow', $uid, "用户 $uname 关注了你！");
        $status = 'followed';
        $msg = '关注成功！';
    }
    
    $fans_count = $db->query("SELECT COUNT(*) as c FROM user_follows WHERE following_id=$to_uid")->fetch_assoc()['c'];
    echo json_encode(['code'=>1, 'msg'=>$msg, 'status'=>$status, 'fans'=>$fans_count]);
    exit;
}

// 2.5 发送私信
if ($act === 'send_message' || $act === 'send_msg') {
    $to_uid = intval($_POST['target_id'] ?? $_POST['to_uid']);
    $msg = trim($_POST['content']);
    
    if ($to_uid <= 0 || empty($msg)) { echo json_encode(['code'=>0,'msg'=>'内容为空']); exit; }
    
    $blocked = $db->query("SELECT id FROM user_blocks WHERE user_id=$to_uid AND blocked_uid=$uid");
    if ($blocked->num_rows > 0) { echo json_encode(['code'=>0, 'msg'=>'发送失败：对方已拒收你的消息']); exit; }

    $safe_msg = htmlspecialchars($db->real_escape_string($msg));
    $db->query("INSERT INTO private_messages (sender_id, receiver_id, content, created_at) VALUES ($uid, $to_uid, '$safe_msg', NOW())");
    
    send_notify($db, $to_uid, 'message', $uid, "用户 $uname 给你发了一条私信");
    echo json_encode(['code'=>1, 'msg'=>'发送成功']);
    exit;
}

// 2.6 拉黑
if ($act === 'block_user') {
    $target_id = intval($_POST['target_id']);
    if ($target_id == $uid) { echo json_encode(['code'=>0, 'msg'=>'不能拉黑自己']); exit; }

    $check = $db->query("SELECT id FROM user_blocks WHERE user_id=$uid AND blocked_uid=$target_id");
    if ($check->num_rows > 0) {
        $db->query("DELETE FROM user_blocks WHERE user_id=$uid AND blocked_uid=$target_id");
        echo json_encode(['code'=>1, 'msg'=>'已解除拉黑']);
    } else {
        $db->query("INSERT INTO user_blocks (user_id, blocked_uid) VALUES ($uid, $target_id)");
        $db->query("DELETE FROM user_follows WHERE follower_id=$uid AND following_id=$target_id");
        $db->query("DELETE FROM user_follows WHERE follower_id=$target_id AND following_id=$uid");
        echo json_encode(['code'=>1, 'msg'=>'已拉黑该用户']);
    }
    exit;
}

// 2.7 投诉
if ($act === 'report_user') {
    $target_id = intval($_POST['target_id']);
    $reason = trim($_POST['reason']);
    if (empty($reason)) { echo json_encode(['code'=>0, 'msg'=>'请填写原因']); exit; }

    $stmt = $db->prepare("INSERT INTO user_reports (user_id, target_uid, reason, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->bind_param("iis", $uid, $target_id, $reason);
    
    if ($stmt->execute()) echo json_encode(['code'=>1, 'msg'=>'投诉已提交']);
    else echo json_encode(['code'=>0, 'msg'=>'提交失败']);
    exit;
}

// 2.8 批量删除帖子
if ($act == 'batch_delete_posts') {
    $ids_str = $_POST['ids'] ?? '';
    if (empty($ids_str)) { echo json_encode(['code'=>0, 'msg'=>'未选择视频']); exit; }

    $ids_arr = explode(',', $ids_str);
    $safe_ids = array_map('intval', $ids_arr);
    $ids_clean = implode(',', $safe_ids);

    $sql = "DELETE FROM user_posts WHERE id IN ($ids_clean) AND user_id = $uid";
    if ($db->query($sql)) {
        $db->query("DELETE FROM comments WHERE video_id IN ($ids_clean)"); 
        $db->query("DELETE FROM video_likes WHERE video_id IN ($ids_clean)");
        
        $ids_quoted = []; 
        foreach($safe_ids as $id) $ids_quoted[] = "'u_$id'"; 
        $ids_v = implode(',', $ids_quoted);
        if(!empty($ids_v)) {
            $db->query("DELETE FROM videos WHERE resource_id IN ($ids_v) AND resource_site='user_upload'");
        }
        
        echo json_encode(['code'=>1, 'msg'=>'删除成功']);
    } else {
        echo json_encode(['code'=>0, 'msg'=>'删除失败']);
    }
    exit;
}

// 2.9 通知管理
if ($act === 'read_all_notify') {
    $db->query("UPDATE notifications SET is_read=1 WHERE user_id=$uid");
    echo json_encode(['code'=>1]); exit;
}
if ($act === 'delete_notify') {
    $nid = intval($_POST['nid'] ?? 0);
    $db->query("DELETE FROM notifications WHERE id=$nid AND user_id=$uid");
    echo json_encode(['code'=>1, 'msg'=>'已删除']); exit;
}
if ($act === 'clear_notifies') {
    $db->query("DELETE FROM notifications WHERE user_id=$uid");
    echo json_encode(['code'=>1, 'msg'=>'通知已清空']); exit;
}

// 2.10 删除评论 (新功能)
if ($act === 'delete_comment') {
    $cid = intval($_POST['cid']);
    if ($cid <= 0) { echo json_encode(['code'=>0, 'msg'=>'参数错误']); exit; }

    // 查询评论信息
    $c_res = $db->query("SELECT id, user_id, video_id, parent_id FROM comments WHERE id=$cid");
    if (!$c_res || $c_res->num_rows == 0) { echo json_encode(['code'=>0, 'msg'=>'评论不存在']); exit; }
    $comment = $c_res->fetch_assoc();

    // 查询帖子作者
    $post_res = $db->query("SELECT user_id FROM user_posts WHERE id={$comment['video_id']}");
    $post_author_id = ($post_res && $post_res->num_rows > 0) ? $post_res->fetch_assoc()['user_id'] : 0;

    // 权限验证：我是评论作者 OR 我是帖子作者
    if ($uid == $comment['user_id'] || $uid == $post_author_id) {
        // 删除评论
        $db->query("DELETE FROM comments WHERE id=$cid");
        // 如果是主评论，连带删除子评论
        if ($comment['parent_id'] == 0) {
            $db->query("DELETE FROM comments WHERE parent_id=$cid");
        }
        // 更新统计
        try {
            $db->query("UPDATE user_posts SET comments_count = GREATEST(comments_count - 1, 0) WHERE id={$comment['video_id']}");
        } catch (Exception $e) {
            $db->query("ALTER TABLE user_posts ADD COLUMN comments_count INT DEFAULT 0");
            $db->query("UPDATE user_posts SET comments_count = GREATEST(comments_count - 1, 0) WHERE id={$comment['video_id']}");
        }
        echo json_encode(['code'=>1, 'msg'=>'删除成功']);
    } else {
        echo json_encode(['code'=>0, 'msg'=>'无权删除']);
    }
    exit;
}

// 2.11 获取最新评论 (实时同步用)
if ($act === 'get_new_comments') {
    $vid = intval($_POST['vid']);
    $last_id = intval($_POST['last_id']);
    
    if ($vid <= 0) { echo json_encode(['code'=>0]); exit; }

    $sql = "SELECT c.*, u.username, u.avatar, r.username as reply_name 
            FROM comments c 
            LEFT JOIN users u ON c.user_id = u.id 
            LEFT JOIN users r ON c.reply_to_uid = r.id
            WHERE c.video_id = $vid AND c.id > $last_id 
            ORDER BY c.id ASC";
    
    $res = $db->query($sql);
    $data = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $row['created_at'] = date('m-d H:i', strtotime($row['created_at'])); // 格式化时间
            $data[] = $row;
        }
    }
    echo json_encode(['code'=>1, 'data'=>$data]);
    exit;
}
?>