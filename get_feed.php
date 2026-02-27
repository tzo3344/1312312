<?php
// get_feed.php - V360.9 (修复跳转逻辑：视频去播放页，图文去推文页)
session_start();
require_once 'load_config.php'; 

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = 10; 
$offset = ($page - 1) * $limit;

// SQL 查询 
$sql = "SELECT p.*, u.username, u.avatar FROM user_posts p 
        LEFT JOIN users u ON p.user_id = u.id 
        WHERE p.status = 1 AND p.visibility = 1 
        ORDER BY p.id DESC LIMIT $offset, $limit";
$posts = $db->query($sql);

if ($posts->num_rows > 0):
    while($row = $posts->fetch_assoc()):
        $time_text = date('m月d日 H:i', strtotime($row['created_at']));
        
        // ==== 数据预处理：获取类型和地址 ====
        $type = isset($row['type']) ? $row['type'] : 'text';
        $video_url = isset($row['video_url']) ? $row['video_url'] : '';
        $cover_url = isset($row['cover_url']) ? $row['cover_url'] : '';

        // ==== 核心修改：跳转地址判断 (与主页保持一致) ====
        if ($type == 'video') {
            $target_url = "detail.php?id=" . $row['id'] . "&type=community";
        } else {
            $target_url = "tweet_detail.php?id=" . $row['id'];
        }
?>
    <div class="feed-item" onclick="location.href='<?php echo $target_url; ?>'">
        <div class="feed-layout">
            <img src="<?php echo $row['avatar']; ?>" class="feed-avatar" loading="lazy" onclick="event.stopPropagation(); location.href='profile.php?u=<?php echo $row['user_id']; ?>'">

            <div class="feed-content">
                <div class="feed-name" onclick="event.stopPropagation(); location.href='profile.php?u=<?php echo $row['user_id']; ?>'"><?php echo htmlspecialchars($row['username']); ?></div>
                
                <?php if(!empty($row['content'])): ?>
                <div class="feed-text"><?php echo nl2br(htmlspecialchars($row['content'])); ?></div>
                <?php endif; ?>

                <?php if($type == 'image' && !empty($cover_url)): ?>
                    <div class="feed-media-box">
                        <img src="<?php echo $cover_url; ?>" class="feed-img-full" loading="lazy">
                    </div>

                <?php elseif($type == 'video' && !empty($video_url)): ?>
                    <div class="feed-media-box">
                        <video src="<?php echo $video_url; ?>" class="feed-video-player" controls preload="metadata" style="width: 100%; max-height: 500px; display: block; background: #000;"></video>
                    </div>

                <?php elseif($type == 'text' && !empty($cover_url)): ?>
                    <div class="feed-media-box">
                        <img src="<?php echo $cover_url; ?>" class="feed-img-full" loading="lazy">
                    </div>
                <?php endif; ?>
                <div class="feed-footer">
                    <span class="opacity-50"><?php echo $time_text; ?></span>
                    <div class="feed-actions" onclick="event.stopPropagation()">
                        <button class="action-btn"><i class="bi bi-heart"></i></button>
                        <button class="action-btn"><i class="bi bi-chat-dots"></i></button>
                        <button class="action-btn"><i class="bi bi-share"></i></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php 
    endwhile;
else:
    echo ""; 
endif;
?>