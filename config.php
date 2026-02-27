<?php
// config.php - 988资源站 核心配置

// 1. 数据库配置
$db_config = [
    'host' => '127.0.0.1',
    'user' => 'ziyuancaijiceshi',       // ★改这里
    'pass' => 'Tzo10192001', // ★改这里
    'name' => 'ziyuancaijiceshi'  // ★改这里
];

// 2. 上游资源站接口 (采集源)
$apis = [
    // 森林资源 (对应 slapibf)
    'senlin' => 'https://slapibf.com/api.php/provide/vod/?ac=detail', 
    
    // 百万资源 (对应 bwzyz)
    'baiwan' => 'https://api.bwzyz.com/api.php/provide/vod/at/json/?ac=detail',
];

// 3. 本地清洗接口 (用于 proxy.php 内部递归处理 M3U8)
$my_proxy = "https://www.988caobi.com/proxy.php?url=";

// 4. 播放器配置 (用于 api.php 输出给 CMS)
$player_code = "988player"; 
$player_domain = "https://ssexgirl.com/?url=";
