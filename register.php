<?php
// register.php - V360.6 安全加固版
session_start();
if (isset($_SESSION['uid'])) { header("Location: user.php"); exit; }
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <title>加入 988 CAOBI - 资源社区</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* 动态背景 */
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #0f0c29, #302b63, #24243e);
            background-size: 400% 400%;
            animation: gradientBG 15s ease infinite;
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #e0e0e0;
            padding: 20px;
        }
        @keyframes gradientBG { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }

        /* 装饰背景球 */
        .bg-shape {
            position: fixed;
            border-radius: 50%;
            filter: blur(90px);
            z-index: -1;
            animation: float 12s infinite ease-in-out;
        }
        .shape-1 { width: 400px; height: 400px; background: #6600ff; top: -100px; right: -100px; opacity: 0.3; }
        .shape-2 { width: 300px; height: 300px; background: #ff00cc; bottom: -50px; left: -50px; opacity: 0.3; animation-delay: -6s; }
        @keyframes float { 0%, 100% { transform: translate(0, 0); } 50% { transform: translate(30px, 30px); } }

        .reg-box {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(25px);
            -webkit-backdrop-filter: blur(25px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            padding: 40px;
            border-radius: 24px;
            width: 100%;
            max-width: 450px;
            box-shadow: 0 30px 60px rgba(0,0,0,0.4);
            position: relative;
        }
        
        .brand { font-size: 32px; font-weight: 900; text-align: center; margin-bottom: 30px; letter-spacing: -1px; color: #fff; }
        .text-purple { background: linear-gradient(to right, #d900ff, #00d2ff); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        
        .form-label { font-size: 13px; color: rgba(255,255,255,0.6); margin-bottom: 6px; font-weight: 500; }
        
        .form-control {
            background: rgba(0,0,0,0.3);
            border: 1px solid rgba(255,255,255,0.1);
            color: #fff;
            border-radius: 12px;
            padding: 12px 15px;
            font-size: 15px;
            transition: 0.3s;
        }
        .form-control:focus {
            background: rgba(0,0,0,0.5);
            border-color: #d900ff;
            box-shadow: 0 0 0 4px rgba(217, 0, 255, 0.15);
            color: #fff;
        }
        
        .btn-reg {
            background: linear-gradient(90deg, #6600ff, #d900ff);
            border: none;
            color: #fff;
            padding: 14px;
            border-radius: 12px;
            font-weight: 700;
            width: 100%;
            font-size: 16px;
            margin-top: 10px;
            transition: 0.3s;
            box-shadow: 0 5px 20px rgba(102, 0, 255, 0.4);
        }
        .btn-reg:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(102, 0, 255, 0.6);
            background: linear-gradient(90deg, #7722ff, #e011ff);
        }
        
        .btn-code {
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.1);
            color: #fff;
            font-size: 13px;
            border-radius: 0 12px 12px 0;
            padding: 0 20px;
            transition: 0.3s;
        }
        .btn-code:hover { background: rgba(255,255,255,0.2); }
        
        .ip-tip {
            font-size: 12px;
            color: rgba(255, 100, 100, 0.8);
            text-align: center;
            margin-top: 20px;
            background: rgba(255, 0, 0, 0.1);
            padding: 8px;
            border-radius: 8px;
        }
        
        .footer-text { text-align: center; margin-top: 25px; font-size: 14px; color: rgba(255,255,255,0.5); }
        .footer-text a { color: #fff; text-decoration: none; font-weight: 600; transition: 0.2s; }
        .footer-text a:hover { color: #d900ff; }
    </style>
</head>
<body>

    <div class="bg-shape shape-1"></div>
    <div class="bg-shape shape-2"></div>

<div class="reg-box">
    <div class="brand">⚡ 988 <span class="text-purple">CAOBI</span></div>
    
    <div id="alertBox" class="alert d-none py-2 small rounded-3"></div>

    <form id="regForm">
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">用户名</label>
                <input type="text" name="username" class="form-control" placeholder="仅限字母和数字" required>
            </div>

            <div class="col-12">
                <label class="form-label">电子邮箱</label>
                <div class="input-group">
                    <input type="email" name="email" id="email" class="form-control" style="border-radius: 12px 0 0 12px;" placeholder="用于接收验证码" required>
                    <button type="button" class="btn btn-code" id="btnSend" onclick="sendEmailCode()">发送验证码</button>
                </div>
            </div>

            <div class="col-12">
                <label class="form-label">验证码</label>
                <input type="text" name="vercode" class="form-control" placeholder="请输入6位数字" required>
            </div>

            <div class="col-6">
                <label class="form-label">设置密码</label>
                <input type="password" name="password" class="form-control" required>
            </div>

            <div class="col-6">
                <label class="form-label">确认密码</label>
                <input type="password" name="repassword" class="form-control" required>
            </div>
        </div>

        <div class="mt-4">
            <button type="submit" class="btn-reg" id="regBtn">立即注册</button>
        </div>
        
        <div class="ip-tip"><i class="bi bi-shield-lock"></i> 安全提示：同一个 IP 地址只能注册一个用户</div>

        <div class="footer-text">
            已有账号? <a href="login.php">去登录</a>
        </div>
    </form>
</div>

<script>
    const alertBox = document.getElementById('alertBox');
    
    function msg(text, type='danger') {
        alertBox.className = `alert alert-${type} py-2 small`;
        alertBox.innerText = text;
        alertBox.classList.remove('d-none');
    }

    // 1. 发送验证码逻辑
    function sendEmailCode() {
        const email = document.getElementById('email').value;
        if(!email.includes('@')) return msg('请填写正确的邮箱');
        
        const btn = document.getElementById('btnSend');
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'send_code');
        fd.append('email', email);

        fetch('/auth_ajax.php', { method:'POST', body:fd })
        .then(r=>r.json()).then(res=>{
            if(res.code === 1) {
                msg('验证码已发送，请检查邮箱', 'success');
                let count = 60;
                let timer = setInterval(()=>{
                    count--; btn.innerText = count + 's';
                    if(count <= 0) { clearInterval(timer); btn.disabled = false; btn.innerText = '重发验证码'; }
                }, 1000);
            } else {
                msg(res.msg); btn.disabled = false;
            }
        });
    }

    // 2. 注册提交逻辑
    document.getElementById('regForm').onsubmit = function(e) {
        e.preventDefault();
        const fd = new FormData(this);
        fd.append('action', 'register');

        // 前端简单校验
        if(fd.get('password') !== fd.get('repassword')) return msg('两次输入的密码不一致');
        if(/[^a-zA-Z0-9]/.test(fd.get('username'))) return msg('用户名只能是英文或数字');

        const btn = document.getElementById('regBtn');
        btn.disabled = true; btn.innerText = '正在校验后台数据...';

        fetch('/auth_ajax.php', { method:'POST', body:fd })
        .then(r=>r.json()).then(res=>{
            if(res.code === 1) {
                msg('注册成功！正在跳转...', 'success');
                setTimeout(()=> location.href='user.php', 1500);
            } else {
                msg(res.msg); btn.disabled = false; btn.innerText = '立即注册';
            }
        }).catch(e=>{
            msg('服务器连接失败，请检查网络');
            btn.disabled = false;
        });
    };
</script>
</body>
</html>