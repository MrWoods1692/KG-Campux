<?php
// 错误处理设置
ini_set('display_errors', 0);
error_reporting(E_ALL);

// 加载环境变量配置
function loadEnv($path) {
    $env = [];
    if (!file_exists($path)) {
        throw new Exception(".env文件不存在: {$path}");
    }
    
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $trimmedLine = trim($line);
        if (empty($trimmedLine) || strpos($trimmedLine, '#') === 0) {
            continue;
        }
        
        $delimiterPos = strpos($trimmedLine, '=');
        if ($delimiterPos === false) {
            continue;
        }
        
        $name = trim(substr($trimmedLine, 0, $delimiterPos));
        $value = trim(substr($trimmedLine, $delimiterPos + 1));
        $env[$name] = $value;
    }
    
    return $env;
}

// 从环境变量中提取所有管理员邮箱
function getAdminEmails($env) {
    $adminEmails = [];
    foreach ($env as $key => $value) {
        // 匹配ADMIN_{数字}_EMAIL格式的键
        if (preg_match('/^ADMIN_\d+_EMAIL$/', $key) && !empty($value)) {
            $adminEmails[] = strtolower($value);
        }
    }
    return $adminEmails;
}

// 数据库连接
function getDbConnection($env) {
    try {
        $dsn = sprintf(
            "mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4",
            $env['DB_HOST'] ?? 'localhost',
            $env['DB_PORT'] ?? 3306,
            $env['DB_DATABASE'] ?? ''
        );
        
        $conn = new PDO(
            $dsn,
            $env['DB_USERNAME'] ?? '',
            $env['DB_PASSWORD'] ?? '',
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
        
        return $conn;
    } catch (PDOException $e) {
        throw new Exception("数据库连接失败: " . $e->getMessage());
    }
}

// 从Cookie获取并验证用户邮箱
function getEmailFromCookie() {
    if (!isset($_COOKIE['user'])) {
        return null;
    }
    
    $decodedValue = urldecode($_COOKIE['user']);
    
    if (filter_var($decodedValue, FILTER_VALIDATE_EMAIL)) {
        return $decodedValue;
    }
    
    return null;
}

// 通过邮箱获取用户信息
function getUserByEmail($conn, $email) {
    if (!$conn || !$email) {
        return null;
    }
    
    try {
        $stmt = $conn->prepare("SELECT email, username, avatar, created_at FROM user WHERE email = :email LIMIT 1");
        $stmt->bindParam(':email', $email, PDO::PARAM_STR);
        $stmt->execute();
        
        return $stmt->fetch();
    } catch (PDOException $e) {
        throw new Exception("查询用户信息失败: " . $e->getMessage());
    }
}

// 主逻辑
try {
    $envFile = dirname(__FILE__) . '/../.env';
    $env = loadEnv($envFile);
    
    // 获取所有管理员邮箱
    $adminEmails = getAdminEmails($env);
    
    $conn = getDbConnection($env);
    
    $userEmail = getEmailFromCookie();
    
    $user = null;
    $isAdmin = false;
    if ($userEmail) {
        $user = getUserByEmail($conn, $userEmail);
        
        // 判断当前用户是否为管理员
        if ($user) {
            $isAdmin = in_array(strtolower($user['email']), $adminEmails);
        }
    }
    
    if (!$user) {
        if (isset($_COOKIE['user'])) {
            setcookie('user', '', time() - 3600, '/', $env['DOMAIN'] ?? '', isset($_SERVER['HTTPS']), true);
        }
        
        header('Location: ../');
        exit;
    }
    
    $firstChar = strtoupper(substr($user['username'], 0, 1));
    $joinDays = floor((time() - strtotime($user['created_at'])) / 86400);
    
} catch (Exception $e) {
    error_log('用户中心错误: ' . $e->getMessage() . ' 时间: ' . date('Y-m-d H:i:s'));
    
    die('<div style="text-align: center; padding: 20px; font-family: sans-serif; background-color: #f8fafc;">
            <div class="w-16 h-16 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fa fa-exclamation-triangle text-red-500 text-2xl"></i>
            </div>
            <h2 class="text-xl font-semibold text-gray-800 mb-2">系统错误</h2>
            <p class="text-gray-600 mb-4">无法加载用户中心，请稍后重试</p>
            <p><a href="../" class="text-primary hover:underline">返回登录页</a></p>
         </div>');
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <!-- 本地Tailwind CSS -->
    <script src="../js/tailwind.min.js"></script>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <!-- 本地Font Awesome -->
    <link href="../css/font-awesome.min.css" rel="stylesheet">
    
    <!-- 企业APP风格Tailwind配置 -->
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#165DFF',
                        secondary: '#0FC6C2',
                        success: '#00B42A',
                        warning: '#FF7D00',
                        danger: '#F53F3F',
                        purple: '#722ED1',
                        neutral: '#1D2129',
                        'neutral-light': '#4E5969',
                        'neutral-lighter': '#86909C',
                        'neutral-lightest': '#C9CDD4',
                        'bg-primary': '#F7F8FA',
                        'card-bg': '#FFFFFF',
                    },
                    fontFamily: {
                        sans: ['Inter', 'system-ui', 'sans-serif'],
                    },
                    boxShadow: {
                        'card': '0 4px 12px rgba(0, 0, 0, 0.05)',
                        'card-hover': '0 8px 24px rgba(0, 0, 0, 0.12)',
                        'button': '0 2px 6px rgba(22, 93, 255, 0.25)',
                        'button-hover': '0 4px 12px rgba(22, 93, 255, 0.35)',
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
            .app-card {
                @apply bg-card-bg rounded-xl shadow-card transition-all duration-300 hover:shadow-card-hover overflow-hidden;
            }
            .back-button {
                @apply fixed left-4 top-4 w-10 h-10 rounded-full bg-white shadow-button flex items-center justify-center text-primary hover:bg-primary hover:text-white transition-all duration-300 z-20;
            }
            .nav-item {
                @apply flex items-center p-4 rounded-lg transition-all duration-200 cursor-pointer;
            }
            .nav-item.active {
                @apply bg-primary/10 text-primary;
            }
            .nav-item:hover:not(.active) {
                @apply bg-gray-50;
            }
            .stat-card {
                @apply relative overflow-hidden rounded-lg p-4 transition-all duration-300 hover:translate-y-[-4px];
            }
            .stat-card::before {
                content: '';
                @apply absolute top-0 right-0 w-20 h-20 bg-primary/5 rounded-full -mr-10 -mt-10 transition-all duration-500;
            }
            .stat-card:hover::before {
                @apply w-32 h-32 bg-primary/10;
            }
        }
    </style>
</head>
<body class="bg-bg-primary font-sans text-neutral min-h-screen flex flex-col">
    <!-- 顶部背景装饰 -->
    <div class="absolute top-0 left-0 right-0 h-40 bg-gradient-to-b from-primary/5 to-transparent z-0"></div>
    
    <!-- 独立返回父目录按钮 -->
    <a href="../" class="back-button" aria-label="返回">
        <i class="fa fa-arrow-left"></i>
    </a>

    <!-- 主内容区 -->
    <main class="flex-grow container mx-auto px-4 py-6 pt-16 relative z-10">
        <!-- 用户信息头部 -->
        <div class="app-card mb-6 transform transition-all duration-500 hover:translate-y-[-2px]">
            <!-- 顶部渐变背景区 -->
            <div class="bg-gradient-to-r from-primary to-primary/80 p-6 text-white relative overflow-hidden">
                <!-- 背景装饰 -->
                <div class="absolute top-0 right-0 w-64 h-64 bg-white/5 rounded-full -mr-32 -mt-32"></div>
                <div class="absolute bottom-0 left-1/4 w-40 h-40 bg-white/5 rounded-full -ml-20 -mb-20"></div>
                
                <div class="flex items-center relative z-10">
                    <!-- 头像区域 -->
                    <div class="relative mr-4">
                        <?php if (!empty($user['avatar'])): ?>
                            <img src="<?= htmlspecialchars($user['avatar']) ?>" 
                                 alt="<?= htmlspecialchars($user['username']) ?>的头像"
                                 class="w-20 h-20 rounded-full object-cover border-2 border-white/30 ring-4 ring-white/10 transition-transform duration-500 hover:scale-105">
                        <?php else: ?>
                            <div class="w-20 h-20 rounded-full bg-white/20 flex items-center justify-center text-white text-3xl font-bold ring-4 ring-white/10 transition-all duration-500 hover:bg-white/30">
                                <?= $firstChar ?>
                            </div>
                        <?php endif; ?>
                        <span class="absolute bottom-0 right-0 w-5 h-5 bg-success rounded-full border-2 border-white animate-pulse"></span>
                    </div>
                    
                    <!-- 用户信息 -->
                    <div>
                        <h1 class="text-[clamp(1.25rem,3vw,1.75rem)] font-semibold mb-1 flex items-center">
                            <?= htmlspecialchars($user['username']) ?>
                            <?php if ($isAdmin): ?>
                                <span class="ml-2 text-xs bg-purple/80 px-2 py-0.5 rounded-full">管理</span>
                            <?php else: ?>
                                <span class="ml-2 text-xs bg-white/20 px-2 py-0.5 rounded-full">用户</span>
                            <?php endif; ?>
                        </h1>
                        <p class="text-white/80 text-sm flex items-center">
                            <i class="fa fa-envelope-o mr-1.5"></i>
                            <?= htmlspecialchars($user['email']) ?>
                        </p>
                    </div>
                </div>
            </div>
            
            <!-- 账户信息 -->
            <div class="p-5 grid grid-cols-3 gap-2 text-center border-t border-gray-50">
                <div class="stat-card">
                    <div class="text-neutral-light text-sm mb-1">注册时间</div>
                    <div class="text-neutral font-medium text-sm">
                        <?= date('Y-m-d', strtotime($user['created_at'])) ?>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="text-neutral-light text-sm mb-1">账户状态</div>
                    <div class="text-secondary font-medium text-sm flex items-center justify-center">
                        <i class="fa fa-check-circle mr-1"></i>正常
                    </div>
                </div>
                <div class="stat-card">
                    <div class="text-neutral-light text-sm mb-1">已加入</div>
                    <div class="text-neutral font-medium text-sm"><?= $joinDays ?>天</div>
                </div>
            </div>
        </div>
        
        <!-- 功能导航区 -->
        <div class="space-y-4 mb-6">
            <!-- 个人信息修改 -->
            <div class="app-card">
                <a href="../个人信息修改" class="nav-item w-full group">
                    <div class="w-12 h-12 rounded-md bg-primary/10 flex items-center justify-center text-primary mr-4 flex-shrink-0 transition-all duration-300 group-hover:bg-primary group-hover:text-white">
                        <i class="fa fa-user-circle-o text-xl"></i>
                    </div>
                    <div class="flex-grow text-left">
                        <div class="font-medium">个人信息修改</div>
                        <div class="text-neutral-lighter text-xs mt-0.5">更新您的个人资料</div>
                    </div>
                    <i class="fa fa-angle-right text-neutral-lighter transition-transform duration-300 group-hover:translate-x-1"></i>
                </a>
            </div>
            
            <?php if ($isAdmin): ?>
            <!-- 管理员专属功能 -->
            <div class="app-card">
                <a href="http://154.37.213.101:8848/" class="nav-item w-full group">
                    <div class="w-12 h-12 rounded-md bg-purple/10 flex items-center justify-center text-purple mr-4 flex-shrink-0 transition-all duration-300 group-hover:bg-purple group-hover:text-white">
                        <i class="fa fa-cogs text-xl"></i>
                    </div>
                    <div class="flex-grow text-left">
                        <div class="font-medium">系统管理</div>
                        <div class="text-neutral-lighter text-xs mt-0.5">系统面板</div>
                    </div>
                    <i class="fa fa-angle-right text-neutral-lighter transition-transform duration-300 group-hover:translate-x-1"></i>
                </a>
            </div>
            
            <div class="app-card">
                <a href="../admin/login.php" class="nav-item w-full group">
                    <div class="w-12 h-12 rounded-md bg-purple/10 flex items-center justify-center text-purple mr-4 flex-shrink-0 transition-all duration-300 group-hover:bg-purple group-hover:text-white">
                        <i class="fa fa-users text-xl"></i>
                    </div>
                    <div class="flex-grow text-left">
                        <div class="font-medium">用户管理</div>
                        <div class="text-neutral-lighter text-xs mt-0.5">管理系统所有用户</div>
                    </div>
                    <i class="fa fa-angle-right text-neutral-lighter transition-transform duration-300 group-hover:translate-x-1"></i>
                </a>
            </div>
            <?php endif; ?>
            
            <!-- 关于 -->
            <div class="app-card">
                <a href="../关于" class="nav-item w-full group">
                    <div class="w-12 h-12 rounded-md bg-purple-100 flex items-center justify-center text-purple-600 mr-4 flex-shrink-0 transition-all duration-300 group-hover:bg-purple-600 group-hover:text-white">
                        <i class="fa fa-info-circle text-xl"></i>
                    </div>
                    <div class="flex-grow text-left">
                        <div class="font-medium">关于</div>
                        <div class="text-neutral-lighter text-xs mt-0.5">应用版本信息和信息中心</div>
                    </div>
                    <i class="fa fa-angle-right text-neutral-lighter transition-transform duration-300 group-hover:translate-x-1"></i>
                </a>
            </div>
            
            <!-- 退出登录 -->
            <div class="app-card">
                <a href="logout.php" class="nav-item w-full text-danger group">
                    <div class="w-12 h-12 rounded-md bg-danger/10 flex items-center justify-center text-danger mr-4 flex-shrink-0 transition-all duration-300 group-hover:bg-danger group-hover:text-white">
                        <i class="fa fa-sign-out text-xl"></i>
                    </div>
                    <div class="flex-grow text-left">
                        <div class="font-medium">退出登录</div>
                        <div class="text-neutral-lighter text-xs mt-0.5">安全退出当前账户</div>
                    </div>
                    <i class="fa fa-angle-right transition-transform duration-300 group-hover:translate-x-1"></i>
                </a>
            </div>
        </div>
        
        <!-- 企业信息区 -->
        <div class="app-card p-4 text-center text-neutral-lighter text-xs opacity-80 hover:opacity-100 transition-opacity duration-300">
            <p class="flex items-center justify-center">
                <i class="fa fa-building-o mr-1.5"></i>
                KG-Campux © 2025 版权所有
            </p>
        </div>
    </main>

    <script>
        // 页面加载动画
        document.addEventListener('DOMContentLoaded', function() {
            // 添加页面进入动画
            const cards = document.querySelectorAll('.app-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(10px)';
                
                setTimeout(() => {
                    card.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, 100 + (index * 150));
            });
            
            // 返回按钮微交互
            const backButton = document.querySelector('.back-button');
            backButton.addEventListener('mousedown', () => {
                backButton.style.transform = 'scale(0.9)';
            });
            backButton.addEventListener('mouseup', () => {
                backButton.style.transform = 'scale(1)';
            });
            backButton.addEventListener('mouseleave', () => {
                backButton.style.transform = 'scale(1)';
            });
            
            // 为带图标的导航项添加数字提示标记
            const notificationItem = document.querySelector('.nav-item:nth-child(3)');
            if (notificationItem) {
                notificationItem.style.position = 'relative';
            }
        });
        
        // 导航项点击效果
        document.querySelectorAll('.nav-item').forEach(item => {
            item.addEventListener('click', function() {
                this.classList.add('bg-gray-100');
                setTimeout(() => {
                    this.classList.remove('bg-gray-100');
                }, 200);
            });
        });
        
        // 添加滚动效果
        window.addEventListener('scroll', function() {
            const scrollY = window.scrollY;
            const headerCards = document.querySelector('.app-card:first-child');
            
            if (scrollY > 20) {
                headerCards.classList.add('shadow-card-hover');
                headerCards.classList.remove('shadow-card');
            } else {
                headerCards.classList.remove('shadow-card-hover');
                headerCards.classList.add('shadow-card');
            }
        });
    </script>
</body>
</html>
