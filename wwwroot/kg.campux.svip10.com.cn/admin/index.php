<?php
require 'config.php';
checkAdmin();

// 处理通知消息
$notification = [];
if (isset($_GET['status'])) {
    switch ($_GET['status']) {
        case 'deleted':
            $notification = [
                'type' => 'success',
                'message' => '用户已成功删除'
            ];
            break;
        case 'error':
            $notification = [
                'type' => 'error',
                'message' => '操作失败，请重试'
            ];
            break;
    }
}

// 构建查询条件
$whereClauses = [];
$params = [];

// 搜索条件
$search = trim($_GET['search'] ?? '');
if (!empty($search)) {
    $whereClauses[] = "(username LIKE :search OR email LIKE :search)";
    $params[':search'] = "%{$search}%";
}

// 日期筛选
$startDate = $_GET['start_date'] ?? '';
$endDate = $_GET['end_date'] ?? '';

if (!empty($startDate) && !empty($endDate)) {
    $whereClauses[] = "created_at BETWEEN :start_date AND :end_date";
    $params[':start_date'] = $startDate;
    $params[':end_date'] = $endDate . ' 23:59:59';
} elseif (!empty($startDate)) {
    $whereClauses[] = "created_at >= :start_date";
    $params[':start_date'] = $startDate;
} elseif (!empty($endDate)) {
    $whereClauses[] = "created_at <= :end_date";
    $params[':end_date'] = $endDate . ' 23:59:59';
}

// 构建完整查询
$whereSQL = '';
if (!empty($whereClauses)) {
    $whereSQL = "WHERE " . implode(' AND ', $whereClauses);
}

// 获取筛选后的用户
$stmt = $db->prepare("SELECT * FROM user {$whereSQL} ORDER BY created_at DESC");
$stmt->execute($params);
$users = $stmt->fetchAll();

// 获取总用户数
$totalStmt = $db->query("SELECT COUNT(*) as total FROM user");
$totalUsers = $totalStmt->fetchColumn();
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
                        danger: '#F53F3F',
                        success: '#00B42A',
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
            .card-hover {
                @apply transition-all duration-200 hover:shadow-md hover:-translate-y-0.5;
            }
            .btn-effect {
                @apply transition-all duration-200 hover:opacity-90 active:translate-y-0.5;
            }
        }
    </style>
</head>
<body class="font-inter bg-neutral min-h-screen">
    <!-- 顶部导航栏 -->
    <header class="bg-white shadow-sm sticky top-0 z-10">
        <div class="container mx-auto px-4 py-4 flex flex-wrap items-center justify-between">
            <div class="flex items-center">
                <i class="fa fa-users text-primary text-2xl mr-3"></i>
                <h1 class="text-xl font-bold text-dark">用户管理系统</h1>
            </div>
            
            <div class="flex items-center mt-3 sm:mt-0">
                <div class="hidden md:block mr-6">
                    <span class="text-gray-600">登录管理员: </span>
                    <span class="font-medium text-primary"><?= htmlspecialchars($_SESSION['admin_email']) ?></span>
                </div>
                <a href="logout.php" class="flex items-center text-gray-600 hover:text-danger btn-effect">
                    <i class="fa fa-sign-out mr-1"></i>
                    <span>退出</span>
                </a>
            </div>
        </div>
    </header>

    <main class="container mx-auto px-4 py-6">
        <!-- 通知消息 -->
        <?php if (!empty($notification)): ?>
        <div class="mb-6 p-4 rounded-lg 
                    <?= $notification['type'] === 'success' ? 'bg-success/10 text-success border border-success/20' : 'bg-danger/10 text-danger border border-danger/20' ?>
                    flex items-center justify-between">
            <div class="flex items-center">
                <i class="fa <?= $notification['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> mr-3"></i>
                <span><?= htmlspecialchars($notification['message']) ?></span>
            </div>
            <button onclick="this.parentElement.remove()" class="text-gray-400 hover:text-gray-600">
                <i class="fa fa-times"></i>
            </button>
        </div>
        <?php endif; ?>
        
        <!-- 统计信息 -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
            <div class="bg-white rounded-xl p-5 shadow-sm">
                <div class="text-gray-500 text-sm mb-1">总用户数</div>
                <div class="text-3xl font-bold text-dark"><?= number_format($totalUsers) ?></div>
            </div>
            <div class="bg-white rounded-xl p-5 shadow-sm">
                <div class="text-gray-500 text-sm mb-1">当前显示</div>
                <div class="text-3xl font-bold text-primary"><?= number_format(count($users)) ?></div>
            </div>
        </div>
        
        <!-- 筛选和搜索区域 -->
        <div class="bg-white rounded-xl p-5 shadow-sm mb-6">
            <h2 class="text-lg font-semibold text-dark mb-4">用户筛选</h2>
            
            <form method="get" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <!-- 搜索框 -->
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <i class="fa fa-search"></i>
                        </div>
                        <input type="text" name="search" placeholder="搜索用户名或邮箱" 
                               value="<?= htmlspecialchars($search) ?>"
                               class="w-full pl-10 pr-4 py-2.5 rounded-lg border border-gray-300 focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none transition-all">
                    </div>
                    
                    <!-- 开始日期 -->
                    <div>
                        <label class="block text-sm text-gray-500 mb-1">开始日期</label>
                        <input type="date" name="start_date" value="<?= htmlspecialchars($startDate) ?>"
                               class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none transition-all">
                    </div>
                    
                    <!-- 结束日期 -->
                    <div>
                        <label class="block text-sm text-gray-500 mb-1">结束日期</label>
                        <input type="date" name="end_date" value="<?= htmlspecialchars($endDate) ?>"
                               class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none transition-all">
                    </div>
                </div>
                
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="bg-primary text-white px-5 py-2.5 rounded-lg btn-effect flex items-center">
                        <i class="fa fa-filter mr-2"></i>
                        <span>筛选</span>
                    </button>
                    
                    <?php if (!empty($search) || !empty($startDate) || !empty($endDate)): ?>
                    <a href="index.php" class="bg-gray-200 text-gray-700 px-5 py-2.5 rounded-lg btn-effect flex items-center">
                        <i class="fa fa-refresh mr-2"></i>
                        <span>重置</span>
                    </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        
        <!-- 用户列表 -->
        <div class="bg-white rounded-xl shadow-sm overflow-hidden">
            <?php if (count($users) > 0): ?>
            <!-- 桌面端表格 -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="bg-gray-50 border-b">
                            <th class="px-6 py-4 text-left text-sm font-semibold text-gray-600">头像</th>
                            <th class="px-6 py-4 text-left text-sm font-semibold text-gray-600">用户名</th>
                            <th class="px-6 py-4 text-left text-sm font-semibold text-gray-600">邮箱</th>
                            <th class="px-6 py-4 text-left text-sm font-semibold text-gray-600">创建时间</th>
                            <th class="px-6 py-4 text-left text-sm font-semibold text-gray-600">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                        <tr class="border-b hover:bg-gray-50 transition-colors">
                            <td class="px-6 py-4">
                                <img src="<?= htmlspecialchars($user['avatar'] ?? 'https://picsum.photos/200') ?>" 
                                     alt="<?= htmlspecialchars($user['username']) ?>的头像"
                                     class="w-10 h-10 rounded-full object-cover border border-gray-200">
                            </td>
                            <td class="px-6 py-4 text-gray-800"><?= htmlspecialchars($user['username']) ?></td>
                            <td class="px-6 py-4 text-gray-800"><?= htmlspecialchars($user['email']) ?></td>
                            <td class="px-6 py-4 text-gray-600 text-sm"><?= htmlspecialchars($user['created_at']) ?></td>
                            <td class="px-6 py-4">
                                <div class="flex space-x-2">
                                    <button onclick="copyToClipboard('<?= htmlspecialchars($user['email']) ?>')" 
                                            class="text-primary hover:text-primary/80 btn-effect">
                                        <i class="fa fa-copy mr-1"></i>复制邮箱
                                    </button>
                                    <button onclick="if(confirm('确定要删除用户 <?= htmlspecialchars($user['username']) ?> 吗？')) location.href='delete_user.php?email=<?= urlencode($user['email']) ?>'"
                                            class="text-danger hover:text-danger/80 btn-effect">
                                        <i class="fa fa-trash mr-1"></i>删除
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- 移动端卡片列表 -->
            <div class="md:hidden divide-y">
                <?php foreach ($users as $user): ?>
                <div class="p-4 card-hover">
                    <div class="flex items-start">
                        <img src="<?= htmlspecialchars($user['avatar'] ?? 'https://picsum.photos/200') ?>" 
                             alt="<?= htmlspecialchars($user['username']) ?>的头像"
                             class="w-12 h-12 rounded-full object-cover border border-gray-200 mr-4">
                        
                        <div class="flex-1">
                            <h3 class="font-medium text-dark"><?= htmlspecialchars($user['username']) ?></h3>
                            <p class="text-gray-600 text-sm mt-1"><?= htmlspecialchars($user['email']) ?></p>
                            <p class="text-gray-500 text-xs mt-2">
                                <i class="fa fa-clock-o mr-1"></i>
                                创建于: <?= htmlspecialchars($user['created_at']) ?>
                            </p>
                        </div>
                    </div>
                    
                    <div class="flex justify-end space-x-3 mt-4">
                        <button onclick="copyToClipboard('<?= htmlspecialchars($user['email']) ?>')" 
                                class="text-primary hover:text-primary/80 btn-effect text-sm">
                            <i class="fa fa-copy mr-1"></i>复制
                        </button>
                        <button onclick="if(confirm('确定要删除用户 <?= htmlspecialchars($user['username']) ?> 吗？')) location.href='delete_user.php?email=<?= urlencode($user['email']) ?>'"
                                class="text-danger hover:text-danger/80 btn-effect text-sm">
                            <i class="fa fa-trash mr-1"></i>删除
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="p-10 text-center">
                <i class="fa fa-search text-gray-300 text-5xl mb-4"></i>
                <h3 class="text-lg font-medium text-gray-700 mb-2">未找到匹配的用户</h3>
                <p class="text-gray-500">请尝试调整搜索条件或清除筛选条件</p>
                <?php if (!empty($search) || !empty($startDate) || !empty($endDate)): ?>
                <a href="index.php" class="mt-4 inline-block text-primary hover:text-primary/80 btn-effect">
                    <i class="fa fa-refresh mr-1"></i>清除筛选条件
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <footer class="mt-10 py-6 border-t bg-white">
        <div class="container mx-auto px-4 text-center text-gray-500 text-sm">
            &copy; <?= date('Y') ?> 用户管理系统 | 管理员专用
        </div>
    </footer>

    <script>
        // 复制到剪贴板功能
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(() => {
                // 显示复制成功提示
                const notification = document.createElement('div');
                notification.className = 'fixed bottom-4 right-4 bg-success text-white px-4 py-2 rounded-lg shadow-lg z-50';
                notification.textContent = '已复制到剪贴板';
                document.body.appendChild(notification);
                
                // 3秒后移除提示
                setTimeout(() => {
                    notification.classList.add('opacity-0', 'transition-opacity', 'duration-300');
                    setTimeout(() => notification.remove(), 300);
                }, 3000);
            }).catch(err => {
                console.error('复制失败: ', err);
                alert('复制失败，请手动复制');
            });
        }

        // 页面加载动画
        document.addEventListener('DOMContentLoaded', () => {
            document.body.classList.add('opacity-100');
            document.body.classList.remove('opacity-0');
        });
    </script>
</body>
</html>
    