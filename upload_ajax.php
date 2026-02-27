<?php
// upload_ajax.php - V360.17 (修复：强制开启审核机制，默认状态设为0)
ini_set('display_errors', 0); // 生产环境关闭错误显示，依靠JSON返回
header('Content-Type: application/json; charset=utf-8');

session_start();
require_once 'load_config.php'; 

// 1. 检查登录
if (!isset($_SESSION['uid'])) {
    echo json_encode(['code' => 0, 'msg' => '错误：用户未登录']);
    exit;
}

$user_id = $_SESSION['uid'];
$content = isset($_POST['content']) ? trim($_POST['content']) : '';
$visibility = isset($_POST['visibility']) ? intval($_POST['visibility']) : 1;

// 2. 检查上传目录
$upload_dir = 'uploads/' . date('Ym') . '/'; 
if (!file_exists($upload_dir)) {
    if (!mkdir($upload_dir, 0777, true)) {
        echo json_encode(['code' => 0, 'msg' => '错误：无法创建上传目录']);
        exit;
    }
}

// 3. 处理文件
$type = 'text';
$cover_url = '';
$video_url = '';

// 整理 $_FILES 数组 (兼容单文件和多文件上传)
$files = [];
if (isset($_FILES['video_file'])) {
    $f = $_FILES['video_file'];
    if (is_array($f['name'])) {
        // 多文件格式
        $count = count($f['name']);
        for ($i = 0; $i < $count; $i++) {
            if ($f['error'][$i] === UPLOAD_ERR_OK) {
                $files[] = [
                    'name' => $f['name'][$i],
                    'tmp_name' => $f['tmp_name'][$i],
                    'error' => $f['error'][$i]
                ];
            }
        }
    } elseif ($f['error'] === UPLOAD_ERR_OK) {
        // 单文件格式
        $files[] = $f;
    }
}

// 开始分类处理文件
$img_paths = [];
$vid_paths = [];

foreach ($files as $file) {
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $new_name = uniqid() . '_' . mt_rand(100,999) . '.' . $ext;
    $target_path = $upload_dir . $new_name;

    // 验证格式
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            $img_paths[] = $target_path;
        }
    } elseif (in_array($ext, ['mp4', 'mov', 'webm'])) {
        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            $vid_paths[] = $target_path;
        }
    }
}

// 4. 逻辑校验与类型赋值
$img_count = count($img_paths);
$vid_count = count($vid_paths);

if ($vid_count > 1) {
    echo json_encode(['code' => 0, 'msg' => '错误：一次只能上传 1 个视频']);
    exit;
}
if ($img_count > 9) {
    echo json_encode(['code' => 0, 'msg' => '错误：最多只能上传 9 张图片']);
    exit;
}
if ($vid_count > 0 && $img_count > 0) {
    echo json_encode(['code' => 0, 'msg' => '错误：不能同时上传视频和图片']);
    exit;
}

// 确定最终类型和数据库字段
if ($vid_count == 1) {
    // === 视频模式 ===
    $type = 'video';
    $video_url = $vid_paths[0];
    $cover_url = 'assets/img/video_default.png'; // 默认视频封面
} elseif ($img_count > 0) {
    // === 图片模式 (支持多图) ===
    $type = 'image';
    // 关键：将多个图片路径用逗号连接
    $cover_url = implode(',', $img_paths); 
    $video_url = '';
} else {
    // === 纯文字模式 ===
    $type = 'text';
    if (empty($content)) {
        echo json_encode(['code' => 0, 'msg' => '错误：内容不能为空']);
        exit;
    }
}

// 5. 写入数据库 (★ 核心修改 ★)
// 预检
$check = $db->query("SHOW COLUMNS FROM user_posts LIKE 'type'");
if($check->num_rows == 0) {
    echo json_encode(['code' => 0, 'msg' => '数据库错误：表结构缺少 type 字段']);
    exit;
}

// ★★★ 修改点：status 设为 0 (待审核) ★★★
$sql = "INSERT INTO user_posts (user_id, content, cover_url, video_url, type, visibility, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, NOW())";
$stmt = $db->prepare($sql);

if (!$stmt) {
    echo json_encode(['code' => 0, 'msg' => '系统错误：SQL预处理失败']);
    exit;
}

$stmt->bind_param("isssss", $user_id, $content, $cover_url, $video_url, $type, $visibility);

if ($stmt->execute()) {
    // ★★★ 修改点：提示用户等待审核 ★★★
    echo json_encode(['code' => 1, 'msg' => '发布成功，请等待管理员审核！']);
} else {
    echo json_encode(['code' => 0, 'msg' => '发布失败，请重试']);
}
?>