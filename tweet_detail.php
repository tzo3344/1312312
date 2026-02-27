<?php
// tweet_detail.php - V360.15 (修复：点赞状态保持 + UI细节优化)
session_start();
header("Content-Type: text/html; charset=utf-8");
require_once 'load_config.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$visitor_id = isset($_SESSION['uid']) ? $_SESSION['uid'] : 0;

// 1. 查询帖子详情
$sql = "SELECT p.*, u.username, u.avatar FROM user_posts p 
        LEFT JOIN users u ON p.user_id = u.id 
        WHERE p.id = $id AND p.status = 1";
$result = $db->query($sql);

if (!$result || $result->num_rows == 0) {
    die("<div style='color:white;text-align:center;padding:50px;background:#0f0c29;height:100vh;'>内容不存在或已被删除 <br><br> <a href='community.php' style='color:#ccc;'>返回社区</a></div>");
}
$post = $result->fetch_assoc();
$time_text = date('Y年m月d日 H:i', strtotime($post['created_at']));
$type = isset($post['type']) ? $post['type'] : 'text';
$video_url = isset($post['video_url']) ? $post['video_url'] : '';

// 处理九宫格图片
$cover_str = isset($post['cover_url']) ? $post['cover_url'] : '';
$images = $cover_str ? explode(',', $cover_str) : [];

// 2. 增加浏览量
$db->query("UPDATE user_posts SET views = views + 1 WHERE id = $id");

// 3. ★★★ 修复：检查当前用户是否已点赞 ★★★
$has_liked = false;
if ($visitor_id > 0) {
    // 假设点赞表是 video_likes，字段是 user_id 和 video_id
    // 如果您的点赞表名不同，请修改此处
    $chk_like = $db->query("SELECT id FROM video_likes WHERE user_id = $visitor_id AND video_id = $id LIMIT 1");
    if ($chk_like && $chk_like->num_rows > 0) {
        $has_liked = true;
    }
}

// 4. 获取评论数据
$comments = []; 
$real_comment_count = 0;
$count_res = $db->query("SELECT COUNT(*) as c FROM comments WHERE video_id = $id");
if ($count_res) $real_comment_count = $count_res->fetch_assoc()['c'];

// ★★★ 获取当前最大评论ID (用于前端同步) ★★★
$max_id_res = $db->query("SELECT MAX(id) as mid FROM comments WHERE video_id = $id");
$last_comment_id = $max_id_res ? intval($max_id_res->fetch_assoc()['mid']) : 0;

$c_res = $db->query("SELECT c.*, u.username, u.avatar FROM comments c LEFT JOIN users u ON c.user_id = u.id WHERE c.video_id = $id AND c.parent_id = 0 ORDER BY c.id DESC LIMIT 50");
if ($c_res) { 
    while($row = $c_res->fetch_assoc()) { 
        $row['children'] = []; 
        $child_res = $db->query("SELECT c.*, u.username, u.avatar, r.username as reply_name FROM comments c LEFT JOIN users u ON c.user_id = u.id LEFT JOIN users r ON c.reply_to_uid = r.id WHERE c.parent_id = {$row['id']} ORDER BY c.id ASC"); 
        if($child_res) { while($sub = $child_res->fetch_assoc()) $row['children'][] = $sub; } 
        $comments[] = $row; 
    } 
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>详情 - 988</title>
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* 背景与布局 */
        body { 
            background: #121212; 
            background-image: linear-gradient(180deg, #1a1a2e 0%, #000000 100%);
            color: #eee; font-family: "Roboto", sans-serif; 
            padding-top: 60px; min-height: 100vh; overflow-x: hidden;
            padding-bottom: 80px; 
        }
        
        .header-nav {
            background: rgba(30, 30, 40, 0.95); backdrop-filter: blur(15px);
            border-bottom: 1px solid rgba(255,255,255,0.08); height: 60px;
            display: flex; align-items: center; padding: 0 15px;
            position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
        }
        .back-btn { font-size: 22px; margin-right: 15px; cursor: pointer; color: #fff; }

        .main-container { max-width: 700px; margin: 0 auto; padding: 15px; }

        /* 卡片样式 */
        .glass-card {
            background: rgba(40, 40, 55, 0.6);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }

        .author-row { display: flex; align-items: center; gap: 12px; margin-bottom: 15px; }
        .avatar { width: 48px; height: 48px; border-radius: 50%; object-fit: cover; border: 2px solid rgba(255,255,255,0.1); }
        .username { font-weight: bold; font-size: 16px; color: #fff; }
        
        .tweet-content { font-size: 16px; line-height: 1.6; color: #f0f0f0; margin-bottom: 15px; white-space: pre-wrap; }

        /* 九宫格与媒体 */
        .grid-9 { display: grid; gap: 5px; margin-bottom: 15px; }
        .grid-9[data-count="1"] { grid-template-columns: 1fr; }
        .grid-9[data-count="1"] img { max-height: 400px; object-fit: cover; border-radius: 8px; width: 100%; }
        .grid-9[data-count="2"], .grid-9[data-count="4"] { grid-template-columns: repeat(2, 1fr); }
        .grid-9[data-count="3"], .grid-9[data-count="5"], .grid-9[data-count="6"], 
        .grid-9[data-count="7"], .grid-9[data-count="8"], .grid-9[data-count="9"] { grid-template-columns: repeat(3, 1fr); }
        
        .grid-img-item {
            width: 100%; aspect-ratio: 1/1; object-fit: cover; border-radius: 4px;
            background: #222; transition: opacity 0.2s; cursor: zoom-in;
        }
        .detail-video { width: 100%; max-height: 500px; border-radius: 8px; background: #000; margin-bottom: 15px; }

        /* 互动栏 */
        .action-bar { 
            display: flex; justify-content: space-around; padding-top: 15px;
            border-top: 1px solid rgba(255,255,255,0.1); color: #aaa;
        }
        .action-item { cursor: pointer; display: flex; align-items: center; gap: 6px; font-size: 14px; transition: 0.2s; }
        .action-item:hover { color: #fff; }
        /* ★★★ 关键样式：已点赞状态 ★★★ */
        .action-item.liked { color: #ff0055 !important; }
        .action-item.liked i { animation: pop 0.3s ease; }
        @keyframes pop { 50% { transform: scale(1.3); } }

        /* 评论列表 - 气泡风格优化 */
        .comment-section { margin-top: 20px; padding-bottom: 40px; }
        .comment-title { font-size: 16px; font-weight: bold; margin-bottom: 20px; border-left: 4px solid #ff00cc; padding-left: 12px; color: #fff; }
        
        .comment-item { display: flex; gap: 12px; margin-bottom: 20px; animation: fadeIn 0.4s ease; }
        .comment-avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; border: 2px solid rgba(255,255,255,0.1); flex-shrink: 0; }
        
        .comment-content { flex: 1; min-width: 0; }
        /* 气泡容器 */
        .comment-bubble { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; border-top-left-radius: 2px; padding: 10px 15px; position: relative; }
        .comment-user { font-size: 14px; font-weight: bold; color: #fff; margin-bottom: 4px; }
        .comment-text { font-size: 15px; color: #e0e0e0; line-height: 1.5; word-wrap: break-word; }
        
        .comment-meta { font-size: 12px; color: #888; margin-top: 6px; display: flex; align-items: center; gap: 15px; padding-left: 5px; }
        .btn-reply { cursor: pointer; color: #888; transition: 0.2s; }
        .btn-reply:hover { color: #ff00cc; }
        .btn-delete { cursor: pointer; color: #dc3545; transition: 0.2s; font-size: 12px; }
        .btn-delete:hover { text-decoration: underline; }
        
        /* 子评论样式 */
        .sub-comments { margin-top: 10px; padding-left: 15px; border-left: 2px solid rgba(255,255,255,0.05); }
        .sub-item { display: flex; gap: 10px; margin-top: 12px; }
        .sub-avatar { width: 28px; height: 28px; border-radius: 50%; object-fit: cover; }
        .sub-bubble { background: rgba(0,0,0,0.25); border-radius: 10px; padding: 8px 12px; flex: 1; }
        .sub-user { font-size: 13px; font-weight: bold; color: #ccc; margin-bottom: 2px; }
        .sub-text { font-size: 13px; color: #bbb; line-height: 1.4; }

        /* 底部弹窗 */
        .comment-popup-mask {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.5); z-index: 1050; display: none;
            opacity: 0; transition: opacity 0.3s;
        }
        .comment-popup-mask.show { opacity: 1; }
        .comment-popup-box {
            position: fixed; bottom: 0; left: 0; width: 100%;
            background: #1e1e2d; border-top-left-radius: 16px; border-top-right-radius: 16px;
            padding: 15px; z-index: 1051; 
            transform: translateY(100%); transition: transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1);
            box-shadow: 0 -5px 20px rgba(0,0,0,0.5); max-height: 50vh; 
        }
        .comment-popup-box.show { transform: translateY(0); }
        .emoji-picker {
            display: none; grid-template-columns: repeat(8, 1fr); gap: 5px;
            padding: 10px; background: #2a2a35; border-radius: 8px;
            margin-bottom: 10px; max-height: 150px; overflow-y: auto;
            border: 1px solid #444;
        }
        .emoji-item { cursor: pointer; font-size: 20px; text-align: center; padding: 5px; border-radius: 4px; user-select: none; }
        .emoji-item:hover { background: rgba(255,255,255,0.1); transform: scale(1.2); transition: transform 0.1s; }
        .popup-textarea {
            width: 100%; background: #2a2a35; border: 1px solid #333;
            border-radius: 10px; padding: 10px; color: #fff; font-size: 15px; outline: none; resize: none;
            height: 100px; 
        }
        .popup-footer { display: flex; justify-content: space-between; align-items: center; margin-top: 10px; }
        .emoji-trigger { font-size: 24px; color: #aaa; cursor: pointer; transition: 0.3s; }
        .emoji-trigger:hover { color: #ffcc00; transform: scale(1.1); }
        .btn-send-main { 
            background: linear-gradient(45deg, #ff00cc, #333399); color: #fff; 
            border: none; padding: 6px 20px; border-radius: 20px; font-size: 14px;
        }
        .lightbox { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.9); z-index: 2000; display: none; justify-content: center; align-items: center; }
        .lightbox img { max-width: 100%; max-height: 100%; }
    </style>
</head>
<body>

    <div class="header-nav">
        <div class="back-btn" onclick="history.back()"><i class="bi bi-arrow-left"></i></div>
        <div class="fw-bold fs-5 text-white">详情</div>
    </div>

    <div class="toast-container position-fixed top-50 start-50 translate-middle p-3" style="z-index: 9999;">
        <div id="liveToast" class="toast align-items-center text-white bg-primary border-0" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex"><div class="toast-body" id="toastMsg"></div></div>
        </div>
    </div>

    <div class="main-container">
        <div class="glass-card">
            <div class="author-row" onclick="location.href='profile.php?u=<?php echo $post['user_id']; ?>'">
                <img src="<?php echo $post['avatar']; ?>" class="avatar">
                <div>
                    <div class="username"><?php echo htmlspecialchars($post['username']); ?></div>
                    <div class="text-white-50 small" style="font-size:12px;"><?php echo $time_text; ?></div>
                </div>
            </div>

            <?php if(!empty($post['content'])): ?>
            <div class="tweet-content"><?php echo nl2br(htmlspecialchars($post['content'])); ?></div>
            <?php endif; ?>

            <?php if ($type == 'video' && !empty($video_url)): ?>
                <video src="<?php echo $video_url; ?>" class="detail-video" controls autoplay playsinline poster="<?php echo $images[0]??''; ?>"></video>
            <?php elseif (count($images) > 0): ?>
                <div class="grid-9" data-count="<?php echo count($images); ?>">
                    <?php foreach($images as $img): if(trim($img)): ?>
                        <img src="<?php echo trim($img); ?>" class="grid-img-item" onclick="openLightbox(this.src)">
                    <?php endif; endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="action-bar">
                <div class="action-item <?php echo $has_liked ? 'liked' : ''; ?>" id="btnLike" onclick="doLike(<?php echo $id; ?>)">
                    <i class="bi bi-heart<?php echo $has_liked ? '-fill' : ''; ?>"></i> 
                    <span id="likeCount"><?php echo $post['likes'] ?: '赞'; ?></span>
                </div>
                
                <div class="action-item" onclick="openCommentPopup()">
                    <i class="bi bi-chat-dots"></i> <span id="commentCount"><?php echo $real_comment_count ?: '评论'; ?></span>
                </div>
                <div class="action-item" onclick="doShare()">
                    <i class="bi bi-share"></i> 分享
                </div>
            </div>
        </div>

        <div class="glass-card comment-section">
            <div class="comment-title">全部评论 (<?php echo $real_comment_count; ?>)</div>
            <div id="commentList">
                <?php if(empty($comments)): ?>
                    <div class="text-center text-muted py-3 small">暂无评论，快来抢沙发~</div>
                <?php else: ?>
                    <?php foreach($comments as $c): ?>
                    <?php 
                        // 权限判断
                        $can_del = ($visitor_id > 0 && ($visitor_id == $c['user_id'] || $visitor_id == $post['user_id']));
                    ?>
                    <div class="comment-item" id="comment-<?php echo $c['id']; ?>">
                        <img src="<?php echo $c['avatar']; ?>" class="comment-avatar" onclick="location.href='profile.php?u=<?php echo $c['user_id']; ?>'">
                        <div class="comment-content">
                            <div class="comment-bubble">
                                <div class="comment-user"><?php echo $c['username']; ?></div>
                                <div class="comment-text"><?php echo htmlspecialchars($c['content']); ?></div>
                            </div>
                            <div class="comment-meta">
                                <span><?php echo date('m-d', strtotime($c['created_at'])); ?></span>
                                <span class="btn-reply" onclick="openCommentPopup(<?php echo $c['id']; ?>, '<?php echo $c['username']; ?>', <?php echo $c['user_id']; ?>)">回复</span>
                                <?php if($can_del): ?>
                                <span class="btn-delete" onclick="deleteComment(<?php echo $c['id']; ?>)">删除</span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="sub-comments" id="sub-comments-<?php echo $c['id']; ?>">
                                <?php if(!empty($c['children'])): ?>
                                <?php foreach($c['children'] as $sub): ?>
                                <?php $sub_can_del = ($visitor_id > 0 && ($visitor_id == $sub['user_id'] || $visitor_id == $post['user_id'])); ?>
                                <div class="sub-item" id="comment-<?php echo $sub['id']; ?>">
                                    <img src="<?php echo $sub['avatar']; ?>" class="sub-avatar">
                                    <div class="sub-bubble">
                                        <div class="sub-user">
                                            <?php echo $sub['username']; ?> <span class="text-muted fw-normal">回复</span> <?php echo $sub['reply_name']??''; ?>
                                            <?php if($sub_can_del): ?>
                                            <span class="btn-delete float-end" onclick="deleteComment(<?php echo $sub['id']; ?>)">删除</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="sub-text"><?php echo htmlspecialchars($sub['content']); ?></div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="comment-popup-mask" id="commentMask" onclick="closeCommentPopup()"></div>
    <div class="comment-popup-box" id="commentBox">
        <div class="popup-header">
            <span id="replyTargetText">发表评论</span>
            <span onclick="closeCommentPopup()" style="cursor:pointer;"><i class="bi bi-x-lg"></i></span>
        </div>
        <textarea id="popupInput" class="popup-textarea" placeholder="写下你的想法... (按Enter发送)"></textarea>
        <div id="emojiPicker" class="emoji-picker"></div>
        <div class="popup-footer">
            <i class="bi bi-emoji-smile-fill emoji-trigger" onclick="toggleEmojiPicker()"></i>
            <button class="btn-send-main" onclick="submitComment()">发送</button>
        </div>
    </div>

    <div class="lightbox" id="lightbox" onclick="this.style.display='none'">
        <img id="lightboxImg" src="">
    </div>

    <script>
        let currentVid = <?php echo $id; ?>;
        let currentPid = 0;
        let currentReplyUid = 0;
        const isLogin = <?php echo $visitor_id > 0 ? 'true' : 'false'; ?>;
        const currentUserAvatar = "<?php echo isset($_SESSION['uavatar']) ? $_SESSION['uavatar'] : ''; ?>";
        const currentUserName = "<?php echo isset($_SESSION['uname']) ? $_SESSION['uname'] : ''; ?>";
        const postAuthorId = <?php echo $post['user_id']; ?>;

        function showToast(msg, type='success') { 
            var t=document.getElementById('liveToast'); 
            t.className=`toast align-items-center text-white bg-${type} border-0`; 
            document.getElementById('toastMsg').innerText=msg; 
            new bootstrap.Toast(t).show(); 
        }

        function doLike(pid) {
            if(!isLogin) { showToast('请先登录', 'warning'); return; }
            const btn = document.getElementById('btnLike');
            const icon = btn.querySelector('i');
            const countSpan = document.getElementById('likeCount');
            let count = parseInt(countSpan.innerText) || 0;
            const isLiked = icon.classList.contains('bi-heart-fill');

            if(isLiked) {
                icon.className = 'bi bi-heart';
                btn.classList.remove('liked');
                count = Math.max(0, count - 1);
            } else {
                icon.className = 'bi bi-heart-fill';
                btn.classList.add('liked');
                count++;
            }
            countSpan.innerText = count > 0 ? count : '赞';

            const fd = new FormData();
            fd.append('action', 'like_post'); fd.append('pid', pid);
            fetch('action_ajax.php', { method: 'POST', body: fd }).then(r=>r.json()).catch(e=>console.log(e));
        }

        function openCommentPopup(pid = 0, username = '', uid = 0) {
            if(!isLogin) { if(confirm('需要登录才能评论，去登录吗？')) location.href='login.php'; return; }
            currentPid = pid; currentReplyUid = uid;
            const title = document.getElementById('replyTargetText');
            const input = document.getElementById('popupInput');
            if (pid > 0) { title.innerText = '回复 @' + username; input.placeholder = '回复 @' + username + '...'; } 
            else { title.innerText = '发表评论'; input.placeholder = '写下你的想法...'; }
            
            const mask = document.getElementById('commentMask');
            const box = document.getElementById('commentBox');
            mask.style.display = 'block';
            setTimeout(() => { mask.classList.add('show'); box.classList.add('show'); }, 10);
            setTimeout(() => input.focus(), 100);
        }

        // ★★★ 监听回车键发送 ★★★
        document.getElementById('popupInput').addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                submitComment();
            }
        });

        function closeCommentPopup() {
            const mask = document.getElementById('commentMask');
            const box = document.getElementById('commentBox');
            box.classList.remove('show');
            mask.classList.remove('show');
            document.getElementById('emojiPicker').style.display = 'none';
            setTimeout(() => { mask.style.display = 'none'; }, 300);
        }

        function submitComment() {
            var input = document.getElementById('popupInput');
            var val = input.value;
            if(!val.trim()) { showToast('内容不能为空', 'warning'); return; }

            var fd = new FormData(); 
            fd.append('action', 'post_comment'); 
            fd.append('vid', currentVid); 
            fd.append('content', val); 
            fd.append('pid', currentPid); 
            fd.append('reply_uid', currentReplyUid);
            fd.append('type', 'community'); 

            fetch('action_ajax.php', { method: 'POST', body: fd }).then(r => r.json()).then(res => {
                if(res.code === 1) { 
                    showToast('发送成功', 'success');
                    input.value = ''; 
                    closeCommentPopup();
                    
                    // 确保传入完整数据
                    insertCommentDOM(res.data || {
                        id: Date.now(), 
                        username: currentUserName,
                        avatar: currentUserAvatar,
                        content: val,
                        created_at: '刚刚',
                        user_id: <?php echo $visitor_id; ?>
                    }, currentPid); // ★★★ 显式传递 currentPid，不依赖全局变量
                    
                    // 更新游标，防止自己刚发的被同步逻辑重复添加
                    if(res.data && res.data.id) lastCommentId = Math.max(lastCommentId, parseInt(res.data.id));
                } else { showToast(res.msg, 'danger'); } 
            });
        }

        // ★★★ 重构：增加 targetPid 参数，确保同步准确 ★★★
        function insertCommentDOM(data, targetPid) {
            const emptyTip = document.querySelector('.comment-section .text-center');
            if(emptyTip) emptyTip.remove();

            // 实时更新评论数
            const countEl = document.getElementById('commentCount');
            if(countEl) {
                countEl.innerText = (parseInt(countEl.innerText) || 0) + 1;
            }
            // 同步更新标题栏计数
            const countDisplay = document.getElementById('commentCountDisplay');
            if(countDisplay) {
                countDisplay.innerText = (parseInt(countDisplay.innerText) || 0) + 1;
            }

            // ★★★ 动态判断删除权限 (同步过来的评论可能是别人的) ★★★
            let canDel = (isLogin && (data.user_id == currentUserId || currentUserId == postAuthorId));
            const delBtnHtml = canDel ? `<span class="btn-delete" onclick="deleteComment(${data.id})">删除</span>` : '';
            const delBtnHtmlFloat = canDel ? `<span class="btn-delete float-end" onclick="deleteComment(${data.id})">删除</span>` : '';
            const cTime = data.created_at || '刚刚';

            if (targetPid === 0) {
                const html = `
                <div class="comment-item" id="comment-${data.id}" style="animation: slideIn 0.3s ease-out">
                    <img src="${data.avatar}" class="comment-avatar">
                    <div class="comment-content">
                        <div class="comment-bubble">
                            <div class="comment-user">${data.username}</div>
                            <div class="comment-text">${data.content}</div>
                        </div>
                        <div class="comment-meta">
                            <span>${cTime}</span>
                            <span class="btn-reply" onclick="openCommentPopup(${data.id}, '${data.username}', ${data.user_id})">回复</span>
                            ${delBtnHtml}
                        </div>
                        <div class="sub-comments" id="sub-comments-${data.id}"></div>
                    </div>
                </div>`;
                document.getElementById('commentList').insertAdjacentHTML('afterbegin', html);
            } else {
                let subBox = document.getElementById('sub-comments-' + targetPid);
                
                // ★★★ 修复：如果子评论容器不存在，则动态创建 ★★★
                if (!subBox) {
                    const parentItem = document.getElementById('comment-' + targetPid);
                    if (parentItem) {
                        const contentDiv = parentItem.querySelector('.comment-content');
                        subBox = document.createElement('div');
                        subBox.className = 'sub-comments';
                        subBox.id = 'sub-comments-' + targetPid;
                        contentDiv.appendChild(subBox);
                    }
                }

                if(subBox) {
                    const html = `
                    <div class="sub-item" id="comment-${data.id}" style="animation: slideIn 0.3s ease-out">
                        <img src="${data.avatar}" class="sub-avatar">
                        <div class="sub-bubble">
                            <div class="sub-user">
                                ${data.username} <span class="text-muted fw-normal">回复</span>
                                ${delBtnHtmlFloat}
                            </div>
                            <div class="sub-text">${data.content}</div>
                        </div>
                        </div>`;
                    subBox.insertAdjacentHTML('beforeend', html);
                } else { location.reload(); }
            }
        }

        // ★★★ 删除评论逻辑 ★★★
        function deleteComment(cid) {
            if(!confirm('确定要删除这条评论吗？')) return;
            
            var fd = new FormData();
            fd.append('action', 'delete_comment');
            fd.append('cid', cid);
            
            fetch('action_ajax.php', { method: 'POST', body: fd }).then(r => r.json()).then(res => {
                if(res.code === 1) {
                    showToast('删除成功', 'success');
                    // 移除 DOM
                    var el = document.getElementById('comment-' + cid);
                    if(el) {
                        el.remove();
                    }
                    // 更新计数
                    const countEl = document.getElementById('commentCount');
                    if(countEl) {
                        let num = parseInt(countEl.innerText);
                        if(isNaN(num)) num = 1;
                        countEl.innerText = Math.max(0, num - 1) || '评论';
                    }
                    const countDisplay = document.getElementById('commentCountDisplay');
                    if(countDisplay) {
                        let num = parseInt(countDisplay.innerText) || 0;
                        countDisplay.innerText = Math.max(0, num - 1);
                    }
                } else {
                    showToast(res.msg, 'danger');
                }
            });
        }

        // ★★★ 实时同步评论 (轮询) ★★★
        setInterval(function() {
            var fd = new FormData();
            fd.append('action', 'get_new_comments');
            fd.append('vid', currentVid);
            fd.append('last_id', lastCommentId);
            
            fetch('action_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.code === 1 && res.data && res.data.length > 0) {
                    res.data.forEach(c => {
                        // 防止重复添加
                        if (document.getElementById('comment-' + c.id)) return;
                        
                        lastCommentId = Math.max(lastCommentId, parseInt(c.id));
                        
                        // ★★★ 修复：直接传递 parent_id，不修改全局 currentPid ★★★
                        insertCommentDOM(c, parseInt(c.parent_id));
                    });
                }
            });
        }, 3000); // 每3秒同步一次

        function openLightbox(src) {
            document.getElementById('lightboxImg').src = src;
            document.getElementById('lightbox').style.display = 'flex';
        }

        function doShare() {
            if (navigator.share) navigator.share({ title: '分享帖子', url: window.location.href });
            else navigator.clipboard.writeText(window.location.href).then(() => showToast('已复制链接'));
        }

        // ★★★ 表情包逻辑 ★★★
        const emojis = ['😀','😁','😂','🤣','😃','😄','😅','😆','😉','😊','😋','😎','😍','😘','🥰','😗','😙','😚','🙂','🤗','🤩','🤔','🤨','😐','😑','😶','🙄','😏','😣','😥','😮','🤐','😯','😪','😫','😴','😌','😛','😜','😝','🤤','😒','😓','😔','😕','🙃','🤑','😲','☹️','🙁','😖','😞','😟','😤','😢','😭','😦','😧','😨','😩','🤯','😬','😰','😱','🥵','🥶','😳','🤪','😵','🥴','😠','😡','🤬','😷','🤒','🤕','🤢','🤮','🤧','😇','🤠','🤡','🥳','🥴','🥺','🤥','🤫','🤭','🧐','🤓','😈','👿','👹','👺','💀','👻','👽','🤖','💩','😺','😸','😹','😻','😼','😽','🙀','😿','😾','👍','👎','👊','✊','🤜','🤞','✌️','🤟','🤘','👌','🤏','👈','👉','👆','👇','☝️','✋','🤚','🖐️','🖖','👋','🤙','💪','🦾','🖕','✍️','🙏','🦶','🦵','🦿','💄','💋','👄','🦷','👅','👂','🦻','👃','👣','👁️','👀','🧠','🗣️','👤','👥'];
        
        function initEmoji() {
            const box = document.getElementById('emojiPicker');
            let html = '';
            emojis.forEach(e => { html += `<div class="emoji-item" onclick="insertEmoji('${e}')">${e}</div>`; });
            box.innerHTML = html;
        }
        function toggleEmojiPicker() {
            const box = document.getElementById('emojiPicker');
            box.style.display = (box.style.display === 'grid') ? 'none' : 'grid';
        }
        function insertEmoji(e) {
            const input = document.getElementById('popupInput');
            const start = input.selectionStart; const end = input.selectionEnd; const text = input.value;
            input.value = text.substring(0, start) + e + text.substring(end);
            input.selectionStart = input.selectionEnd = start + e.length;
            input.focus();
        }
        initEmoji();
    </script>
    <script src="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
</body>
</html>