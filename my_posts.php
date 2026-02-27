<?php
// my_posts.php - 我的发布 (相册宫格模式)
session_start();
require_once 'load_config.php';

// 1. 强制登录检查
if (!isset($_SESSION['uid'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['uid'];

// 2. 查询我发布的所有内容 (按时间倒序)
$sql = "SELECT * FROM user_posts WHERE user_id = $user_id AND status = 1 ORDER BY id DESC";
$result = $db->query($sql);
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>我发布的 - 个人中心</title>
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* ==== 保持与全站一致的炫酷背景 ==== */
        body { 
            background: linear-gradient(-45deg, #0f0c29, #302b63, #24243e, #000000); 
            background-size: 400% 400%; 
            animation: gradientBG 15s ease infinite; 
            color: #eee; 
            font-family: "Roboto", sans-serif;
            padding-top: 60px;
            min-height: 100vh;
        }
        @keyframes gradientBG { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }

        /* 顶部导航 */
        .navbar-custom {
            background: rgba(20, 20, 30, 0.9);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        /* ==== 宫格卡片样式 ==== */
        .grid-item {
            position: relative;
            display: block;
            width: 100%;
            padding-bottom: 100%; /* 强制 1:1 正方形 */
            border-radius: 8px;
            overflow: hidden;
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.1);
            transition: transform 0.2s, border-color 0.2s;
            cursor: pointer;
        }
        .grid-item:hover {
            transform: scale(1.02);
            border-color: #ff00cc;
            z-index: 10;
        }

        /* 内部内容绝对定位 */
        .grid-content {
            position: absolute; top: 0; left: 0; right: 0; bottom: 0;
            display: flex; align-items: center; justify-content: center;
        }

        /* 图片/视频封面 */
        .grid-img {
            width: 100%; height: 100%; object-fit: cover;
        }

        /* 纯文字预览背景 */
        .text-only-bg {
            width: 100%; height: 100%;
            background: linear-gradient(135deg, #333399, #ff00cc);
            padding: 10px;
            display: flex; align-items: center; justify-content: center;
            text-align: center;
            font-size: 14px; color: #fff;
            line-height: 1.4;
            overflow: hidden;
        }

        /* 右上角类型角标 */
        .type-badge {
            position: absolute; top: 5px; right: 5px;
            background: rgba(0,0,0,0.6);
            color: #fff; font-size: 12px;
            padding: 2px 6px; border-radius: 4px;
            backdrop-filter: blur(2px);
        }

        /* 播放图标 (仅视频显示) */
        .play-icon-overlay {
            position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%);
            font-size: 30px; color: rgba(255,255,255,0.9);
            text-shadow: 0 2px 5px rgba(0,0,0,0.5);
        }

        /* 底部简述栏 (可选) */
        .grid-footer {
            position: absolute; bottom: 0; left: 0; right: 0;
            background: linear-gradient(to top, rgba(0,0,0,0.8), transparent);
            padding: 20px 5px 5px 5px;
            color: #fff; font-size: 12px;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-custom fixed-top px-3">
        <div class="d-flex align-items-center w-100">
            <a href="user.php" class="text-white me-3 fs-4"><i class="bi bi-arrow-left"></i></a>
            <div class="fw-bold fs-5 text-white flex-grow-1">我发布的</div>
            <div class="text-white-50 fs-6"><?php echo $result->num_rows; ?> 篇</div>
        </div>
    </nav>

    <div class="container mt-3 pb-5">
        <div class="row g-2">
            
            <?php if($result->num_rows > 0): ?>
                <?php while($row = $result->fetch_assoc()): ?>
                <?php 
                    // 1. 获取基本信息
                    $type = isset($row['type']) ? $row['type'] : 'text';
                    $content = $row['content'];
                    $cover = $row['cover_url'];
                    
                    // 2. 决定跳转链接 (核心逻辑)
                    if ($type == 'video') {
                        $link = "detail.php?id=" . $row['id'] . "&type=community";
                        $icon_class = "bi-camera-reels-fill"; // 视频图标
                    } else {
                        $link = "tweet_detail.php?id=" . $row['id'];
                        $icon_class = ($type == 'image') ? "bi-image-fill" : "bi-card-text"; // 图文或文字图标
                    }
                ?>

                <div class="col-4 col-md-3 col-lg-2">
                    <div class="grid-item" onclick="location.href='<?php echo $link; ?>'">
                        <div class="grid-content">
                            
                            <?php if ($type == 'video'): ?>
                                <?php if($cover): ?>
                                    <img src="<?php echo $cover; ?>" class="grid-img">
                                <?php else: ?>
                                    <div class="text-only-bg" style="background:#000;"></div>
                                <?php endif; ?>
                                <div class="play-icon-overlay"><i class="bi bi-play-circle"></i></div>
                            
                            <?php elseif ($type == 'image'): ?>
                                <img src="<?php echo $cover; ?>" class="grid-img">
                            
                            <?php else: ?>
                                <div class="text-only-bg">
                                    <?php echo mb_substr(strip_tags($content), 0, 10); ?>...
                                </div>
                            <?php endif; ?>

                        </div>
                        
                        <div class="type-badge"><i class="bi <?php echo $icon_class; ?>"></i></div>

                        <?php if($content && $type != 'text'): ?>
                        <div class="grid-footer">
                            <?php echo mb_substr(strip_tags($content), 0, 8); ?>
                        </div>
                        <?php endif; ?>

                    </div>
                </div>

                <?php endwhile; ?>
            <?php else: ?>
                
                <div class="col-12 text-center py-5 mt-5">
                    <div class="text-white-50 mb-3" style="font-size: 50px;"><i class="bi bi-inbox"></i></div>
                    <h5 class="text-white">暂无发布内容</h5>
                    <p class="text-white-50 small">去社区发一条动态吧！</p>
                    <a href="community.php" class="btn btn-primary rounded-pill px-4 mt-2">去发布</a>
                </div>

            <?php endif; ?>

        </div>
    </div>

</body>
</html>