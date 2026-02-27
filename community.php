<?php
// community.php - V360.18 (UI Polish: Upload Success Alert Added)
session_start();
require_once 'load_config.php';

// Initial Load
$sql_first = "SELECT p.*, u.username, u.avatar, u.is_vip FROM user_posts p 
              LEFT JOIN users u ON p.user_id = u.id 
              WHERE p.status = 1 AND p.visibility = 1 
              ORDER BY p.id DESC LIMIT 0, 10";
$posts = $db->query($sql_first);
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="view-transition" content="same-origin">
    <title>社区动态 - 988</title>
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* ★ Animation Transitions ★ */
        ::view-transition-old(root) { animation: fade-out 0.3s cubic-bezier(0.4, 0, 0.2, 1) forwards; }
        ::view-transition-new(root) { animation: fade-in 0.4s cubic-bezier(0.4, 0, 0.2, 1) forwards; }
        @keyframes fade-out { from { opacity: 1; transform: scale(1); } to { opacity: 0; transform: scale(0.95); filter: blur(5px); } }
        @keyframes fade-in { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(0); } }

        body { 
            background: linear-gradient(-45deg, #0f0c29, #302b63, #24243e, #000000); 
            background-size: 400% 400%; 
            animation: gradientBG 15s ease infinite; 
            color: #eee; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; 
            padding-top: 70px; min-height: 100vh;
            -webkit-tap-highlight-color: transparent;
        }
        @keyframes gradientBG { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }

        .navbar-custom { background: rgba(20, 20, 30, 0.9); backdrop-filter: blur(20px); border-bottom: 1px solid rgba(255,255,255,0.05); }

        .feed-item {
            background: rgba(30, 30, 45, 0.4); 
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            padding: 20px;
            margin-bottom: 0;
            transition: background 0.2s ease, transform 0.1s ease;
            cursor: pointer;
            animation: listFadeIn 0.6s ease-out backwards;
        }
        .feed-item:active { background: rgba(50, 50, 70, 0.6); transform: scale(0.98); }
        @keyframes listFadeIn { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

        .feed-layout { display: flex; gap: 12px; }
        .feed-avatar { width: 44px; height: 44px; border-radius: 8px; object-fit: cover; border: 1px solid rgba(255,255,255,0.1); flex-shrink: 0; }
        .feed-content { flex-grow: 1; min-width: 0; }
        .feed-name { font-size: 16px; font-weight: bold; color: #8cb4f5; margin-bottom: 4px; }
        .feed-text { font-size: 15px; line-height: 1.5; color: #f0f0f0; margin-bottom: 8px; word-wrap: break-word; }
        
        .grid-9 { display: grid; gap: 4px; margin-top: 8px; max-width: 360px; }
        .grid-9[data-count="1"] { grid-template-columns: 1fr; }
        .grid-9[data-count="1"] img { max-height: 300px; object-fit: cover; border-radius: 6px; width: auto; max-width: 100%; }
        .grid-9[data-count="2"], .grid-9[data-count="4"] { grid-template-columns: repeat(2, 1fr); }
        .grid-9[data-count="3"], .grid-9[data-count="5"], .grid-9[data-count="6"], 
        .grid-9[data-count="7"], .grid-9[data-count="8"], .grid-9[data-count="9"] { grid-template-columns: repeat(3, 1fr); }
        .grid-img-item { width: 100%; aspect-ratio: 1/1; object-fit: cover; border-radius: 4px; background: #222; transition: opacity 0.2s; }

        .feed-video-player { width: 100%; max-height: 400px; display: block; background: #000; border-radius: 8px; margin-top: 8px; }

        .feed-footer { margin-top: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 12px; color: rgba(255,255,255,0.4); }
        .feed-actions { display: flex; gap: 20px; }
        .action-btn { background: transparent; border: none; color: rgba(255,255,255,0.6); font-size: 14px; cursor: pointer; display: flex; align-items: center; gap: 4px; padding: 5px 10px; border-radius: 20px; transition: transform 0.1s; }
        .action-btn:active { transform: scale(0.8); background: rgba(255,255,255,0.1); }
        .action-btn.liked { color: #ff0055; }
        .action-btn.liked i { font-weight: bold; animation: pop 0.3s; }
        @keyframes pop { 50% { transform: scale(1.4); } }

        #loading-indicator { text-align: center; padding: 20px; color: #888; display: none; }
        .fab-upload { position: fixed; bottom: 80px; right: 20px; width: 56px; height: 56px; border-radius: 50%; background: linear-gradient(135deg, #ff00cc, #333399); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 24px; box-shadow: 0 4px 20px rgba(0,0,0,0.6); cursor: pointer; z-index: 999; transition: transform 0.2s cubic-bezier(0.4, 0, 0.2, 1); }
        .fab-upload:active { transform: scale(0.9) rotate(90deg); }
        body.is-leaving { opacity: 0; transition: opacity 0.3s; }

        .glass-composer { background: rgba(30, 30, 45, 0.95); border: 1px solid rgba(255,255,255,0.1); border-radius: 16px; }
        .composer-textarea { background: transparent !important; border: none !important; color: #fff !important; font-size: 16px; resize: none; }
        .media-preview-container { margin-top: 10px; max-height: 200px; overflow-x: auto; white-space: nowrap; padding-bottom: 5px; display: none; }
        .preview-media-item { height: 100px; width: 100px; object-fit: cover; border-radius: 6px; margin-right: 8px; display: inline-block; }
        .preview-video-item { height: 150px; width: auto; border-radius: 6px; display: inline-block; }
        
        /* Overlay Link */
        .feed-click-overlay { position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 1; }
        .feed-layout { position: relative; pointer-events: none; }
        .feed-avatar, .feed-name, .feed-media-box, .feed-actions { position: relative; z-index: 2; pointer-events: auto; }
    </style>
</head>
<body>

    <nav class="navbar navbar-custom fixed-top px-3">
        <div class="container-fluid d-flex justify-content-between">
            <a href="index.php" class="navbar-brand text-white fw-bold"><i class="bi bi-camera-reels"></i> 绿帽社区</a>
            <div class="d-flex gap-3">
                <?php if(isset($_SESSION['uid'])): ?>
                    <a href="user.php" class="text-white text-decoration-none d-flex align-items-center gap-2" onclick="navigateTo('user.php', event)">
                        <img src="<?php echo $_SESSION['uavatar']; ?>" class="rounded-circle" width="32" height="32">
                    </a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-sm btn-outline-light rounded-pill" onclick="navigateTo('login.php', event)">登录</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-2 px-0">
        <div class="row g-0 justify-content-center">
            <div class="col-12 col-xl-8">
                
                <div id="feed-container">
                    <?php while($row = $posts->fetch_assoc()): ?>
                    <?php 
                        $time_text = date('m-d H:i', strtotime($row['created_at']));
                        $type = isset($row['type']) ? $row['type'] : 'text';
                        $video_url = isset($row['video_url']) ? $row['video_url'] : '';
                        $cover_url = isset($row['cover_url']) ? $row['cover_url'] : '';
                        $images = ($type == 'image' && $cover_url) ? explode(',', $cover_url) : [];
                        $detail_url = "tweet_detail.php?id=" . $row['id'];
                    ?>
                    <div class="feed-item" id="post-<?php echo $row['id']; ?>" style="position: relative;">
                        <a href="<?php echo $detail_url; ?>" class="feed-click-overlay"></a>

                        <div class="feed-layout">
                            <img src="<?php echo $row['avatar']; ?>" class="feed-avatar" onclick="event.stopPropagation(); location.href='profile.php?u=<?php echo $row['user_id']; ?>'">
                            <div class="feed-content">
                                <div class="feed-name" onclick="event.stopPropagation(); location.href='profile.php?u=<?php echo $row['user_id']; ?>'"><?php echo htmlspecialchars($row['username']); ?></div>
                                <?php if(!empty($row['content'])): ?>
                                <div class="feed-text"><?php echo nl2br(htmlspecialchars($row['content'])); ?></div>
                                <?php endif; ?>

                                <?php if($type == 'image' && count($images) > 0): ?>
                                    <div class="grid-9" data-count="<?php echo count($images); ?>">
                                        <?php foreach($images as $img): if(trim($img)): ?>
                                            <img src="<?php echo trim($img); ?>" class="grid-img-item" loading="lazy">
                                        <?php endif; endforeach; ?>
                                    </div>
                                <?php elseif($type == 'video' && !empty($video_url)): ?>
                                    <div class="feed-media-box">
                                        <video src="<?php echo $video_url; ?>" class="feed-video-player" controls preload="metadata" playsinline onclick="event.stopPropagation()"></video>
                                    </div>
                                <?php elseif($type == 'text' && !empty($cover_url)): ?>
                                    <div class="feed-media-box">
                                        <img src="<?php echo $cover_url; ?>" class="feed-img-full" loading="lazy">
                                    </div>
                                <?php endif; ?>

                                <div class="feed-footer">
                                    <span class="opacity-50"><?php echo $time_text; ?></span>
                                    <div class="feed-actions">
                                        <button class="action-btn" onclick="event.stopPropagation(); doLike(this, <?php echo $row['id']; ?>)">
                                            <i class="bi bi-heart<?php echo ($row['likes'] > 0) ? '-fill' : ''; ?>"></i> 
                                            <span class="like-count"><?php echo $row['likes'] ?: '赞'; ?></span>
                                        </button>
                                        <button class="action-btn" onclick="event.stopPropagation(); location.href='<?php echo $detail_url; ?>#comments'">
                                            <i class="bi bi-chat-dots"></i> <span>评论</span>
                                        </button>
                                        <button class="action-btn" onclick="event.stopPropagation(); doShare('<?php echo $detail_url; ?>')">
                                            <i class="bi bi-share"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>

                <div id="loading-indicator"><div class="spinner-border text-primary spinner-border-sm" role="status"></div> 加载中...</div>
                <div id="no-more-data" class="text-center py-4 text-muted" style="display:none;">到底了，没有更多内容了 ~</div>

            </div>
        </div>
    </div>

    <div class="fab-upload" onclick="checkUpload()"><i class="bi bi-plus-lg"></i></div>

    <div class="modal fade composer-modal" id="uploadModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-lg"> 
            <div class="modal-content glass-composer">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-white">创建动态</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body pt-2">
                    <form id="uploadForm">
                        <textarea name="content" class="form-control composer-textarea" rows="4" placeholder="分享新鲜事..." required></textarea>
                        <div id="mediaPreviewArea" class="media-preview-container">
                             <div class="preview-wrapper">
                                <button type="button" class="btn-close-preview" onclick="clearMediaSelection()"><i class="bi bi-x"></i></button>
                                <div id="previewContent" class="preview-scroll"></div>
                            </div>
                        </div>
                        <input type="file" id="hiddenFileInput" name="video_file[]" accept="image/*,video/mp4,video/quicktime" multiple style="display: none;" onchange="handleFileSelect(this)">
                        <input type="hidden" name="visibility" value="1">
                        <div class="d-flex align-items-center justify-content-between mt-3 pt-3 border-top border-secondary border-opacity-25">
                            <div class="d-flex gap-3">
                                <div class="tool-icon text-success" onclick="triggerFileSelect('image')"><i class="bi bi-image"></i></div>
                                <div class="tool-icon text-primary" onclick="triggerFileSelect('video')"><i class="bi bi-camera-video"></i></div>
                            </div>
                            <button type="submit" id="btnPub" class="btn btn-primary rounded-pill px-4 btn-sm fw-bold" style="background: linear-gradient(45deg, #ff00cc, #333399); border:none;">发布</button>
                        </div>
                        <div id="progressBox" class="progress mt-3" style="display:none;height:4px;"><div id="progressBar" class="progress-bar" style="width:0%"></div></div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
    <script>
        const isLogin = <?php echo isset($_SESSION['uid']) ? 'true' : 'false'; ?>;
        
        function navigateTo(url) {
            if (document.startViewTransition) {
                document.startViewTransition(() => { window.location.href = url; });
            } else {
                document.body.classList.add('is-leaving');
                setTimeout(() => { window.location.href = url; }, 200);
            }
        }

        function doLike(btn, pid) {
            if(!isLogin) { alert('请先登录'); return; }
            const icon = btn.querySelector('i');
            const countSpan = btn.querySelector('.like-count');
            const isLiked = icon.classList.contains('bi-heart-fill');
            let count = parseInt(countSpan.innerText) || 0;
            if(isLiked) { icon.className = 'bi bi-heart'; btn.classList.remove('liked'); count = Math.max(0, count - 1); } 
            else { icon.className = 'bi bi-heart-fill'; btn.classList.add('liked'); count++; }
            countSpan.innerText = count > 0 ? count : '赞';
            const fd = new FormData(); fd.append('action', 'like_post'); fd.append('pid', pid);
            fetch('action_ajax.php', { method: 'POST', body: fd });
        }

        function doShare(url) {
            const fullUrl = window.location.origin + '/' + url;
            if (navigator.share) { navigator.share({ title: '分享', url: fullUrl }); } 
            else { alert('请复制链接分享'); }
        }

        let page = 1; let isLoading = false; let hasMore = true;
        window.addEventListener('scroll', () => {
            if (window.innerHeight + window.scrollY >= document.body.offsetHeight - 200 && !isLoading && hasMore) { loadMoreData(); }
        });
        function loadMoreData() {
            isLoading = true; document.getElementById('loading-indicator').style.display = 'block';
            page++; 
            fetch('get_feed.php?page=' + page).then(r => r.text()).then(html => {
                if (html.trim() === '') { hasMore = false; document.getElementById('no-more-data').style.display = 'block'; } 
                else { document.getElementById('feed-container').insertAdjacentHTML('beforeend', html); }
                document.getElementById('loading-indicator').style.display = 'none'; isLoading = false;
            });
        }

        function checkUpload(){ if(!isLogin){alert('请先登录');return;} new bootstrap.Modal(document.getElementById('uploadModal')).show(); }
        const hiddenInput = document.getElementById('hiddenFileInput');
        const previewArea = document.getElementById('mediaPreviewArea');
        const previewContent = document.getElementById('previewContent');

        function triggerFileSelect(type) {
            hiddenInput.value = '';
            if (type === 'image') { hiddenInput.setAttribute('accept', 'image/*'); hiddenInput.setAttribute('multiple', 'multiple'); }
            else { hiddenInput.setAttribute('accept', 'video/mp4,video/quicktime'); hiddenInput.removeAttribute('multiple'); }
            hiddenInput.click();
        }

        function handleFileSelect(input) {
            if (!input.files || input.files.length === 0) return;
            previewContent.innerHTML = ''; previewArea.style.display = 'block';
            const count = Math.min(input.files.length, 9);
            for(let i=0; i<count; i++){
                const file = input.files[i];
                const url = URL.createObjectURL(file);
                if(file.type.startsWith('image/')) previewContent.insertAdjacentHTML('beforeend', `<img src="${url}" class="preview-media-item">`);
                else if(file.type.startsWith('video/')) previewContent.insertAdjacentHTML('beforeend', `<video src="${url}" class="preview-video-item" controls></video>`);
            }
        }
        function clearMediaSelection() { hiddenInput.value = ''; previewArea.style.display = 'none'; previewContent.innerHTML = ''; }

        // ★★★ 核心修改：上传成功后的提示逻辑 ★★★
        document.getElementById('uploadForm').addEventListener('submit', function(e){
            e.preventDefault(); 
            var fd = new FormData(this);
            document.getElementById('btnPub').disabled=true; 
            document.getElementById('progressBox').style.display='flex';
            var xhr = new XMLHttpRequest(); 
            xhr.open('POST', 'upload_ajax.php', true);
            xhr.upload.onprogress = function(e){ if(e.lengthComputable) document.getElementById('progressBar').style.width = Math.floor((e.loaded/e.total)*100)+'%'; };
            xhr.onload = function(){ 
                if(xhr.status==200) { 
                    try {
                        var res = JSON.parse(xhr.responseText);
                        // 统一弹窗提示，无论成功与否
                        alert(res.msg); 
                        if(res.code === 1) { 
                            // 点击确定后刷新
                            location.reload(); 
                        } else {
                            document.getElementById('btnPub').disabled=false;
                        }
                    } catch(e) { location.reload(); }
                } else { 
                    alert('网络错误，上传失败'); 
                    document.getElementById('btnPub').disabled=false; 
                } 
            };
            xhr.send(fd);
        });
    </script>
</body>
</html>