<?php
session_start();
require 'config.php';

// 如果已登录，重定向到管理页面
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    
    if (empty($email) || empty($password)) {
        $error = '请输入邮箱和密码';
    } elseif (validateAdmin($email, $password, $admins)) {
        // 登录成功
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_email'] = $email;
        
        // 重定向到之前的页面或管理首页
        $redirect = $_GET['redirect'] ?? 'index.php';
        header("Location: $redirect");
        exit;
    } else {
        $error = '邮箱或密码不正确';
    }
}

// 获取上一页URL用于返回按钮
$previousPage = $_SERVER['HTTP_REFERER'] ?? '';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- 本地Tailwind CSS -->
    <script src="../js/tailwind.min.js"></script>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <!-- 本地Font Awesome -->
    <link href="../css/font-awesome.min.css" rel="stylesheet">
    
    <!-- 配置Tailwind自定义主题 -->
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#165DFF',
                        secondary: '#36CFC9',
                        neutral: '#F5F7FA',
                        dark: '#1D2129',
                    },
                    fontFamily: {
                        inter: ['Inter', 'system-ui', 'sans-serif'],
                    },
                }
            }
        }
    </script>
    
    <style type="text/tailwindcss">
        @layer utilities {
            .content-auto {
                content-visibility: auto;
            }
            .bg-gradient-primary {
                background: linear-gradient(135deg, #165DFF 0%, #0E42D2 100%);
            }
            .card-shadow {
                box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            }
            .input-focus {
                @apply focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none;
            }
        }
    </style>
</head>
<body class="font-inter bg-neutral min-h-screen flex items-center justify-center p-4 md:p-0">
    <div class="w-full max-w-md">
        <!-- 返回按钮 -->
        <?php if (!empty($previousPage)): ?>
        <div class="mb-6 text-center md:text-left">
            <a href="https://kg.campux.svip10.com.cn/%E4%B8%AA%E4%BA%BA/" class="inline-flex items-center text-gray-600 hover:text-primary transition-colors">
                <i class="fa fa-arrow-left mr-2"></i>
                <span class="hidden sm:inline">返回</span>
            </a>
        </div>
        <?php endif; ?>
        
        <!-- 登录卡片 -->
        <div class="bg-white rounded-2xl p-6 md:p-8 card-shadow transform transition-all duration-300 hover:shadow-lg">
            <div class="text-center mb-8">
                <h1 class="text-[clamp(1.5rem,3vw,2rem)] font-bold text-dark mb-2">管理员登录</h1>
                <p class="text-gray-500">请输入您的管理员账号和密码</p>
            </div>
            
            <?php if ($error): ?>
            <div class="bg-red-50 border border-red-200 text-red-600 px-4 py-3 rounded-lg mb-6 flex items-center">
                <i class="fa fa-exclamation-circle mr-2"></i>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
            <?php endif; ?>
            
            <form method="post" class="space-y-5">
                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700 mb-1">邮箱</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <i class="fa fa-envelope"></i>
                        </div>
                        <input type="email" id="email" name="email" 
                               class="w-full pl-10 pr-4 py-3 rounded-lg border border-gray-300 input-focus transition-all"
                               placeholder="请输入管理员邮箱" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                    </div>
                </div>
                
                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700 mb-1">密码</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <i class="fa fa-lock"></i>
                        </div>
                        <input type="password" id="password" name="password" 
                               class="w-full pl-10 pr-4 py-3 rounded-lg border border-gray-300 input-focus transition-all"
                               placeholder="请输入密码" required>
                    </div>
                </div>
                
                <button type="submit" 
                        class="w-full bg-gradient-primary text-white font-medium py-3 px-4 rounded-lg hover:opacity-95 transition-opacity transform hover:-translate-y-0.5 active:translate-y-0 duration-200 flex items-center justify-center">
                    <span>登录</span>
                    <i class="fa fa-sign-in ml-2"></i>
                </button>
            </form>
        </div>
        
        <div class="mt-6 text-center text-gray-500 text-sm">
            &copy; <?= date('Y') ?> KG-Campux
        </div>
    </div>
</body>
</html>
    