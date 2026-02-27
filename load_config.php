<?php
// load_config.php - V2.0 (含动态采集源)
// 作用：统一从数据库读取所有配置，供全站使用

require_once 'config.php'; // 载入数据库账号密码

// ★★★ 修复：统一设置时区，确保每日播放次数在凌晨0点准确重置 ★★★
date_default_timezone_set('Asia/Shanghai');

// 连接数据库
$db = new mysqli($db_config['host'], $db_config['user'], $db_config['pass'], $db_config['name']);
if ($db->connect_error) {
    error_log("Database connection failed: " . $db->connect_error); // 记录日志
    die("系统维护中，请稍后访问"); // 用户友好提示
}
$db->set_charset("utf8mb4");
$db->query("SET time_zone = '+8:00'"); // ★★★ 修复：强制数据库使用北京时间，与PHP保持一致 ★★★

// 1. 读取系统配置 (KV)
$sys_conf = [];
$res = $db->query("SELECT * FROM system_config");
while($row = $res->fetch_assoc()) {
    $sys_conf[$row['config_key']] = $row['config_value'];
}

// 2. 定义全局变量
$my_domain = $sys_conf['site_domain'] ?? 'https://'.$_SERVER['HTTP_HOST'];
$player_domain = $sys_conf['player_domain'] ?? 'https://ssexgirl.com/?url=';
$player_code = $sys_conf['player_code'] ?? '988player';
$my_proxy = $my_domain . "/proxy.php?url=";

$api_json_url = $sys_conf['api_json_url'] ?? ($my_domain . "/api.php");
$api_xml_url  = $sys_conf['api_xml_url'] ?? ($my_domain . "/api.php?out=xml");

// 3. ★★★ 读取动态采集源 (替代 config.php 里的数组) ★★★
$apis = [];
$api_res = $db->query("SELECT * FROM source_apis ORDER BY id ASC");
while($row = $api_res->fetch_assoc()) {
    // 格式：['senlin' => 'http://...']
    $apis[$row['name']] = $row['url'];
}

// 如果数据库没数据，给个保底默认值 (防止报错)
if (empty($apis)) {
    $apis = [
        'default' => 'https://slapibf.com/api.php/provide/vod/?ac=detail'
    ];
}