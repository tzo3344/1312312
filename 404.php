<?php http_response_code(404); ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - 页面迷路了 | 988CAOBI</title>
    <link href="https://cdn.bootcdn.net/ajax/libs/bootstrap-icons/1.10.0/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            margin: 0;
            padding: 0;
            height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: linear-gradient(-45deg, #050505, #1a0b2e, #0f172a, #000000);
            background-size: 400% 400%;
            animation: deepBreath 12s ease infinite;
            color: #fff;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            text-align: center;
            overflow: hidden;
        }

        @keyframes deepBreath { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }

        .error-code {
            font-size: 120px;
            font-weight: 900;
            line-height: 1;
            background: linear-gradient(to right, #ff00cc, #6600ff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-shadow: 0 0 30px rgba(102, 0, 255, 0.3);
            margin-bottom: 20px;
        }

        .error-msg {
            font-size: 24px;
            margin-bottom: 10px;
            color: #e2e8f0;
        }

        .sub-msg {
            color: #888;
            font-size: 14px;
            margin-bottom: 40px;
        }

        .countdown-box {
            background: rgba(255, 255, 255, 0.05);
            padding: 15px 30px;
            border-radius: 50px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            font-size: 15px;
            color: #ccc;
        }

        .seconds {
            color: #fca311;
            font-weight: bold;
            font-size: 18px;
            margin: 0 5px;
        }

        .home-btn {
            margin-top: 30px;
            padding: 12px 40px;
            border-radius: 50px;
            background: #6600ff;
            color: #fff;
            text-decoration: none;
            font-weight: bold;
            transition: 0.3s;
            display: inline-block;
            box-shadow: 0 5px 20px rgba(102, 0, 255, 0.4);
        }

        .home-btn:hover {
            background: #7a1aff;
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(102, 0, 255, 0.6);
        }
    </style>
</head>
<body>

    <div class="error-code">404</div>
    <div class="error-msg">哎呀，页面找不到了</div>
    <div class="sub-msg">可能是链接已失效，或者是您输入的地址有误。</div>

    <div class="countdown-box">
        <i class="bi bi-hourglass-split"></i> 系统将在 <span class="seconds" id="timer">5</span> 秒后自动返回首页
    </div>

    <a href="/" class="home-btn">立即返回首页</a>

    <script>
        // 倒计时逻辑
        let timeLeft = 5;
        const timerElement = document.getElementById('timer');
        
        const countdown = setInterval(() => {
            timeLeft--;
            timerElement.textContent = timeLeft;
            
            if (timeLeft <= 0) {
                clearInterval(countdown);
                window.location.href = '/'; // 跳转回首页
            }
        }, 1000);
    </script>

</body>
</html>