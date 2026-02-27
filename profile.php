<?php
// profile.php - V360.7 (UI Overhaul: Modern Grid & Glassmorphism)
session_start();
require_once 'load_config.php';

// 1. 获取目标用户
$target_uid = isset($_GET['u']) ? intval($_GET['u']) : 0;
// 兼容旧参数 id
if ($target_uid == 0 && isset($_GET['id'])) $target_uid = intval($_GET['id']);

if ($target_uid == 0) die("用户不存在");

// 2. 查询该用户信息
$user_res = $db->query("SELECT * FROM users WHERE id = $target_uid");
if ($user_res->num_rows == 0) die("用户不存在");
$u_data = $user_res->fetch_assoc();

// 3. 当前登录者状态
$my_uid = isset($_SESSION['uid']) ? $_SESSION['uid'] : 0;
$is_me = ($my_uid == $target_uid);

// 4. 查询关系状态
$is_following = false;
$is_blocked = false;
if ($my_uid > 0 && !$is_me) {
    $check_f = $db->query("SELECT id FROM user_follows WHERE follower_id = $my_uid AND following_id = $target_uid");
    if ($check_f->num_rows > 0) $is_following = true;
    
    $check_b = $db->query("SELECT id FROM user_blocks WHERE user_id = $my_uid AND blocked_uid = $target_uid");
    if ($check_b->num_rows > 0) $is_blocked = true;
}

// 5. 屏蔽逻辑
if ($my_uid > 0 && !$is_me) {
    $he_blocked_me = $db->query("SELECT id FROM user_blocks WHERE user_id = $target_uid AND blocked_uid = $my_uid");
    if ($he_blocked_me->num_rows > 0) {
        die("<div style='color:#fff;text-align:center;padding:50px;background:#000;'>⛔ 无法访问该用户空间</div>");
    }
}

// 6. 数据统计
$post_count = $db->query("SELECT count(*) c FROM user_posts WHERE user_id = $target_uid AND status=1")->fetch_assoc()['c'];
$fans_count = $db->query("SELECT count(*) c FROM user_follows WHERE following_id = $target_uid")->fetch_assoc()['c'];
$follow_count = $db->query("SELECT count(*) c FROM user_follows WHERE follower_id = $target_uid")->fetch_assoc()['c'];

// 7. 获取作品列表 (限制 100 条防止卡顿，实际应分页)
$posts = $db->query("SELECT * FROM user_posts WHERE user_id = $target_uid AND status = 1 AND visibility = 1 ORDER BY id DESC LIMIT 100");
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($u_data['username']); ?> 的主页</title>
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <style>
        :root { --primary-color: #d900ff; --bg-color: #0f0f13; }
        body { 
            background: var(--bg-color); color: #eee; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
            padding-bottom: 50px; min-height: 100vh;
        }
        
        /* 顶部导航透明 */
        .navbar-custom { position: fixed; top: 0; width: 100%; z-index: 100; transition: 0.3s; background: linear-gradient(to bottom, rgba(0,0,0,0.6), transparent); }
        .navbar-custom.scrolled { background: rgba(15, 15, 19, 0.95); backdrop-filter: blur(10px); border-bottom: 1px solid rgba(255,255,255,0.1); }

        /* 个人资料头部 */
        .profile-header { position: relative; margin-bottom: 20px; }
        .profile-cover { 
            height: 280px; background-size: cover; background-position: center; position: relative; 
            mask-image: linear-gradient(to bottom, black 70%, transparent 100%);
            -webkit-mask-image: linear-gradient(to bottom, black 70%, transparent 100%);
        }
        .profile-info-card { 
            margin-top: -80px; padding: 0 20px; text-align: center; position: relative; z-index: 2; 
        }
        .avatar-box { position: relative; display: inline-block; margin-bottom: 10px; }
        .profile-avatar { 
            width: 110px; height: 110px; border-radius: 50%; object-fit: cover; 
            border: 4px solid var(--bg-color); background: #222; 
            box-shadow: 0 5px 20px rgba(0,0,0,0.4);
        }
        .profile-name { font-size: 22px; font-weight: 800; color: #fff; display: flex; align-items: center; justify-content: center; gap: 6px; }
        .profile-bio { color: #aaa; font-size: 13px; margin: 8px auto 15px; max-width: 600px; line-height: 1.5; }
        
        /* 数据统计 */
        .stats-row { display: flex; justify-content: center; gap: 30px; margin-bottom: 20px; }
        .stat-item { text-align: center; cursor: pointer; transition: 0.2s; }
        .stat-item:hover { opacity: 0.8; }
        .stat-num { font-size: 18px; font-weight: 700; color: #fff; display: block; }
        .stat-label { font-size: 12px; color: #888; }

        /* 操作按钮 */
        .action-bar { display: flex; justify-content: center; gap: 12px; margin-bottom: 30px; }
        .btn-action { 
            border-radius: 50px; padding: 8px 24px; font-size: 14px; font-weight: 600; border: none; 
            transition: all 0.2s; display: flex; align-items: center; gap: 6px;
        }
        .btn-follow { background: #fff; color: #000; }
        .btn-follow.active { background: rgba(255,255,255,0.15); color: #fff; border: 1px solid rgba(255,255,255,0.2); }
        .btn-msg { background: rgba(255,255,255,0.1); color: #fff; border: 1px solid rgba(255,255,255,0.1); }
        .btn-icon { width: 40px; height: 40px; padding: 0; justify-content: center; border-radius: 50%; background: rgba(255,255,255,0.1); color: #fff; border: 1px solid rgba(255,255,255,0.1); }
        
        /* 内容区域 */
        .content-area { max-width: 1000px; margin: 0 auto; padding: 0 15px; }
        .nav-tabs-custom { 
            border-bottom: 1px solid rgba(255,255,255,0.1); margin-bottom: 20px; 
            display: flex; justify-content: center; gap: 20px;
        }
        .tab-item { 
            padding: 10px 15px; color: #888; font-weight: 500; cursor: pointer; position: relative; 
            transition: 0.3s; font-size: 15px;
        }
        .tab-item.active { color: #fff; font-weight: bold; }
        .tab-item.active::after { 
            content: ''; position: absolute; bottom: -1px; left: 50%; transform: translateX(-50%); 
            width: 20px; height: 3px; background: var(--primary-color); border-radius: 3px; 
        }

        /* 瀑布流/网格布局 */
        .works-grid { 
            display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 12px; 
        }
        .work-card { 
            position: relative; border-radius: 10px; overflow: hidden; background: #1a1a1a; 
            aspect-ratio: 3/4; cursor: pointer; transition: transform 0.2s;
        }
        .work-card:hover { transform: translateY(-4px); box-shadow: 0 8px 20px rgba(0,0,0,0.3); }
        .work-cover { width: 100%; height: 100%; object-fit: cover; }
        .work-info { 
            position: absolute; bottom: 0; left: 0; width: 100%; 
            background: linear-gradient(to top, rgba(0,0,0,0.8), transparent); 
            padding: 30px 10px 10px; color: #fff;
        }
        .work-title { font-size: 13px; margin-bottom: 4px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.3; }
        .work-stats { font-size: 11px; color: rgba(255,255,255,0.8); display: flex; align-items: center; gap: 10px; }
        .type-tag { position: absolute; top: 8px; right: 8px; background: rgba(0,0,0,0.6); backdrop-filter: blur(4px); color: #fff; font-size: 10px; padding: 2px 6px; border-radius: 4px; }

        @media (max-width: 768px) {
            .profile-cover { height: 200px; }
            .profile-avatar { width: 90px; height: 90px; }
            .profile-info-card { margin-top: -50px; }
            .works-grid { grid-template-columns: repeat(2, 1fr); gap: 8px; }
        }
        
        /* 弹窗样式 */
        .modal-content { background: #1e1e2d; color: #fff; border: 1px solid rgba(255,255,255,0.1); }
        .dropdown-menu-dark { background: #2a2a35; border: 1px solid rgba(255,255,255,0.1); }
    </style>
</head>
<body>

    <!-- 顶部导航 -->
    <nav class="navbar navbar-custom" id="navbar">
        <div class="container-fluid px-3">
            <a href="javascript:history.back()" class="text-white fs-4"><i class="bi bi-arrow-left"></i></a>
            <div class="dropdown">
                <button class="btn text-white fs-4" data-bs-toggle="dropdown"><i class="bi bi-three-dots-vertical"></i></button>
                <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
                    <li><a class="dropdown-item" href="/"><i class="bi bi-house me-2"></i> 返回首页</a></li>
                    <?php if(!$is_me): ?>
                    <li><hr class="dropdown-divider border-secondary"></li>
                    <li><a class="dropdown-item text-danger" href="javascript:;" onclick="toggleBlock()"><?php echo $is_blocked ? '🚫 解除拉黑' : '🚫 拉黑用户'; ?></a></li>
                    <li><a class="dropdown-item text-warning" href="javascript:;" onclick="openReportModal()">⚠️ 投诉举报</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- 个人资料头 -->
    <div class="profile-header">
        <div class="profile-cover" style="background-image: url('<?php echo $u_data['banner'] ?: 'assets/img/default-banner.jpg'; ?>');"></div>
        
        <div class="profile-info-card animate__animated animate__fadeInUp">
            <div class="avatar-box">
                <img src="<?php echo $u_data['avatar']; ?>" class="profile-avatar">
            </div>
            <div class="profile-name">
                <?php echo htmlspecialchars($u_data['username']); ?>
                <?php if($u_data['is_vip']): ?><i class="bi bi-patch-check-fill text-warning" style="font-size:16px;"></i><?php endif; ?>
            </div>
            <div class="profile-bio"><?php echo htmlspecialchars($u_data['bio'] ?: '这个人很懒，什么都没写~'); ?></div>
            
            <div class="stats-row">
                <div class="stat-item">
                    <span class="stat-num"><?php echo $follow_count; ?></span>
                    <span class="stat-label">关注</span>
                </div>
                <div class="stat-item">
                    <span class="stat-num"><?php echo $fans_count; ?></span>
                    <span class="stat-label">粉丝</span>
                </div>
                <div class="stat-item">
                    <span class="stat-num"><?php echo $post_count; ?></span>
                    <span class="stat-label">获赞</span> <!-- 这里暂时用post_count代替，或者你需要查总获赞数 -->
                </div>
            </div>

            <div class="action-bar">
                <?php if(!$is_me): ?>
                    <button class="btn-action btn-follow <?php echo $is_following ? 'active' : ''; ?>" onclick="toggleFollow(this)">
                        <?php if($is_following): ?>
                            <i class="bi bi-check-lg"></i> 已关注
                        <?php else: ?>
                            <i class="bi bi-plus-lg"></i> 关注
                        <?php endif; ?>
                    </button>
                    <button class="btn-action btn-msg" onclick="openMsgModal()"><i class="bi bi-chat-dots-fill"></i> 私信</button>
                <?php else: ?>
                    <a href="user.php" class="btn-action btn-msg text-decoration-none"><i class="bi bi-pencil-square"></i> 编辑资料</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 内容区域 -->
    <div class="content-area">
        <div class="nav-tabs-custom">
            <div class="tab-item active">作品 <span class="badge bg-secondary rounded-pill ms-1" style="font-size:10px;"><?php echo $post_count; ?></span></div>
            <div class="tab-item">喜欢</div>
            <div class="tab-item">简介</div>
        </div>

        <div class="works-grid animate__animated animate__fadeIn">
            <?php if($posts && $posts->num_rows > 0): ?>
                <?php while($row = $posts->fetch_assoc()): 
                    $type = $row['type'] ?? 'text';
                    $cover = $row['cover_url'];
                    $is_video = ($type == 'video');
                    
                    // 跳转逻辑
                    if ($is_video) {
                        $link = "detail.php?id=" . $row['id'] . "&type=community";
                        $icon = '<i class="bi bi-play-fill"></i>';
                    } else {
                        $link = "tweet_detail.php?id=" . $row['id'];
                        $icon = '<i class="bi bi-image"></i>';
                    }
                ?>
                <div class="work-card" onclick="location.href='<?php echo $link; ?>'">
                    <?php if($cover): ?>
                        <img src="<?php echo $cover; ?>" class="work-cover" loading="lazy">
                    <?php else: ?>
                        <div class="work-cover d-flex align-items-center justify-content-center bg-dark text-muted p-3 text-center" style="font-size:12px;">
                            <?php echo mb_substr(strip_tags($row['content']), 0, 30); ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="type-tag"><?php echo $icon; ?></div>
                    
                    <div class="work-info">
                        <div class="work-title"><?php echo htmlspecialchars(mb_substr(strip_tags($row['content']), 0, 40)); ?></div>
                        <div class="work-stats">
                            <span><i class="bi bi-heart-fill text-danger"></i> <?php echo $row['likes']; ?></span>
                            <span><i class="bi bi-eye"></i> <?php echo $row['views']; ?></span>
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

    <!-- 私信弹窗 -->
    <div class="modal fade" id="msgModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-secondary"><h5 class="modal-title">私信</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <textarea id="msgContent" class="form-control bg-dark text-white border-secondary" rows="4" placeholder="打个招呼吧..."></textarea>
                </div>
                <div class="modal-footer border-secondary p-2">
                    <button type="button" class="btn btn-primary w-100 rounded-pill" onclick="sendMsg()">发送</button>
                </div>
            </div>
        </div>
    </div>

    <!-- 投诉弹窗 -->
    <div class="modal fade" id="reportModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-secondary"><h5 class="modal-title text-danger">举报用户</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <select id="reportReason" class="form-select bg-dark text-white border-secondary mb-3">
                        <option value="垃圾广告">垃圾广告</option>
                        <option value="色情低俗">色情低俗</option>
                        <option value="违法违规">违法违规</option>
                        <option value="其他">其他</option>
                    </select>
                    <textarea id="reportDesc" class="form-control bg-dark text-white border-secondary" rows="3" placeholder="详细说明(选填)"></textarea>
                </div>
                <div class="modal-footer border-secondary p-2">
                    <button type="button" class="btn btn-danger w-100 rounded-pill" onclick="sendReport()">提交</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast -->
    <div class="position-fixed top-0 start-50 translate-middle-x p-3" style="z-index: 9999">
        <div id="liveToast" class="toast align-items-center text-white bg-primary border-0" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex"><div class="toast-body" id="toastMsg"></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>
        </div>
    </div>

    <script src="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
    <script>
        const targetId = <?php echo $target_uid; ?>;
        const myId = <?php echo $my_uid; ?>;

        // 滚动监听
        window.addEventListener('scroll', function() {
            const nav = document.getElementById('navbar');
            if (window.scrollY > 50) nav.classList.add('scrolled');
            else nav.classList.remove('scrolled');
        });

        function showToast(msg, type='primary') {
            var toastEl = document.getElementById('liveToast');
            toastEl.className = `toast align-items-center text-white bg-${type} border-0`;
            document.getElementById('toastMsg').innerText = msg;
            new bootstrap.Toast(toastEl).show();
        }

        function checkLogin() {
            if (myId == 0) { showToast('请先登录', 'warning'); return false; }
            return true;
        }

        function toggleFollow(btn) {
            if(!checkLogin()) return;
            var fd = new FormData(); fd.append('action', 'toggle_follow'); fd.append('target_id', targetId);
            fetch('action_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{
                if(res.code===1) {
                    if(res.status === 'followed') {
                        btn.innerHTML = '<i class="bi bi-check-lg"></i> 已关注'; btn.classList.add('active');
                    } else {
                        btn.innerHTML = '<i class="bi bi-plus-lg"></i> 关注'; btn.classList.remove('active');
                    }
                    showToast(res.msg, 'success');
                } else { showToast(res.msg, 'danger'); }
            });
        }

        function openMsgModal() { if(checkLogin()) new bootstrap.Modal(document.getElementById('msgModal')).show(); }
        function sendMsg() {
            var txt = document.getElementById('msgContent').value;
            if(!txt.trim()) return showToast('内容不能为空', 'warning');
            var fd = new FormData(); fd.append('action', 'send_message'); fd.append('target_id', targetId); fd.append('content', txt);
            fetch('action_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{
                if(res.code===1) { showToast('发送成功', 'success'); bootstrap.Modal.getInstance(document.getElementById('msgModal')).hide(); }
                else { showToast(res.msg, 'danger'); }
            });
        }

        function toggleBlock() {
            if(!checkLogin()) return;
            if(!confirm('确定要拉黑/解除拉黑吗？')) return;
            var fd = new FormData(); fd.append('action', 'block_user'); fd.append('target_id', targetId);
            fetch('action_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{
                if(res.code===1) { showToast(res.msg, 'success'); setTimeout(()=>location.reload(), 1000); }
                else { showToast(res.msg, 'danger'); }
            });
        }

        function openReportModal() { if(checkLogin()) new bootstrap.Modal(document.getElementById('reportModal')).show(); }
        function sendReport() {
            var reason = document.getElementById('reportReason').value + " " + document.getElementById('reportDesc').value;
            var fd = new FormData(); fd.append('action', 'report_user'); fd.append('target_id', targetId); fd.append('reason', reason);
            fetch('action_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{
                if(res.code===1) { showToast('举报已提交', 'success'); bootstrap.Modal.getInstance(document.getElementById('reportModal')).hide(); }
                else { showToast(res.msg, 'danger'); }
            });
        }
    </script>
</body>
</html>