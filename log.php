<?php
$time = date('Y-m-d H:i:s');
$ip = $_SERVER['REMOTE_ADDR'];
$ua = $_SERVER['HTTP_USER_AGENT'];
file_put_contents('access_test.txt', "[$time] IP:$ip UA:$ua \n", FILE_APPEND);
echo '{"code":1,"msg":"ok"}';
?>