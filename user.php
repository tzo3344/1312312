<?php
// user.php - V360.9 (UI 终极修复版：宽屏布局 + 移动端双列适配)
session_start();
require_once 'load_config.php';

// 1. 退出逻辑
if (isset($_GET['action']) && $_GET['action'] == 'logout') {
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit;
}

// 2. 登录检查
if (!isset($_SESSION['uid'])) { header("Location: login.php"); exit; }
$uid = $_SESSION['uid'];

// 3. 刷新用户资料
$curr_user = $db->query("SELECT * FROM users WHERE id = $uid")->fetch_assoc();
if (!$curr_user) { session_destroy(); header("Location: login.php"); exit; }

$_SESSION['uname'] = $curr_user['username'];
$_SESSION['uavatar'] = $curr_user['avatar'];
$_SESSION['is_vip'] = $curr_user['is_vip'];

$uname = $curr_user['username'];
$uavatar = $curr_user['avatar'];
$ubio = $curr_user['bio'] ?: '这个人很懒，什么都没写~';
$ubanner = $curr_user['banner'] ?: "assets/img/default-banner.jpg";

// 隐私设置
$p_fans = isset($curr_user['privacy_fans']) ? $curr_user['privacy_fans'] : 0;
$p_follows = isset($curr_user['privacy_follows']) ? $curr_user['privacy_follows'] : 0;

// 4. 数据查询
// 我的作品
$my_posts = $db->query("SELECT * FROM user_posts WHERE user_id = $uid ORDER BY id DESC");
$post_count = $my_posts ? $my_posts->num_rows : 0;

// 我喜欢的
$my_likes = $db->query("SELECT v.*, t.type_name FROM video_likes l LEFT JOIN videos v ON l.video_id = v.id LEFT JOIN my_types t ON v.type_id=t.type_id WHERE l.user_id = $uid ORDER BY l.created_at DESC LIMIT 50");

// 通知
$unread_res = $db->query("SELECT COUNT(*) as c FROM notifications WHERE user_id=$uid AND is_read=0");
$unread_count = ($unread_res) ? $unread_res->fetch_assoc()['c'] : 0;
$notices = $db->query("SELECT * FROM notifications WHERE user_id=$uid ORDER BY created_at DESC LIMIT 50");

// 私信
$messages = $db->query("SELECT m.*, u.username, u.avatar FROM private_messages m LEFT JOIN users u ON m.sender_id = u.id WHERE m.receiver_id = $uid ORDER BY m.created_at DESC LIMIT 50");

// 关注/粉丝
$follows_res = $db->query("SELECT u.id, u.username, u.avatar FROM user_follows f LEFT JOIN users u ON f.following_id = u.id WHERE f.follower_id = $uid");
$fans_res = $db->query("SELECT u.id, u.username, u.avatar FROM user_follows f LEFT JOIN users u ON f.follower_id = u.id WHERE f.following_id = $uid");

$follow_count = ($follows_res) ? $follows_res->num_rows : 0;
$fans_count = ($fans_res) ? $fans_res->num_rows : 0;
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>个人中心 - <?php echo htmlspecialchars($uname); ?></title>
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/cropperjs/1.5.13/cropper.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <style>
        :root { --primary-color: #d900ff; --bg-color: #0f0f13; }
        
        body { 
            background: linear-gradient(-45deg, #0f0c29, #302b63, #24243e, #000000); 
            background-size: 400% 400%; animation: gradientBG 15s ease infinite; 
            color: #eee; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
            padding-top: 60px; min-height: 100vh; padding-bottom: 60px;
        }
        @keyframes gradientBG { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
        
        a { text-decoration: none; color: inherit; transition: 0.3s; }

        /* 顶部导航 */
        .navbar-custom { position: fixed; top: 0; width: 100%; z-index: 100; transition: 0.3s; background: linear-gradient(to bottom, rgba(0,0,0,0.8), transparent); }
        .navbar-custom.scrolled { background: rgba(15, 15, 19, 0.95); backdrop-filter: blur(10px); border-bottom: 1px solid rgba(255,255,255,0.1); }

        /* 个人资料头部 */
        .profile-header { position: relative; margin-bottom: 20px; }
        .profile-cover { 
            height: 320px; background-size: cover; background-position: center; position: relative; 
            mask-image: linear-gradient(to bottom, black 60%, transparent 100%);
            -webkit-mask-image: linear-gradient(to bottom, black 60%, transparent 100%);
            cursor: pointer;
        }
        .profile-cover:hover::after { 
            content: '📷 更换封面'; position: absolute; top:0; left:0; width:100%; height:100%; 
            background: rgba(0,0,0,0.4); color: #fff; display: flex; align-items: center; justify-content: center; 
            font-size: 16px; font-weight: bold; backdrop-filter: blur(2px);
        }

        .profile-info-card { 
            margin-top: -100px; padding: 0 20px; text-align: center; position: relative; z-index: 2; 
        }
        .avatar-box { position: relative; display: inline-block; margin-bottom: 15px; cursor: pointer; }
        .profile-avatar { 
            width: 120px; height: 120px; border-radius: 50%; object-fit: cover; 
            border: 4px solid var(--bg-color); background: #222; 
            box-shadow: 0 5px 20px rgba(0,0,0,0.4);
        }
        .avatar-overlay { 
            position: absolute; top: 0; left: 0; width: 100%; height: 100%; border-radius: 50%; 
            background: rgba(0,0,0,0.5); display: none; align-items: center; justify-content: center; 
            color: #fff; font-size: 24px; backdrop-filter: blur(2px);
        }
        .avatar-box:hover .avatar-overlay { display: flex; }

        .profile-name { font-size: 26px; font-weight: 800; color: #fff; display: flex; align-items: center; justify-content: center; gap: 8px; margin-bottom: 5px; }
        .profile-bio { color: #aaa; font-size: 14px; margin: 0 auto 20px; max-width: 600px; line-height: 1.6; }
        
        /* 数据统计 */
        .stats-row { display: flex; justify-content: center; gap: 40px; margin-bottom: 25px; }
        .stat-item { text-align: center; cursor: pointer; transition: 0.2s; }
        .stat-item:hover { opacity: 0.8; transform: scale(1.05); }
        .stat-num { font-size: 20px; font-weight: 700; color: #fff; display: block; }
        .stat-label { font-size: 13px; color: #888; }

        /* 操作按钮 */
        .action-bar { display: flex; justify-content: center; gap: 15px; margin-bottom: 40px; flex-wrap: wrap; }
        .btn-action { 
            border-radius: 50px; padding: 10px 30px; font-size: 15px; font-weight: 600; border: none; 
            transition: all 0.2s; display: flex; align-items: center; gap: 8px; text-decoration: none; cursor: pointer;
        }
        .btn-primary-glass { background: linear-gradient(135deg, #d900ff, #6600ff); color: #fff; box-shadow: 0 4px 15px rgba(102, 0, 255, 0.4); }
        .btn-primary-glass:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(102, 0, 255, 0.6); color: #fff; }
        .btn-glass { background: rgba(255,255,255,0.1); color: #fff; border: 1px solid rgba(255,255,255,0.1); }
        .btn-glass:hover { background: rgba(255,255,255,0.2); transform: translateY(-2px); color: #fff; }
        
        /* 内容区域 - 宽屏布局 */
        .content-area { max-width: 1400px; margin: 0 auto; padding: 0 20px; }
        
        .nav-tabs-custom { 
            border-bottom: 1px solid rgba(255,255,255,0.1); margin-bottom: 30px; 
            display: flex; justify-content: center; gap: 30px;
        }
        .tab-item { 
            padding: 12px 20px; color: #888; font-weight: 500; cursor: pointer; position: relative; 
            transition: 0.3s; font-size: 16px; background: none; border: none;
        }
        .tab-item.active { color: #fff; font-weight: bold; }
        .tab-item.active::after { 
            content: ''; position: absolute; bottom: -1px; left: 50%; transform: translateX(-50%); 
            width: 30px; height: 3px; background: var(--primary-color); border-radius: 3px; 
        }

        /* 瀑布流/网格布局 - 响应式优化 */
        .works-grid { 
            display: grid; 
            /* PC端：最小220px，自动填充 */
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); 
            gap: 20px; 
        }
        
        .work-card { 
            position: relative; border-radius: 12px; overflow: hidden; background: #1a1a1a; 
            aspect-ratio: 16/9; /* 统一为视频比例，更整齐 */
            cursor: pointer; transition: transform 0.2s; border: 1px solid rgba(255,255,255,0.05);
        }
        .work-card:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0,0,0,0.3); border-color: rgba(255,255,255,0.2); }
        .work-cover { width: 100%; height: 100%; object-fit: cover; }
        .work-info { 
            position: absolute; bottom: 0; left: 0; width: 100%; 
            background: linear-gradient(to top, rgba(0,0,0,0.9), transparent); 
            padding: 40px 15px 15px; color: #fff;
        }
        .work-title { font-size: 14px; margin-bottom: 6px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.4; text-shadow: 0 1px 2px rgba(0,0,0,0.8); }
        .work-stats { font-size: 12px; color: rgba(255,255,255,0.8); display: flex; align-items: center; justify-content: space-between; }
        .type-tag { position: absolute; top: 10px; right: 10px; background: rgba(0,0,0,0.6); backdrop-filter: blur(4px); color: #fff; font-size: 11px; padding: 3px 8px; border-radius: 4px; }

        /* 通知列表样式 */
        .list-item { display: flex; gap: 15px; padding: 20px; border-radius: 12px; background: rgba(255,255,255,0.03); margin-bottom: 15px; border: 1px solid rgba(255,255,255,0.05); align-items: center; transition: 0.2s; position: relative; cursor: pointer; }
        .list-item:hover { background: rgba(255,255,255,0.08); }
        .list-item.read { opacity: 0.6; }
        .list-content { flex: 1; min-width: 0; }
        .list-title { font-weight: bold; margin-bottom: 5px; color: #fff; font-size: 15px; }
        .list-desc { font-size: 14px; color: #aaa; max-height: 40px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .unread-dot { display: inline-block; width: 8px; height: 8px; background: #ff4d4f; border-radius: 50%; margin-left: 5px; }
        .btn-del-notice { position: absolute; top: 20px; right: 20px; color: #666; z-index: 10; cursor: pointer; }
        .btn-del-notice:hover { color: #ff4d4f; }

        /* 用户列表 */
        .user-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 20px; }
        .user-card { background: rgba(255,255,255,0.05); border-radius: 12px; padding: 20px; text-align: center; border: 1px solid rgba(255,255,255,0.05); transition: 0.3s; display: block; }
        .user-card:hover { background: rgba(255,255,255,0.1); transform: translateY(-3px); }
        .user-card img { width: 70px; height: 70px; border-radius: 50%; object-fit: cover; margin-bottom: 10px; border: 2px solid rgba(255,255,255,0.1); }
        .user-card .name { font-size: 14px; color: #fff; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-weight: bold; }

        /* Upload Area */
        .upload-area { border: 2px dashed rgba(255,255,255,0.2); border-radius: 16px; padding: 40px 20px; text-align: center; cursor: pointer; transition: 0.3s; background: rgba(0,0,0,0.2); position: relative; overflow: hidden; }
        .upload-area:hover { border-color: var(--primary-color); background: rgba(255,255,255,0.05); }

        /* Modal & Toast */
        .toast-container { z-index: 11000; }
        .modal-content { background: #1e1e2d; color: #fff; border: 1px solid rgba(255,255,255,0.1); border-radius: 16px; }
        .form-control { background: #0f0f13; border: 1px solid #333; color: #fff; padding: 12px; }
        .form-control:focus { background: #1a1a20; border-color: var(--primary-color); color: #fff; box-shadow: none; }

        /* 移动端适配 */
        @media (max-width: 768px) {
            .profile-cover { height: 200px; }
            .profile-avatar { width: 90px; height: 90px; }
            .profile-info-card { margin-top: -60px; }
            
            /* 移动端强制双列，间距缩小 */
            .works-grid { 
                grid-template-columns: repeat(2, 1fr); 
                gap: 10px; 
            }
            .work-card { aspect-ratio: 16/10; } /* 稍微高一点 */
            
            .user-grid { grid-template-columns: repeat(3, 1fr); gap: 10px; }
            .nav-tabs-custom { justify-content: flex-start; padding-bottom: 5px; overflow-x: auto; white-space: nowrap; gap: 15px; }
            .content-area { padding: 0 10px; }
            .stats-row { gap: 25px; }
            .action-bar { gap: 10px; }
            .btn-action { padding: 8px 20px; font-size: 13px; }
        }
    </style>
</head>
<body>

    <div class="toast-container position-fixed top-0 start-50 translate-middle-x p-3">
        <div id="liveToast" class="toast align-items-center text-white border-0" role="alert">
            <div class="d-flex"><div class="toast-body" id="toastMsg"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>
        </div>
    </div>

    <nav class="navbar navbar-custom" id="navbar">
        <div class="container-fluid px-3">
            <a href="index.php" class="text-white fs-4"><i class="bi bi-arrow-left"></i></a>
            <div class="d-flex align-items-center gap-2">
                <a href="community.php" class="btn btn-sm btn-glass rounded-pill px-3"><i class="bi bi-people"></i> 社区</a>
                <a href="?action=logout" class="btn btn-sm btn-glass text-danger rounded-pill px-3"><i class="bi bi-power"></i> 退出</a>
            </div>
        </div>
    </nav>

    <!-- 个人资料头 -->
    <div class="profile-header">
        <div class="profile-cover" style="background-image: url('<?php echo $ubanner; ?>');" onclick="startCrop('banner')"></div>
        
        <div class="profile-info-card animate__animated animate__fadeInUp">
            <div class="avatar-box" onclick="startCrop('avatar')">
                <img src="<?php echo $uavatar; ?>" class="profile-avatar">
                <div class="avatar-overlay"><i class="bi bi-camera"></i></div>
            </div>
            <div class="profile-name">
                <?php echo htmlspecialchars($uname); ?>
                <?php if(isset($_SESSION['is_vip']) && $_SESSION['is_vip']): ?><i class="bi bi-patch-check-fill text-warning ms-1" style="font-size:18px;"></i><?php endif; ?>
            </div>
            <div class="profile-bio"><?php echo htmlspecialchars($ubio); ?></div>
            
            <div class="stats-row">
                <div class="stat-item" onclick="switchTab('follows')">
                    <span class="stat-num"><?php echo $follow_count; ?></span><span class="stat-label">关注</span>
                </div>
                <div class="stat-item" onclick="switchTab('fans')">
                    <span class="stat-num"><?php echo $fans_count; ?></span><span class="stat-label">粉丝</span>
                </div>
                <div class="stat-item" onclick="switchTab('videos')">
                    <span class="stat-num"><?php echo $post_count; ?></span><span class="stat-label">作品</span>
                </div>
            </div>

            <div class="action-bar">
                <button class="btn-action btn-primary-glass" onclick="new bootstrap.Modal(document.getElementById('uploadModal')).show()"><i class="bi bi-plus-lg"></i> 上传作品</button>
                <button class="btn-action btn-glass" onclick="new bootstrap.Modal(document.getElementById('settingModal')).show()"><i class="bi bi-gear-fill"></i> 编辑资料</button>
                <button class="btn-action btn-glass" onclick="readAll(); switchTab('community')"><i class="bi bi-bell"></i> <?php if($unread_count>0) echo "<span class='badge bg-danger rounded-pill ms-1'>$unread_count</span>"; ?></button>
            </div>
        </div>
    </div>

    <!-- 内容区域 -->
    <div class="content-area">
        <div class="nav-tabs-custom" id="myTab" role="tablist">
            <button class="tab-item active" data-bs-toggle="tab" data-bs-target="#videos">作品</button>
            <button class="tab-item" data-bs-toggle="tab" data-bs-target="#likes">喜欢</button>
            <button class="tab-item" data-bs-toggle="tab" data-bs-target="#follows">关注</button>
            <button class="tab-item" data-bs-toggle="tab" data-bs-target="#fans">粉丝</button>
            <button class="tab-item" data-bs-toggle="tab" data-bs-target="#community">通知</button>
            <button class="tab-item" data-bs-toggle="tab" data-bs-target="#messages">私信</button>
        </div>

        <div class="tab-content">
            
            <div class="tab-pane fade show active" id="videos">
                <div class="works-grid animate__animated animate__fadeIn">
                    <?php if($my_posts && $post_count > 0): ?>
                        <?php while($row = $my_posts->fetch_assoc()): ?>
                        <?php 
                            $type = isset($row['type']) ? $row['type'] : 'video';
                            $cover_url = isset($row['cover_url']) ? $row['cover_url'] : '';
                            $is_video = ($type == 'video');

                            // 跳转逻辑
                            if ($is_video) {
                                $target_url = "detail.php?id=" . $row['id'] . "&type=community";
                                $icon = '<i class="bi bi-play-fill"></i>';
                            } else {
                                $target_url = "tweet_detail.php?id=" . $row['id'];
                                $icon = '<i class="bi bi-image"></i>';
                            }
                            
                            // 处理多图封面
                            if ($type == 'image' && strpos($cover_url, ',') !== false) {
                                $cover_url = explode(',', $cover_url)[0];
                            }
                        ?>
                        <div class="work-card" onclick="location.href='<?php echo $target_url; ?>'">
                            <?php if($cover_url): ?>
                                <img src="<?php echo $cover_url; ?>" class="work-cover" loading="lazy">
                            <?php else: ?>
                                <div class="work-cover d-flex align-items-center justify-content-center bg-dark text-muted p-3 text-center" style="font-size:12px;">
                                    <?php echo mb_substr(strip_tags($row['content']), 0, 30); ?>
                                </div>
                            <?php endif; ?>
                            
                            <div class="type-tag"><?php echo $icon; ?></div>
                            
                            <div class="work-info">
                                <div class="work-title">
                                    <?php if($row['status'] == 0): ?><span class="badge bg-warning text-dark me-1" style="font-size:10px">审核中</span><?php endif; ?>
                                    <?php if($row['status'] == 2): ?><span class="badge bg-danger me-1" style="font-size:10px">驳回</span><?php endif; ?>
                                    <?php echo htmlspecialchars(mb_substr(strip_tags($row['content']), 0, 40)); ?>
                                </div>
                                <div class="work-stats justify-content-between">
                                    <span><i class="bi bi-heart-fill text-danger"></i> <?php echo $row['likes']; ?></span>
                                    <span class="text-danger" onclick="deleteSingle(event, <?php echo $row['id']; ?>)"><i class="bi bi-trash"></i></span>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="col-12 text-center py-5 text-muted w-100" style="grid-column: 1 / -1;">
                            <i class="bi bi-inbox display-4 d-block mb-3 opacity-50"></i>
                            暂无发布内容
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="tab-pane fade" id="likes">
                <div class="works-grid animate__animated animate__fadeIn">
                    <?php if($my_likes && $my_likes->num_rows > 0): ?>
                        <?php while($row = $my_likes->fetch_assoc()): ?>
                        <div class="work-card" onclick="location.href='detail.php?id=<?php echo $row['id']; ?>'">
                            <img src="<?php echo $row['vod_pic']; ?>" class="work-cover" loading="lazy">
                            <div class="type-tag"><i class="bi bi-play-fill"></i></div>
                            <div class="work-info">
                                <div class="work-title"><?php echo htmlspecialchars($row['vod_name'] ?? ''); ?></div>
                                <div class="work-stats"><span><?php echo htmlspecialchars($row['type_name'] ?? ''); ?></span></div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="col-12 text-center py-5 text-muted w-100" style="grid-column: 1 / -1;">暂无喜欢的内容</div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="tab-pane fade" id="follows"><div class="user-grid animate__animated animate__fadeIn"><?php if($follows_res && $follows_res->num_rows>0) while($row = $follows_res->fetch_assoc()): ?><a href="profile.php?u=<?php echo $row['id']; ?>" class="user-card text-decoration-none"><img src="<?php echo $row['avatar']; ?>"><div class="name"><?php echo htmlspecialchars($row['username'] ?? ''); ?></div></a><?php endwhile; ?></div></div>
            <div class="tab-pane fade" id="fans"><div class="user-grid animate__animated animate__fadeIn"><?php if($fans_res && $fans_res->num_rows>0) while($row = $fans_res->fetch_assoc()): ?><a href="profile.php?u=<?php echo $row['id']; ?>" class="user-card text-decoration-none"><img src="<?php echo $row['avatar']; ?>"><div class="name"><?php echo htmlspecialchars($row['username'] ?? ''); ?></div></a><?php endwhile; ?></div></div>
            
            <div class="tab-pane fade" id="community">
                <div style="max-width: 800px; margin: 0 auto;">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="text-white mb-0">我的通知</h6>
                        <button class="btn btn-sm btn-outline-danger rounded-pill" onclick="clearAllNotifies()">清空全部</button>
                    </div>
                    <?php if($notices && $notices->num_rows>0) while($row = $notices->fetch_assoc()): ?>
                        <div class="list-item <?php echo $row['is_read']?'read':''; ?> animate__animated animate__fadeInUp" id="notify-<?php echo $row['id']; ?>" onclick="toggleNotify(this)">
                            <div class="fs-3 text-primary"><i class="bi bi-bell-fill"></i></div>
                            <div class="list-content">
                                <div class="list-title">
                                    系统通知 
                                    <?php if($row['is_read']==0) echo '<span class="unread-dot"></span>'; ?>
                                </div>
                                <div class="list-desc"><?php echo htmlspecialchars($row['content'] ?? ''); ?></div>
                                <div class="small text-muted mt-1"><?php echo $row['created_at']; ?></div>
                            </div>
                            <i class="bi bi-x-lg btn-del-notice" onclick="event.stopPropagation(); delNotify(<?php echo $row['id']; ?>)"></i>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
            
            <div class="tab-pane fade" id="messages"><div style="max-width: 800px; margin: 0 auto;"><?php if($messages && $messages->num_rows>0) while($row = $messages->fetch_assoc()): ?><div class="list-item animate__animated animate__fadeInUp"><img src="<?php echo $row['avatar']; ?>" style="width:50px;height:50px;border-radius:50%;"><div class="list-content"><div class="list-title"><?php echo htmlspecialchars($row['username'] ?? ''); ?></div><div class="list-desc text-white-50"><?php echo htmlspecialchars($row['content'] ?? ''); ?></div></div></div><?php endwhile; ?></div></div>
        </div>
    </div>

    <!-- 弹窗：编辑资料 -->
    <div class="modal fade" id="settingModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-secondary"><h5 class="modal-title">编辑资料</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <form id="profileForm">
                        <div class="mb-3"><label class="form-label">昵称</label><input type="text" name="username" class="form-control" value="<?php echo htmlspecialchars($uname); ?>" required></div>
                        <div class="mb-3"><label class="form-label">个性签名</label><textarea name="bio" class="form-control" rows="2"><?php echo htmlspecialchars($ubio); ?></textarea></div>
                        <div class="mb-3"><label class="form-label">修改密码</label><input type="password" name="new_password" class="form-control" placeholder="不改留空"></div>
                        <hr class="border-secondary my-4">
                        <div class="mb-3 form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="privacy_fans" id="pFans" <?php echo $p_fans?'checked':''; ?>>
                            <label class="form-check-label" for="pFans">隐藏我的粉丝列表</label>
                        </div>
                        <div class="mb-3 form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="privacy_follows" id="pFollows" <?php echo $p_follows?'checked':''; ?>>
                            <label class="form-check-label" for="pFollows">隐藏我的关注列表</label>
                        </div>
                        <input type="hidden" name="avatar_data" id="avatarData">
                        <input type="hidden" name="banner_data" id="bannerData">
                        <button type="submit" class="btn btn-primary w-100 mt-3">保存修改</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- 弹窗：上传作品 -->
    <div class="modal fade" id="uploadModal" tabindex="-1" data-bs-backdrop="static"><div class="modal-dialog modal-dialog-centered"><div class="modal-content bg-dark border-secondary text-white"><div class="modal-header border-secondary"><h5 class="modal-title">发布作品</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="abortUpload()"></button></div><div class="modal-body"><form id="uploadForm"><div class="mb-3"><textarea name="content" class="form-control" rows="3" placeholder="写点什么..." required></textarea></div><div class="upload-area mb-3" onclick="document.getElementById('fileInputReal').click()"><div class="upload-icon"><i class="bi bi-cloud-arrow-up-fill fs-1 text-secondary"></i></div><div class="mt-2 text-muted">点击上传 (图片/视频)</div><input type="file" id="fileInputReal" name="video_file" style="display:none" accept="image/*,video/mp4" onchange="document.getElementById('fn').innerText=this.files[0].name"><div id="fn" class="small text-info mt-2"></div></div><input type="hidden" name="visibility" value="1"><div id="progressBox" class="progress mb-2" style="display:none"><div id="progressBar" class="progress-bar" style="width:0%"></div></div><button type="submit" id="btnPub" class="btn btn-primary w-100">发布</button></form></div></div></div></div>
    
    <!-- 弹窗：裁剪图片 -->
    <div class="modal fade" id="cropModal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-body p-0 d-flex justify-content-center bg-black" style="height:400px"><img id="cropImage" style="max-width:100%"></div><div class="modal-footer"><button onclick="finishCrop()" class="btn btn-primary">保存</button></div></div></div></div>
    <input type="file" id="fileInput" accept="image/*" style="display:none">

    <script src="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.bootcdn.net/ajax/libs/cropperjs/1.5.13/cropper.min.js"></script>
    <script>
        function showToast(msg, type='primary') { var t=document.getElementById('liveToast'); t.className=`toast align-items-center text-white bg-${type} border-0`; document.getElementById('toastMsg').innerText=msg; new bootstrap.Toast(t).show(); }
        
        // 滚动监听
        window.addEventListener('scroll', function() {
            const nav = document.getElementById('navbar');
            if (window.scrollY > 50) nav.classList.add('scrolled');
            else nav.classList.remove('scrolled');
        });

        function switchTab(tabId) {
            var triggerEl = document.querySelector(`button[data-bs-target="#${tabId}"]`);
            bootstrap.Tab.getOrCreateInstance(triggerEl).show();
        }
        
        // 删除单条
        function deleteSingle(e, id) {
            e.stopPropagation(); e.preventDefault();
            if(!confirm('确定要删除吗？')) return;
            var fd = new FormData(); fd.append('action', 'batch_delete_posts'); fd.append('ids', id);
            fetch('action_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{
                if(res.code===1) { showToast('删除成功', 'success'); setTimeout(()=>location.reload(), 1000); }
                else showToast(res.msg, 'danger');
            });
        }

        // 展开通知
        function toggleNotify(el) {
            el.classList.toggle('expanded');
            el.classList.add('read');
            var dot = el.querySelector('.unread-dot');
            if(dot) dot.remove();
        }

        // 资料保存
        document.getElementById('profileForm').addEventListener('submit', function(e){
            e.preventDefault();
            var fd = new FormData(this);
            fd.append('action', 'save_profile');
            if(!document.getElementById('pFans').checked) fd.delete('privacy_fans');
            if(!document.getElementById('pFollows').checked) fd.delete('privacy_follows');
            fetch('profile_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{
                if(res.code===1) { showToast('保存成功', 'success'); setTimeout(() => location.reload(), 1500); }
                else { showToast(res.msg, 'danger'); }
            });
        });

        // 资料切图 & 上传
        let cropper, cType;
        const fi = document.getElementById('fileInput');
        const ci = document.getElementById('cropImage');
        const cm = new bootstrap.Modal(document.getElementById('cropModal'));
        function startCrop(t) { cType=t; fi.click(); }
        fi.addEventListener('change', function(e){
            if(e.target.files[0]) {
                var r = new FileReader();
                r.onload = function(evt) {
                    ci.src = evt.target.result;
                    cm.show();
                    setTimeout(() => { if(cropper) cropper.destroy(); cropper = new Cropper(ci, { aspectRatio: cType==='avatar'?1:16/4, viewMode:1 }); }, 300);
                };
                r.readAsDataURL(e.target.files[0]);
            }
            fi.value = '';
        });
        function finishCrop() {
            if(!cropper) return;
            var b64 = cropper.getCroppedCanvas({ width: cType==='avatar'?200:1200 }).toDataURL('image/jpeg', 0.8);
            var fd = new FormData(); fd.append('action', 'save_profile');
            if(cType==='avatar') fd.append('avatar_data', b64); else fd.append('banner_data', b64);
            fetch('profile_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{
                cm.hide(); if(res.code===1) location.reload(); else showToast(res.msg, 'danger');
            });
        }
        function readAll() { fetch('action_ajax.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'action=read_all_notify' }); document.querySelectorAll('.badge').forEach(e=>e.remove()); }
        function clearAllNotifies() { if(!confirm('确认清空？')) return; var fd = new FormData(); fd.append('action', 'clear_notifies'); fetch('action_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{ if(res.code===1) location.reload(); }); }
        function delNotify(id) { if(!confirm('删除？')) return; var fd = new FormData(); fd.append('action', 'delete_notify'); fd.append('nid', id); fetch('action_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{ if(res.code===1) document.getElementById('notify-'+id).remove(); }); }
        function abortUpload() { /* ... */ }
        
        // 上传逻辑
        document.getElementById('uploadForm').addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(this);
            var btn = document.getElementById('btnPub');
            var bar = document.getElementById('progressBar');
            if(!document.getElementById('fileInputReal').files[0] && !fd.get('content')) return showToast('请选择文件或输入内容', 'warning');
            document.getElementById('progressBox').style.display = 'flex';
            btn.disabled = true;
            var xhr = new XMLHttpRequest();
            xhr.open('POST', 'upload_ajax.php', true);
            xhr.upload.onprogress = function(e) { if(e.lengthComputable) bar.style.width = Math.floor((e.loaded/e.total)*100)+'%'; };
            xhr.onload = function() {
                try { var res = JSON.parse(xhr.responseText); 
                    if(res.code===1) { showToast('发布成功', 'success'); setTimeout(()=>location.reload(), 1500); }
                    else { showToast(res.msg, 'danger'); btn.disabled=false; }
                } catch(e) { showToast('服务器错误', 'danger'); btn.disabled=false; }
            };
            xhr.send(fd);
        });
    </script>
</body>
</html>
