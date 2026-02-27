<?php
require_once 'load_config.php';  // 因为函数里要用 $db 和 $sys_conf

function generatePreviewFromM3u8($m3u8_url, $video_id, $site_domain) {
    global $db;

    // 临时目录和预览目录
    $temp_dir     = __DIR__ . '/temp/';
    $preview_dir  = __DIR__ . '/uploads/previews/';
    if (!is_dir($temp_dir))    mkdir($temp_dir, 0777, true);
    if (!is_dir($preview_dir)) mkdir($preview_dir, 0777, true);

    $temp_file    = $temp_dir . $video_id . '.ts';
    $preview_file = $preview_dir . $video_id . '.mp4';
    $preview_url  = rtrim($site_domain, '/') . '/uploads/previews/' . $video_id . '.mp4';

    // 如果已经生成过，直接更新数据库并返回
    if (file_exists($preview_file)) {
        $db->query("UPDATE videos SET vod_preview_url = '" . $db->real_escape_string($preview_url) . "' WHERE id = " . intval($video_id));
        return true;
    }

    // 下载前40秒（够生成10段预览）
    $cmd_download = sprintf(
        'ffmpeg -user_agent "Mozilla/5.0" -headers "Referer: %s" -i "%s" -t 40 -c copy -bsf:a aac_adtstoasc "%s" -y > /dev/null 2>&1',
        escapeshellarg($m3u8_url),
        escapeshellarg($m3u8_url),
        escapeshellarg($temp_file)
    );
    exec($cmd_download);

    if (!file_exists($temp_file) || filesize($temp_file) < 100 * 1024) {
        @unlink($temp_file);
        return false; // 下载失败（可能防盗链）
    }

    // 生成跳跃预览（10个1秒片段，间隔4秒）
    $cmd_preview = sprintf(
        'ffmpeg -i "%s" -filter_complex '
        . '"[0:v]trim=0:1,setpts=PTS-STARTPTS[v0];'
        . '[0:v]trim=4:5,setpts=PTS-STARTPTS[v1];'
        . '[0:v]trim=8:9,setpts=PTS-STARTPTS[v2];'
        . '[0:v]trim=12:13,setpts=PTS-STARTPTS[v3];'
        . '[0:v]trim=16:17,setpts=PTS-STARTPTS[v4];'
        . '[0:v]trim=20:21,setpts=PTS-STARTPTS[v5];'
        . '[0:v]trim=24:25,setpts=PTS-STARTPTS[v6];'
        . '[0:v]trim=28:29,setpts=PTS-STARTPTS[v7];'
        . '[0:v]trim=32:33,setpts=PTS-STARTPTS[v8];'
        . '[0:v]trim=36:37,setpts=PTS-STARTPTS[v9];'
        . '[v0][v1][v2][v3][v4][v5][v6][v7][v8][v9]concat=n=10:v=1:a=0[outv]" '
        . '-map "[outv]" -c:v libx264 -preset veryfast -crf 28 -movflags +faststart "%s" -y > /dev/null 2>&1 &',
        escapeshellarg($temp_file),
        escapeshellarg($preview_file)
    );

    exec($cmd_preview); // 后台运行，不阻塞采集

    // 清理临时文件
    @unlink($temp_file);

    // 更新数据库（等生成完刷新首页就能用）
    $db->query("UPDATE videos SET vod_preview_url = '" . $db->real_escape_string($preview_url) . "' WHERE id = " . intval($video_id));

    return true;
}
?>