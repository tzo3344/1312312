<?php
// login.php - 用户登录
session_start();
require_once 'load_config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim($_POST['username']);
    $p = trim($_POST['password']);
    
    $stmt = $db->prepare("SELECT id, username, password, avatar, is_vip FROM users WHERE username = ?");
    $stmt->bind_param("s", $u);
    $stmt->execute();
    $res = $stmt->get_result();
    
    if ($row = $res->fetch_assoc()) {
        if (password_verify($p, $row['password'])) {
            // 登录成功，写入 Session
            $_SESSION['uid'] = $row['id'];
            $_SESSION['uname'] = $row['username'];
            $_SESSION['uavatar'] = $row['avatar'];
            $_SESSION['is_vip'] = $row['is_vip'];
            header("Location: user.php"); exit;
        }
    }
    $error = "账号或密码错误";
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-bs-theme="dark">
<head>
    <title>登录 - 988社区</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.bootcdn.net/ajax/libs/twitter-bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* 动态背景 */
        body {
            margin: 0;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(-45deg, #0f0c29, #302b63, #24243e, #000000);
            background-size: 400% 400%;
            animation: gradientBG 15s ease infinite;
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #fff;
            overflow: hidden;
        }
        @keyframes gradientBG { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }

        /* 装饰背景球 */
        .bg-shape {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            z-index: -1;
            animation: float 10s infinite ease-in-out;
        }
        .shape-1 { width: 300px; height: 300px; background: #ff00cc; top: -50px; left: -50px; opacity: 0.4; }
        .shape-2 { width: 250px; height: 250px; background: #3333ff; bottom: -50px; right: -50px; opacity: 0.4; animation-delay: -5s; }
        @keyframes float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(20px); } }

        /* 登录卡片 */
        .auth-box {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            padding: 40px;
            border-radius: 20px;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);
            position: relative;
            overflow: hidden;
        }
        
        .auth-title { font-size: 28px; font-weight: 800; text-align: center; margin-bottom: 30px; letter-spacing: 1px; }
        .auth-title span { background: linear-gradient(45deg, #d900ff, #00d2ff); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }

        .form-control {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: #fff;
            padding: 12px 15px 12px 45px; /* Left padding for icon */
            border-radius: 10px;
            font-size: 15px;
            transition: 0.3s;
        }
        .form-control:focus {
            background: rgba(0, 0, 0, 0.5);
            border-color: #d900ff;
            box-shadow: 0 0 0 4px rgba(217, 0, 255, 0.1);
            color: #fff;
        }
        
        .input-group-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(255, 255, 255, 0.5);
            z-index: 5;
            pointer-events: none;
            transition: 0.3s;
        }
        
        .input-wrapper { position: relative; margin-bottom: 20px; }
        
        .btn-primary {
            background: linear-gradient(90deg, #d900ff, #6600ff);
            border: none;
            padding: 12px;
            font-weight: 600;
            letter-spacing: 1px;
            width: 100%;
            border-radius: 10px;
            font-size: 16px;
            margin-top: 10px;
            transition: all 0.3s;
            box-shadow: 0 5px 15px rgba(102, 0, 255, 0.3);
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 0, 255, 0.5);
            background: linear-gradient(90deg, #e011ff, #7722ff);
        }
        
        .btn-outline-light { border-color: rgba(255,255,255,0.2); color: #ccc; }
        .btn-outline-light:hover { background: rgba(255,255,255,0.1); border-color: #fff; color: #fff; }

        .footer-links { text-align: center; margin-top: 25px; font-size: 13px; color: rgba(255,255,255,0.5); }
        .footer-links a { color: rgba(255,255,255,0.8); text-decoration: none; transition: 0.2s; }
        .footer-links a:hover { color: #d900ff; }
    </style>
</head>
<body>
    <div class="bg-shape shape-1"></div>
    <div class="bg-shape shape-2"></div>

    <div class="auth-box">
        <!-- 登录面板 -->
        <div id="loginPanel">
            <div class="auth-title">欢迎回来 <span>988</span></div>
            
            <?php if(isset($_GET['msg']) && $_GET['msg']=='registered') echo "<div class='alert alert-success py-2 small bg-success bg-opacity-25 border-success text-success'><i class='bi bi-check-circle me-1'></i> 注册成功，请登录</div>"; ?>
            <?php if(isset($error)) echo "<div class='alert alert-danger py-2 small bg-danger bg-opacity-25 border-danger text-danger'><i class='bi bi-exclamation-circle me-1'></i> $error</div>"; ?>
            
            <form method="post">
                <div class="input-wrapper">
                    <i class="bi bi-person input-group-icon"></i>
                    <input type="text" name="username" class="form-control ps-5" placeholder="用户名 / 邮箱" required>
                </div>
                <div class="input-wrapper">
                    <i class="bi bi-lock input-group-icon"></i>
                    <input type="password" name="password" class="form-control ps-5" placeholder="密码" required>
                </div>
                
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="form-check">
                        <input class="form-check-input bg-dark border-secondary" type="checkbox" id="rememberMe">
                        <label class="form-check-label small text-muted" for="rememberMe">记住我</label>
                    </div>
                    <a href="javascript:;" onclick="togglePanel('reset')" class="small text-muted text-decoration-none">忘记密码?</a>
                </div>
                
                <button class="btn btn-primary">立即登录</button>
                
                <div class="footer-links">
                    还没有账号? <a href="register.php" class="fw-bold">立即注册</a>
                    <span class="mx-2">|</span>
                    <a href="index.php">返回首页</a>
                </div>
            </form>
        </div>

        <!-- 找回密码面板 -->
        <div id="resetPanel" style="display:none;">
            <div class="auth-title text-warning">重置密码</div>
            <div id="resetAlert" class="alert d-none py-2 small"></div>
            
            <form onsubmit="doReset(event)">
                <div class="input-wrapper">
                    <i class="bi bi-envelope input-group-icon"></i>
                    <input type="email" id="r_email" class="form-control ps-5" placeholder="请输入注册邮箱" required>
                </div>
                
                <div class="input-group mb-3">
                    <input type="text" id="r_code" class="form-control bg-dark text-light border-secondary" placeholder="验证码" required>
                    <button type="button" class="btn btn-outline-light" id="btnGetCode" onclick="sendResetCode()">获取验证码</button>
                </div>
                
                <div class="input-wrapper">
                    <i class="bi bi-key input-group-icon"></i>
                    <input type="password" id="r_pwd" class="form-control ps-5" placeholder="设置新密码" required>
                </div>
                
                <button class="btn btn-warning w-100 fw-bold py-2 mt-2">确认重置</button>
                
                <div class="footer-links">
                    <a href="javascript:;" onclick="togglePanel('login')"><i class="bi bi-arrow-left"></i> 返回登录</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        function togglePanel(type) {
            document.getElementById('loginPanel').style.display = type === 'login' ? 'block' : 'none';
            document.getElementById('resetPanel').style.display = type === 'reset' ? 'block' : 'none';
        }

        function showMsg(msg, type='danger') {
            const el = document.getElementById('resetAlert');
            el.className = `alert alert-${type} py-2 small`;
            el.innerText = msg;
            el.classList.remove('d-none');
        }

        function sendResetCode() {
            const email = document.getElementById('r_email').value;
            if(!email.includes('@')) return showMsg('请输入正确的邮箱');
            const btn = document.getElementById('btnGetCode');
            btn.disabled = true; btn.innerText = '发送中...';
            
            const fd = new FormData(); fd.append('action', 'send_reset_code'); fd.append('email', email);
            fetch('/auth_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{
                if(res.code===1) { showMsg(res.msg, 'success'); let t=60; const timer=setInterval(()=>{ t--; btn.innerText=`${t}s`; if(t<=0){clearInterval(timer);btn.disabled=false;btn.innerText='获取验证码';} },1000); }
                else { showMsg(res.msg); btn.disabled=false; btn.innerText='获取验证码'; }
            });
        }

        function doReset(e) {
            e.preventDefault();
            const fd = new FormData();
            fd.append('action', 'reset_password');
            fd.append('email', document.getElementById('r_email').value);
            fd.append('verify_code', document.getElementById('r_code').value);
            fd.append('password', document.getElementById('r_pwd').value);
            
            fetch('/auth_ajax.php', { method:'POST', body:fd }).then(r=>r.json()).then(res=>{
                if(res.code===1) { alert(res.msg); location.reload(); }
                else { showMsg(res.msg); }
            });
        }
    </script>
</body>
</html>