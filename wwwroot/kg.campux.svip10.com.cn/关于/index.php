<?php
declare(strict_types=1);
// 启用严格类型检查，符合PHP8.3最佳实践

// 配置信息集中管理
const APP_CONFIG = [
    'version' => '1.0.1',
    'site_name' => '校园墙',
    'site_start_time' => '2025-10-01 11:48:00',
    'server_start_time' => '2025-02-07 11:04:00',
    'copyright' => '© KG-Campux',
    'tech_stack' => [
        'Rust', 'PHP', 'NGINX', 'JavaScript', 
        'Tailwind CSS', 'MySQL', 'JSON', 'Shell',
        'Java'
    ],
    'navigation' => [
        ['name' => '隐私政策', 'url' => './隐私政策', 'icon' => 'fa-shield'],
        ['name' => '用户协议', 'url' => './用户协议', 'icon' => 'fa-file-text-o'],
        ['name' => '开源协议', 'url' => './开源协议', 'icon' => 'fa-code'],
        ['name' => '联系我们', 'url' => '../联系我们/', 'icon' => 'fa-envelope'],
        ['name' => '帮助', 'url' => '../帮助/', 'icon' => 'fa-question-circle'],
        ['name' => '官网', 'url' => './官网/', 'icon' => 'fa-home']
    ]
];

// 计算运行时间
$getUptimeSeconds = function(string $startTime): int {
    return time() - strtotime($startTime);
};

// 格式化时间函数
$formatUptime = function(int $seconds): string {
    $days = (int)floor($seconds / 86400);
    $seconds %= 86400;
    $hours = (int)floor($seconds / 3600);
    $seconds %= 3600;
    $minutes = (int)floor($seconds / 60);
    $seconds %= 60;
    
    return "{$days} 天 {$hours} 时 {$minutes} 分 {$seconds} 秒";
};

// 预计算运行时间
$siteUptimeSeconds = $getUptimeSeconds(APP_CONFIG['site_start_time']);
$serverUptimeSeconds = $getUptimeSeconds(APP_CONFIG['server_start_time']);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo APP_CONFIG['site_name']; ?></title>
    <script src="../js/tailwind.min.js"></script>
    <!-- 本地Tailwind CSS -->
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <!-- 本地Font Awesome -->
    <link href="../css/font-awesome.min.css" rel="stylesheet">
    
    <!-- Tailwind 配置 -->
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#5B21B6', // 深紫色主色调
                        secondary: '#10B981', // 绿色辅助色
                        accent: '#EC4899',    // 粉色强调色
                        neutral: '#F5F7FF',   // 浅紫色背景
                    },
                    fontFamily: {
                        sans: ['Inter', 'system-ui', 'sans-serif'],
                    },
                    boxShadow: {
                        'card': '0 8px 24px rgba(91, 33, 182, 0.06)',
                        'card-hover': '0 12px 32px rgba(91, 33, 182, 0.12)',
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
            .tech-bubble {
                @apply bg-primary/10 text-primary px-3 py-1.5 rounded-full text-sm font-medium 
                       inline-block m-1.5 hover:bg-primary/20 transition-all duration-300 
                       hover:scale-105 hover:shadow-md;
            }
            .nav-list-item {
                @apply flex items-center gap-3 p-4 bg-white rounded-xl mb-3 shadow-card 
                       hover:shadow-card-hover transition-all duration-300 
                       border-l-4 border-transparent hover:border-primary 
                       hover:-translate-y-0.5 overflow-hidden relative;
            }
            .nav-list-item::after {
                content: '';
                @apply absolute inset-0 bg-primary/5 scale-x-0 transition-transform duration-300 origin-left;
            }
            .nav-list-item:hover::after {
                @apply scale-x-100;
            }
            .uptime-card {
                @apply p-5 bg-white rounded-xl shadow-card 
                       hover:shadow-card-hover transition-all duration-300 
                       hover:-translate-y-0.5;
            }
            .section-title {
                @apply text-xl font-semibold text-gray-800 mb-4 pl-1 
                       flex items-center before:content-[''] before:w-1 before:h-5 
                       before:bg-primary before:mr-2;
            }
            .version-badge {
                @apply bg-accent text-white text-sm font-bold px-3 py-1 rounded-full 
                       absolute -top-3 -right-3 shadow-md transform hover:scale-110 
                       transition-transform duration-300 z-10;
            }
            .gradient-bg {
                @apply bg-gradient-to-br from-primary to-purple-600;
            }
            .animate-in {
                animation: fadeInUp 0.6s ease-out forwards;
            }
            .pulse-effect {
                animation: pulse 3s infinite;
            }
            .chevron-transition {
                @apply transition-all duration-300;
            }
            .nav-list-item:hover .chevron-transition {
                @apply text-primary scale-110;
            }
            @keyframes fadeInUp {
                from {
                    opacity: 0;
                    transform: translateY(15px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            @keyframes pulse {
                0%, 100% {
                    box-shadow: 0 0 0 0 rgba(91, 33, 182, 0.4);
                }
                50% {
                    box-shadow: 0 0 0 10px rgba(91, 33, 182, 0);
                }
            }
        }
    </style>
    
    <script>
        // 页面加载完成后初始化
        document.addEventListener('DOMContentLoaded', () => {
            // 确保无横向滚动
            preventHorizontalScroll();
            
            // 初始化滚动动画
            initScrollAnimations();
            
            // 初始化运行时间更新
            initUptimeUpdater(
                <?php echo strtotime(APP_CONFIG['site_start_time']); ?>,
                <?php echo strtotime(APP_CONFIG['server_start_time']); ?>
            );
        });
        
        // 防止横向滚动
        function preventHorizontalScroll() {
            document.body.style.overflowX = 'hidden';
            
            // 监听窗口大小变化，确保始终无横向滚动
            window.addEventListener('resize', () => {
                document.body.style.overflowX = 'hidden';
                // 确保内容不超出视口宽度
                document.querySelectorAll('*').forEach(el => {
                    if (el.offsetWidth > window.innerWidth) {
                        el.style.maxWidth = '100%';
                    }
                });
            });
        }
        
        // 初始化滚动动画
        function initScrollAnimations() {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry, index) => {
                    if (entry.isIntersecting && !entry.target.classList.contains('animated')) {
                        // 添加延迟以创建序列动画效果
                        setTimeout(() => {
                            entry.target.classList.add('animate-in', 'animated');
                        }, index * 100);
                    }
                });
            }, { threshold: 0.1 });
            
            document.querySelectorAll('.animate-on-scroll').forEach(el => {
                observer.observe(el);
            });
        }
        
        // 初始化运行时间更新器
        function initUptimeUpdater(siteStartTime, serverStartTime) {
            // 格式化时间显示
            const formatUptime = (seconds) => {
                const days = Math.floor(seconds / 86400);
                seconds %= 86400;
                const hours = Math.floor(seconds / 3600);
                seconds %= 3600;
                const minutes = Math.floor(seconds / 60);
                seconds %= 60;
                
                return `${days} 天 ${hours} 时 ${minutes} 分 ${seconds} 秒`;
            };
            
            // 更新时间显示
            const updateUptime = () => {
                const now = Date.now() / 1000;
                
                // 更新网站运行时间
                const siteDiff = Math.floor(now - siteStartTime);
                document.getElementById('site-uptime').textContent = formatUptime(siteDiff);
                
                // 更新服务器运行时间
                const serverDiff = Math.floor(now - serverStartTime);
                document.getElementById('server-uptime').textContent = formatUptime(serverDiff);
                
                requestAnimationFrame(() => {
                    setTimeout(updateUptime, 1000);
                });
            };
            
            // 启动更新
            updateUptime();
        }
    </script>
</head>
<body class="bg-gradient-to-b from-neutral to-white min-h-screen font-sans pb-6 text-gray-800 overflow-x-hidden">
    <!-- 返回按钮 - 固定在左上角 -->
    <a href="../个人/" class="fixed top-6 left-5 z-50 bg-white/90 backdrop-blur-sm text-gray-700 hover:text-primary 
                         p-2.5 rounded-full shadow-md transition-all duration-300
                         hover:shadow-lg hover:-translate-y-0.5">
        <i class="fa fa-arrow-left text-xl"></i>
    </a>
    
    <!-- 主内容区 - 确保不超出屏幕宽度 -->
    <main class="container mx-auto px-5 pt-20 pb-4 max-w-md">
        <!-- Logo和标题区域 -->
        <div class="flex flex-col items-center justify-center my-8 relative animate-on-scroll">
            <!-- 圆形Logo -->
            <div class="relative w-44 h-44 rounded-full gradient-bg 
                        flex items-center justify-center shadow-lg overflow-hidden
                        transform hover:scale-105 transition-transform duration-500 pulse-effect">
                <!-- Logo装饰环 -->
                <div class="absolute inset-2 rounded-full border-2 border-white/30"></div>
                
                <!-- Logo图片 -->
                <img src="../main/images/logo.png" alt="<?php echo APP_CONFIG['site_name']; ?>logo" 
                     class="w-3/4 h-3/4 object-cover rounded-full">
                
                <!-- 版本号徽章 - 突出显示 -->
                <div class="version-badge">v<?php echo APP_CONFIG['version']; ?></div>
            </div>
            
            <!-- 标题文字 -->
            <h1 class="text-[clamp(2.2rem,8vw,3.8rem)] font-bold text-gray-800 mt-6 text-center
                      tracking-tight">
                <?php echo APP_CONFIG['site_name']; ?>
            </h1>
            
            <!-- 装饰下划线 -->
            <div class="w-24 h-1 bg-gradient-to-r from-primary to-transparent mt-2 rounded-full"></div>
        </div>
        
        <!-- 导航列表 -->
        <section class="mb-8 animate-on-scroll">
            <h2 class="section-title">
                <i class="fa fa-list-ul text-primary mr-2"></i>
                导航菜单
            </h2>
            <ul class="w-full">
                <?php foreach (APP_CONFIG['navigation'] as $item): ?>
                    <li>
                        <a href="<?php echo htmlspecialchars($item['url']); ?>" class="nav-list-item">
                            <i class="fa <?php echo htmlspecialchars($item['icon']); ?> text-xl text-primary w-8 text-center z-10"></i>
                            <span class="text-gray-800 font-medium z-10"><?php echo htmlspecialchars($item['name']); ?></span>
                            <i class="fa fa-chevron-right text-gray-400 ml-auto chevron-transition z-10"></i>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        
        <!-- 运行时间卡片 -->
        <section class="mb-8 animate-on-scroll">
            <h2 class="section-title">
                <i class="fa fa-clock-o text-secondary mr-2"></i>
                运行时间
            </h2>
            <div class="space-y-4">
                <div class="uptime-card">
                    <div class="absolute -right-10 -top-10 w-32 h-32 bg-secondary/5 rounded-full"></div>
                    <h3 class="font-medium text-gray-700 mb-2 flex items-center relative z-10">
                        <i class="fa fa-globe text-secondary mr-2"></i>网站已运行
                    </h3>
                    <p id="site-uptime" class="text-xl font-mono text-secondary my-3 font-medium relative z-10">
                        <?php echo $formatUptime($siteUptimeSeconds); ?>
                    </p>
                    <p class="text-sm text-gray-500 relative z-10">自 <?php echo date('Y年 m月 d日 H:i', strtotime(APP_CONFIG['site_start_time'])); ?> 起</p>
                </div>
                
                <div class="uptime-card">
                    <div class="absolute -right-10 -top-10 w-32 h-32 bg-primary/5 rounded-full"></div>
                    <h3 class="font-medium text-gray-700 mb-2 flex items-center relative z-10">
                        <i class="fa fa-server text-primary mr-2"></i>服务器已运行
                    </h3>
                    <p id="server-uptime" class="text-xl font-mono text-primary my-3 font-medium relative z-10">
                        <?php echo $formatUptime($serverUptimeSeconds); ?>
                    </p>
                    <p class="text-sm text-gray-500 relative z-10">自 <?php echo date('Y年 m月 d日 H:i', strtotime(APP_CONFIG['server_start_time'])); ?> 起</p>
                </div>
            </div>
        </section>
        
        <!-- 技术栈卡片 - 确保内容不会导致横向滚动 -->
        <section class="mb-12 animate-on-scroll">
            <h2 class="section-title">
                <i class="fa fa-cubes text-accent mr-2"></i>
                技术栈
            </h2>
            <div class="bg-white rounded-xl p-5 shadow-card relative overflow-hidden">
                <!-- 背景装饰 -->
                <div class="absolute -left-10 -bottom-10 w-32 h-32 bg-accent/5 rounded-full"></div>
                
                <div class="flex flex-wrap justify-center relative z-10 px-1">
                    <?php foreach (APP_CONFIG['tech_stack'] as $tech): ?>
                        <span class="tech-bubble">
                            <?php echo htmlspecialchars($tech); ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </main>
    
    <!-- 页脚 -->
    <footer class="bg-white/80 backdrop-blur-sm border-t border-gray-100 py-4 mt-auto">
        <div class="container mx-auto px-5 text-center text-gray-500 text-sm">
            <p><?php echo APP_CONFIG['copyright']; ?> | v<?php echo APP_CONFIG['version']; ?></p>
        </div>
    </footer>
</body>
</html>
