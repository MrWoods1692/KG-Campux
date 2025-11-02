<?php
// 启用输出缓冲，防止意外输出破坏JSON
ob_start();

session_start();
date_default_timezone_set('Asia/Shanghai');

// 加载环境变量
function loadEnv($path) {
    if (!file_exists($path)) {
        throw new Exception(".env file not found");
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }

        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);

        if (!array_key_exists($name, $_ENV)) {
            putenv("$name=$value");
            $_ENV[$name] = $value;
        }
    }
}

// 正常页面处理
try {
    // 加载环境变量
    loadEnv('../.env');
} catch (Exception $e) {
    die("配置文件加载失败: " . $e->getMessage());
}

// 数据库连接
$dbHost = $_ENV['DB_HOST'];
$dbName = $_ENV['DB_DATABASE'];
$dbUser = $_ENV['DB_USERNAME'];
$dbPass = $_ENV['DB_PASSWORD'];
$dbPort = $_ENV['DB_PORT'] ?? 3306;

try {
    $pdo = new PDO(
        "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    die("数据库连接失败: " . $e->getMessage());
}

// 检查用户是否已登录（通过cookie）
if (!isset($_COOKIE['user'])) {
    header('Location: ../');
    exit;
}

$currentEmail = $_COOKIE['user'];

// 获取当前用户信息
$stmt = $pdo->prepare("SELECT * FROM user WHERE email = :email");
$stmt->bindParam(':email', $currentEmail);
$stmt->execute();
$user = $stmt->fetch();

if (!$user) {
    die("用户不存在");
}

// 上传头像到图床
function uploadAvatar($file) {
    $apiUrl = $_ENV['IMAGE_BED_API'];
    
    $curl = curl_init();
    
    $postData = [
        'file' => new CURLFile($file['tmp_name'], $file['type'], $file['name'])
    ];
    
    curl_setopt_array($curl, [
        CURLOPT_URL => $apiUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postData,
    ]);
    
    $response = curl_exec($curl);
    curl_close($curl);
    
    $result = json_decode($response, true);
    
    if ($result && $result['errno'] == 0) {
        return $result['data']['url'];
    }
    
    return false;
}

// 处理表单提交
$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 处理用户名修改
    if (isset($_POST['update_username'])) {
        $newUsername = trim($_POST['username']);
        
        if (empty($newUsername)) {
            $errors[] = "用户名不能为空";
        } elseif (strlen($newUsername) < 2 || strlen($newUsername) > 50) {
            $errors[] = "用户名长度必须在2-50个字符之间";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE user SET username = :username WHERE email = :email");
                $stmt->bindParam(':username', $newUsername);
                $stmt->bindParam(':email', $currentEmail);
                $stmt->execute();
                $success = "用户名更新成功";
                $user['username'] = $newUsername; // 更新显示的用户名
            } catch (PDOException $e) {
                $errors[] = "更新用户名失败: " . $e->getMessage();
            }
        }
    }
    
    // 处理密码修改
    if (isset($_POST['update_password'])) {
        $currentPassword = $_POST['current_password'];
        $newPassword = $_POST['new_password'];
        $confirmPassword = $_POST['confirm_password'];
        
        // 验证当前密码
        if (!password_verify($currentPassword, $user['password'])) {
            $errors[] = "当前密码不正确";
        }
        
        // 验证新密码
        if (strlen($newPassword) < 8) {
            $errors[] = "新密码长度不能少于8个字符";
        }
        
        if ($newPassword !== $confirmPassword) {
            $errors[] = "两次输入的新密码不一致";
        }
        
        if (empty($errors)) {
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            try {
                $stmt = $pdo->prepare("UPDATE user SET password = :password WHERE email = :email");
                $stmt->bindParam(':password', $hashedPassword);
                $stmt->bindParam(':email', $currentEmail);
                $stmt->execute();
                $success = "密码更新成功";
            } catch (PDOException $e) {
                $errors[] = "更新密码失败: " . $e->getMessage();
            }
        }
    }
    
    // 处理头像上传
    if (isset($_POST['update_avatar']) && isset($_FILES['avatar']) && $_FILES['avatar']['error'] == UPLOAD_ERR_OK) {
        $file = $_FILES['avatar'];
        
        // 验证文件类型
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file['type'], $allowedTypes)) {
            $errors[] = "只允许上传JPG、PNG、GIF、WebP格式的图片";
        }
        
        // 验证文件大小（5MB）
        if ($file['size'] > 5 * 1024 * 1024) {
            $errors[] = "图片大小不能超过5MB";
        }
        
        if (empty($errors)) {
            $avatarUrl = uploadAvatar($file);
            
            if ($avatarUrl) {
                try {
                    $stmt = $pdo->prepare("UPDATE user SET avatar = :avatar WHERE email = :email");
                    $stmt->bindParam(':avatar', $avatarUrl);
                    $stmt->bindParam(':email', $currentEmail);
                    $stmt->execute();
                    $success = "头像更新成功";
                    $user['avatar'] = $avatarUrl; // 更新显示的头像
                } catch (PDOException $e) {
                    $errors[] = "更新头像失败: " . $e->getMessage();
                }
            } else {
                $errors[] = "头像上传失败，请重试";
            }
        }
    }
}

// 清除输出缓冲并发送内容
ob_end_flush();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="../js/tailwind.min.js"></script>
    <!-- 本地Tailwind CSS -->
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <!-- 本地Font Awesome -->
    <link href="../css/font-awesome.min.css" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#4338CA', // 更深的靛蓝色作为主色调
                        secondary: '#6366F1', // 辅助色
                        accent: '#10B981',    // 成功色
                        danger: '#EF4444',    // 错误色
                        neutral: {
                            50: '#F8FAFC',
                            100: '#F1F5F9',
                            200: '#E2E8F0',
                            300: '#CBD5E1',
                            400: '#94A3B8',
                            500: '#64748B',
                            600: '#475569',
                            700: '#334155',
                            800: '#1E293B',
                            900: '#0F172A',
                        }
                    },
                    fontFamily: {
                        inter: ['Inter', 'system-ui', 'sans-serif'],
                    },
                    boxShadow: {
                        'card': '0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.03)',
                        'card-hover': '0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04), 0 0 0 2px rgba(67, 56, 202, 0.1)',
                        'button': '0 4px 6px -1px rgba(67, 56, 202, 0.15), 0 2px 4px -1px rgba(67, 56, 202, 0.1)',
                        'notification': '0 4px 12px rgba(0, 0, 0, 0.08)',
                        'floating': '0 15px 35px rgba(67, 56, 202, 0.05), 0 5px 15px rgba(67, 56, 202, 0.03)',
                    }
                }
            }
        }
    </script>
    <style type="text/tailwindcss">
        @layer utilities {
            .content-auto {
                content-visibility: auto;
            }
            .text-gradient {
                @apply bg-clip-text text-transparent bg-gradient-to-r from-primary to-secondary;
            }
            .form-input {
                @apply w-full px-4 py-2.5 border border-neutral-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary transition-all duration-300;
            }
            .btn {
                @apply px-4 py-2.5 rounded-lg font-medium transition-all duration-300;
            }
            .btn-primary {
                @apply bg-gradient-to-r from-primary to-secondary text-white hover:opacity-90 focus:ring-4 focus:ring-primary/20 transform hover:-translate-y-0.5 active:translate-y-0 shadow-button hover:shadow-lg;
            }
            .btn-secondary {
                @apply bg-white border border-neutral-200 text-neutral-800 hover:bg-neutral-50 focus:ring-4 focus:ring-neutral-100 transform hover:-translate-y-0.5 active:translate-y-0 shadow-sm hover:shadow;
            }
            .btn-back {
                @apply inline-flex items-center gap-1.5 text-neutral-600 hover:text-primary transition-colors duration-300 px-3 py-1.5 rounded-md hover:bg-primary/5;
            }
            .card {
                @apply bg-white rounded-xl shadow-card overflow-hidden transition-all duration-500 hover:shadow-card-hover border border-neutral-100;
            }
            .notification {
                @apply relative overflow-hidden rounded-xl p-4 py-5 shadow-notification transition-all duration-500;
            }
            .notification::before {
                content: '';
                @apply absolute top-0 left-0 h-full w-1.5;
            }
            .notification-success {
                @apply bg-green-50 border border-green-100;
            }
            .notification-success::before {
                @apply bg-accent;
            }
            .notification-error {
                @apply bg-red-50 border border-red-100;
            }
            .notification-error::before {
                @apply bg-danger;
            }
            .fade-in {
                animation: fadeIn 0.6s ease-out forwards;
                opacity: 0;
            }
            .slide-up {
                animation: slideUp 0.5s ease-out forwards;
                transform: translateY(20px);
                opacity: 0;
            }
            .fade-out {
                animation: fadeOut 0.5s ease-in forwards;
            }
            .pulse-subtle {
                animation: pulseSubtle 2s infinite;
            }
            .scale-hover {
                @apply transition-transform duration-300 hover:scale-105;
            }
            .file-input-wrapper {
                @apply relative overflow-hidden btn btn-secondary cursor-pointer;
            }
            .file-input-wrapper input[type="file"] {
                @apply absolute inset-0 w-full h-full opacity-0 cursor-pointer;
            }
            .bg-pattern {
                background-color: #f8fafc;
                background-image:  radial-gradient(#e2e8f0 0.5px, transparent 0.5px), radial-gradient(#e2e8f0 0.5px, #f8fafc 0.5px);
                background-size: 20px 20px;
                background-position: 0 0,10px 10px;
            }
            .floating {
                animation: floating 6s ease-in-out infinite;
            }
            @keyframes fadeIn {
                from { opacity: 0; }
                to { opacity: 1; }
            }
            @keyframes slideUp {
                to {
                    transform: translateY(0);
                    opacity: 1;
                }
            }
            @keyframes fadeOut {
                from { opacity: 1; }
                to { opacity: 0; visibility: hidden; height: 0; margin: 0; padding: 0; overflow: hidden; }
            }
            @keyframes pulseSubtle {
                0%, 100% { opacity: 1; }
                50% { opacity: 0.8; }
            }
            @keyframes floating {
                0% { transform: translateY(0px); }
                50% { transform: translateY(-15px); }
                100% { transform: translateY(0px); }
            }
        }
    </style>
</head>
<body class="bg-pattern min-h-screen font-inter text-neutral-800">
    <!-- 装饰元素 -->
    <div class="fixed -top-20 -right-20 w-64 h-64 bg-primary/5 rounded-full blur-3xl floating z-0"></div>
    <div class="fixed -bottom-32 -left-32 w-80 h-80 bg-secondary/5 rounded-full blur-3xl z-0" style="animation: floating 7s ease-in-out infinite reverse"></div>
    
    <div class="container mx-auto px-4 py-6 sm:py-8 max-w-4xl relative z-10">
        <!-- 返回按钮 -->
        <div class="mb-6 fade-in" style="animation-delay: 0.1s">
            <a href="../个人/" class="btn-back group">
                <i class="fa fa-arrow-left transition-transform duration-300 group-hover:-translate-x-1"></i>
                <span>返回</span>
            </a>
        </div>
        
        <!-- 消息提示 -->
        <?php if (!empty($errors)): ?>
            <div id="error-message" class="notification notification-error mb-6 fade-in slide-up" style="animation-delay: 0.3s">
                <div class="flex items-start">
                    <div class="flex-shrink-0 mt-0.5">
                        <div class="w-8 h-8 rounded-full bg-danger/10 flex items-center justify-center text-danger">
                            <i class="fa fa-exclamation-circle"></i>
                        </div>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-red-800">操作失败</p>
                        <ul class="mt-2 text-sm text-red-700 space-y-1">
                            <?php foreach ($errors as $error): ?>
                                <li class="flex items-center"><i class="fa fa-times-circle mr-1.5 text-xs"></i><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <button onclick="document.getElementById('error-message').remove()" class="ml-auto text-neutral-400 hover:text-neutral-600 transition-colors">
                        <i class="fa fa-times"></i>
                    </button>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($success)): ?>
            <div id="success-message" class="notification notification-success mb-6 fade-in slide-up" style="animation-delay: 0.3s">
                <div class="flex items-start">
                    <div class="flex-shrink-0 mt-0.5">
                        <div class="w-8 h-8 rounded-full bg-accent/10 flex items-center justify-center text-accent">
                            <i class="fa fa-check-circle"></i>
                        </div>
                    </div>
                    <div class="ml-4">
                        <p class="text-sm font-medium text-green-800"><?php echo htmlspecialchars($success); ?></p>
                    </div>
                    <button onclick="document.getElementById('success-message').remove()" class="ml-auto text-neutral-400 hover:text-neutral-600 transition-colors">
                        <i class="fa fa-times"></i>
                    </button>
                </div>
            </div>
        <?php endif; ?>
        
        <div class="grid md:grid-cols-3 gap-6 lg:gap-8">
            <!-- 左侧：用户信息概览 -->
            <div class="md:col-span-1">
                <div class="card p-6 sticky top-5 fade-in slide-up" style="animation-delay: 0.4s">
                    <div class="flex flex-col items-center">
                        <div class="relative mb-5 group">
                            <div class="absolute inset-0 bg-gradient-to-r from-primary/20 to-secondary/20 rounded-full blur-md opacity-0 group-hover:opacity-100 transition-opacity duration-500"></div>
                            <img src="<?php echo htmlspecialchars($user['avatar'] ?? 'https://img20.360buyimg.com/openfeedback/jfs/t1/333273/23/18960/50426/68ddeebdF2c8893f9/ce436a7b5c19982d.jpg'); ?>" 
                                 alt="用户头像" 
                                 class="w-36 h-36 rounded-full object-cover border-4 border-white shadow-md transition-all duration-500 group-hover:scale-105">
                            <div class="absolute inset-0 bg-black/20 rounded-full opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center">
                                <span class="text-white text-sm font-medium bg-black/40 px-3 py-1 rounded-full">点击更换</span>
                            </div>
                        </div>
                        
                        <h2 class="text-xl font-bold text-neutral-800 mb-1.5"><?php echo htmlspecialchars($user['username']); ?></h2>
                        <p class="text-neutral-600 text-sm mb-4.5"><?php echo htmlspecialchars($user['email']); ?></p>
                        
                        <div class="w-full bg-neutral-100 rounded-full h-1.5 mb-4.5 overflow-hidden">
                            <div class="bg-gradient-to-r from-primary to-secondary h-full w-3/4"></div>
                        </div>
                        
                        <div class="w-full text-sm text-neutral-600 space-y-2.5">
                            <p class="flex items-center">
                                <i class="fa fa-calendar-o w-5 text-neutral-400"></i>
                                <span>注册于: <?php echo htmlspecialchars($user['created_at']); ?></span>
                            </p>
                        </div>
                        
                        <button onclick="document.getElementById('avatar-form').scrollIntoView({behavior: 'smooth'})" 
                                class="mt-6 w-full btn btn-secondary">
                            <i class="fa fa-upload mr-2"></i>修改头像
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- 右侧：修改表单 -->
            <div class="md:col-span-2 space-y-6">
                <!-- 用户名修改 -->
                <div class="card p-6 fade-in slide-up" style="animation-delay: 0.5s">
                    <h3 class="text-lg font-semibold text-neutral-800 mb-5 flex items-center">
                        <span class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary mr-3">
                            <i class="fa fa-user-circle"></i>
                        </span>
                        修改用户名
                    </h3>
                    <form method="post" class="space-y-5">
                        <div>
                            <label for="username" class="block text-sm font-medium text-neutral-700 mb-1.5">新用户名</label>
                            <input type="text" id="username" name="username" 
                                   value="<?php echo htmlspecialchars($user['username']); ?>" 
                                   class="form-input" 
                                   maxlength="50"
                                   required>
                            <p class="mt-1.5 text-xs text-neutral-500">
                                <i class="fa fa-info-circle mr-1"></i>用户名长度应在2-50个字符之间
                            </p>
                        </div>
                        <div class="pt-1 flex justify-end">
                            <button type="submit" name="update_username" class="btn btn-primary">
                                <i class="fa fa-save mr-2"></i>保存修改
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- 密码修改 -->
                <div class="card p-6 fade-in slide-up" style="animation-delay: 0.6s">
                    <h3 class="text-lg font-semibold text-neutral-800 mb-5 flex items-center">
                        <span class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary mr-3">
                            <i class="fa fa-lock"></i>
                        </span>
                        修改密码
                    </h3>
                    <form method="post" class="space-y-5">
                        <div>
                            <label for="current_password" class="block text-sm font-medium text-neutral-700 mb-1.5">当前密码</label>
                            <input type="password" id="current_password" name="current_password" 
                                   class="form-input" 
                                   required>
                        </div>
                        <div>
                            <label for="new_password" class="block text-sm font-medium text-neutral-700 mb-1.5">新密码</label>
                            <input type="password" id="new_password" name="new_password" 
                                   class="form-input" 
                                   minlength="8"
                                   required>
                            <p class="mt-1.5 text-xs text-neutral-500">
                                <i class="fa fa-info-circle mr-1"></i>密码长度不能少于8个字符，建议包含字母和数字
                            </p>
                        </div>
                        <div>
                            <label for="confirm_password" class="block text-sm font-medium text-neutral-700 mb-1.5">确认新密码</label>
                            <input type="password" id="confirm_password" name="confirm_password" 
                                   class="form-input" 
                                   required>
                            <p id="password-match-message" class="mt-1.5 text-xs hidden"></p>
                        </div>
                        <div class="pt-1 flex justify-end">
                            <button type="submit" name="update_password" class="btn btn-primary">
                                <i class="fa fa-save mr-2"></i>保存修改
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- 头像修改 -->
                <div id="avatar-form" class="card p-6 fade-in slide-up" style="animation-delay: 0.7s">
                    <h3 class="text-lg font-semibold text-neutral-800 mb-5 flex items-center">
                        <span class="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center text-primary mr-3">
                            <i class="fa fa-picture-o"></i>
                        </span>
                        修改头像
                    </h3>
                    <form method="post" enctype="multipart/form-data" class="space-y-5">
                        <div>
                            <label class="block text-sm font-medium text-neutral-700 mb-2.5">当前头像</label>
                            <div class="mb-4">
                                <img src="<?php echo htmlspecialchars($user['avatar'] ?? 'https://img20.360buyimg.com/openfeedback/jfs/t1/333273/23/18960/50426/68ddeebdF2c8893f9/ce436a7b5c19982d.jpg'); ?>" 
                                     alt="当前头像" 
                                     class="w-28 h-28 rounded-full object-cover border-2 border-neutral-100 transition-all duration-300 hover:scale-105">
                            </div>
                            <label for="avatar" class="block text-sm font-medium text-neutral-700 mb-1.5">选择新头像</label>
                            <div class="file-input-wrapper">
                                <i class="fa fa-folder-open mr-2"></i>
                                <span id="file-name-display">选择图片文件</span>
                                <input type="file" id="avatar" name="avatar" 
                                       accept="image/jpeg, image/png, image/gif, image/webp" 
                                       required>
                            </div>
                            <p class="mt-1.5 text-xs text-neutral-500">
                                <i class="fa fa-info-circle mr-1"></i>支持JPG、PNG、GIF、WebP格式，文件大小不超过5MB
                            </p>
                        </div>
                        <div class="pt-1 flex justify-end">
                            <button type="submit" name="update_avatar" class="btn btn-primary">
                                <i class="fa fa-upload mr-2"></i>上传并更新
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
    </div>

    <script>
        // 页面加载完成后初始化动画
        document.addEventListener('DOMContentLoaded', function() {
            // 为所有带动画类的元素设置交错动画
            const animatedElements = document.querySelectorAll('.fade-in, .slide-up');
            animatedElements.forEach((el, index) => {
                // 重置动画以确保每次刷新都能看到
                el.style.animation = 'none';
                el.offsetHeight; // 触发重绘
                const originalDelay = el.style.animationDelay || '0s';
                el.style.animationDelay = originalDelay;
                el.style.animation = '';
            });

            // 成功提示自动隐藏
            const successMessage = document.getElementById('success-message');
            if (successMessage) {
                setTimeout(() => {
                    successMessage.classList.add('fade-out');
                    // 移除元素以避免占据空间
                    setTimeout(() => {
                        successMessage.remove();
                    }, 500);
                }, 5000); // 5秒后自动隐藏
            }

            // 图片选择按钮显示文件名
            const fileInput = document.getElementById('avatar');
            const fileNameDisplay = document.getElementById('file-name-display');
            
            if (fileInput && fileNameDisplay) {
                fileInput.addEventListener('change', function() {
                    if (this.files && this.files[0]) {
                        fileNameDisplay.textContent = this.files[0].name;
                        // 添加选择成功的视觉反馈
                        fileNameDisplay.classList.add('text-accent');
                        setTimeout(() => {
                            fileNameDisplay.classList.remove('text-accent');
                        }, 1000);
                    } else {
                        fileNameDisplay.textContent = '选择图片文件';
                    }
                });
            }

            // 平滑滚动
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function(e) {
                    e.preventDefault();
                    const targetId = this.getAttribute('href');
                    if (targetId !== '#') {
                        document.querySelector(targetId).scrollIntoView({
                            behavior: 'smooth'
                        });
                    }
                });
            });

            // 页面滚动时添加视差效果
            window.addEventListener('scroll', function() {
                const scrollPosition = window.pageYOffset;
                const decorativeElements = document.querySelectorAll('.floating');
                
                decorativeElements.forEach((el, index) => {
                    const speed = (index + 1) * 0.02;
                    el.style.transform = `translateY(${scrollPosition * speed}px)`;
                });
            });
        });

        // 密码匹配验证
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            const submitBtn = document.querySelector('button[name="update_password"]');
            const messageElement = document.getElementById('password-match-message');
            
            if (newPassword !== confirmPassword && confirmPassword !== '') {
                this.setCustomValidity('两次输入的密码不一致');
                submitBtn.disabled = true;
                submitBtn.classList.add('opacity-70', 'cursor-not-allowed');
                messageElement.textContent = '⚠️ 两次输入的密码不一致';
                messageElement.className = 'mt-1.5 text-xs text-danger';
            } else if (confirmPassword !== '') {
                this.setCustomValidity('');
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-70', 'cursor-not-allowed');
                messageElement.textContent = '✓ 密码匹配';
                messageElement.className = 'mt-1.5 text-xs text-accent';
            } else {
                messageElement.className = 'mt-1.5 text-xs hidden';
            }
        });

        // 添加表单提交动画
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function() {
                const submitBtn = this.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<i class="fa fa-spinner fa-spin mr-2"></i>处理中...';
                    submitBtn.classList.add('pulse-subtle');
                }
            });
        });

        // 为输入框添加聚焦效果动画
        document.querySelectorAll('.form-input').forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.classList.add('scale-[1.01]');
                this.parentElement.style.transition = 'transform 0.3s ease';
            });
            
            input.addEventListener('blur', function() {
                this.parentElement.classList.remove('scale-[1.01]');
            });
        });
    </script>
</body>
</html>
