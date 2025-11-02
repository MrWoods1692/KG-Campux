<?php
// 确保所有输出都是UTF-8编码
header('Content-Type: application/json; charset=utf-8');

// 读取.env配置文件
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
            putenv(sprintf('%s=%s', $name, $value));
            $_ENV[$name] = $value;
        }
    }
}

// 读取违禁词JSON文件
function loadForbiddenWords($jsonPath) {
    if (!file_exists($jsonPath)) {
        // 如果JSON文件不存在，返回默认的空数组
        return [];
    }
    
    $jsonContent = file_get_contents($jsonPath);
    $data = json_decode($jsonContent, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("违禁词JSON文件格式错误: " . json_last_error_msg());
    }
    
    // 合并所有分类的违禁词
    $forbiddenWords = [];
    if (isset($data['categories']) && is_array($data['categories'])) {
        foreach ($data['categories'] as $category) {
            if (isset($category['words']) && is_array($category['words'])) {
                $forbiddenWords = array_merge($forbiddenWords, $category['words']);
            }
        }
    }
    
    return $forbiddenWords;
}

// 错误处理函数 - 确保始终返回JSON
function handleError($message) {
    echo json_encode([
        'status' => 'error',
        'message' => $message
    ]);
    exit;
}

try {
    // 从父目录加载.env文件
    try {
        loadEnv(__DIR__ . '/../.env');
    } catch (Exception $e) {
        handleError("配置文件加载失败: " . $e->getMessage());
    }

    // 数据库配置
    $dbHost = getenv('DB_HOST');
    $dbPort = getenv('DB_PORT');
    $dbName = getenv('DB_DATABASE');
    $dbUser = getenv('DB_USERNAME');
    $dbPass = getenv('DB_PASSWORD');

    // 验证数据库配置
    if (!$dbHost || !$dbName || !$dbUser) {
        handleError("数据库配置不完整");
    }

    // 管理员配置
    $admins = [
        ['email' => getenv('ADMIN_1_EMAIL'), 'password' => getenv('ADMIN_1_PASSWORD')],
        ['email' => getenv('ADMIN_2_EMAIL'), 'password' => getenv('ADMIN_2_PASSWORD')]
    ];

    // 连接数据库 - 确保设置统一的字符集和排序规则
    $pdo = new PDO(
        "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
        ]
    );

    // 自动创建comments表（如果不存在），显式指定排序规则
    $createCommentsTableSql = "
    CREATE TABLE IF NOT EXISTS `comments` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `user_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        `access_id` int(11) NOT NULL,
        `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        `created_at` datetime NOT NULL,
        `likes` int(11) NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`),
        KEY `access_id` (`access_id`),
        KEY `user_email` (`user_email`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
    
    // 自动创建comment_likes表用于记录点赞，防止重复点赞
    $createLikesTableSql = "
    CREATE TABLE IF NOT EXISTS `comment_likes` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `comment_id` int(11) NOT NULL,
        `user_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_like` (`comment_id`, `user_email`),
        KEY `comment_id` (`comment_id`),
        KEY `user_email` (`user_email`),
        CONSTRAINT `fk_comment_like` FOREIGN KEY (`comment_id`) REFERENCES `comments` (`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
    
    $pdo->exec($createCommentsTableSql);
    $pdo->exec($createLikesTableSql);

    // 确保关联的user表使用相同的排序规则
    $alterUserTableSql = "
    ALTER TABLE `user` 
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    ";
    // 尝试执行，但忽略错误（如果表不存在或已正确设置）
    try {
        $pdo->exec($alterUserTableSql);
    } catch (PDOException $e) {
        // 仅当错误不是"表不存在"时才记录
        if (strpos($e->getMessage(), "doesn't exist") === false) {
            error_log("警告: 无法修改user表的排序规则 - " . $e->getMessage());
        }
    }

} catch (PDOException $e) {
    handleError("数据库连接失败: " . $e->getMessage());
}

// 获取当前稿件ID
$accessId = isset($_GET['access']) ? intval($_GET['access']) : 0;
if ($accessId <= 0) {
    handleError("无效的稿件ID");
}

// 获取当前用户信息 - 显式指定排序规则
$currentUser = null;
$currentUserEmail = '';
if (isset($_COOKIE['user'])) {
    $userEmail = $_COOKIE['user'];
    // 防SQL注入处理，显式指定排序规则
    $stmt = $pdo->prepare("SELECT email, username, avatar FROM user WHERE email = ? COLLATE utf8mb4_unicode_ci");
    $stmt->execute([$userEmail]);
    $currentUser = $stmt->fetch();
    if ($currentUser) {
        $currentUserEmail = $currentUser['email'];
    }
}

// 检查是否为管理员
$isAdmin = false;
if ($currentUser) {
    foreach ($admins as $admin) {
        if ($admin['email'] === $currentUser['email']) {
            $isAdmin = true;
            break;
        }
    }
}

// 从JSON文件加载违禁词
try {
    $forbiddenWords = loadForbiddenWords(__DIR__ . '/forbidden_words.json');
} catch (Exception $e) {
    handleError("违禁词库加载失败: " . $e->getMessage());
}

// 检查评论内容是否包含违禁词
function hasForbiddenWords($content, $forbiddenWords) {
    foreach ($forbiddenWords as $word) {
        if (stripos($content, $word) !== false) {
            return true;
        }
    }
    return false;
}

// 检查用户是否已点赞
function hasUserLiked($pdo, $commentId, $userEmail) {
    // 显式指定排序规则
    $stmt = $pdo->prepare("SELECT id FROM comment_likes WHERE comment_id = ? AND user_email = ? COLLATE utf8mb4_unicode_ci");
    $stmt->execute([$commentId, $userEmail]);
    return $stmt->fetch() !== false;
}

// 格式化评论数据
function formatComment($comment, $currentUserEmail, $pdo) {
    // 处理评论内容显示
    $content = $comment['content'];
    $isLong = strlen($content) > 30;
    
    // 检查当前用户是否已点赞
    $userLiked = false;
    if ($currentUserEmail) {
        $userLiked = hasUserLiked($pdo, $comment['id'], $currentUserEmail);
    }

    return [
        'id' => $comment['id'],
        'username' => $comment['username'],
        'avatar' => $comment['avatar'],
        'content' => $content,
        'created_at' => $comment['created_at'],
        'is_long' => $isLong,
        'likes' => $comment['likes'],
        'user_email' => $comment['user_email'],
        'user_liked' => $userLiked // 标记当前用户是否已点赞
    ];
}

// 处理评论提交
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    // 检查用户是否登录
    if (!$currentUser) {
        handleError('请先登录');
    }

    switch ($_POST['action']) {
        case 'post_comment':
            // 验证和处理评论内容
            $content = trim($_POST['content'] ?? '');

            // 检查内容长度
            if (strlen($content) > 150) {
                handleError('评论不能超过100字');
            }

            // 先检查违禁词，通过后才添加到数据库
            if (hasForbiddenWords($content, $forbiddenWords)) {
                handleError('评论包含不适当内容');
            }

            // 防XSS处理
            $safeContent = htmlspecialchars($content, ENT_QUOTES, 'UTF-8');

            // 保存评论到数据库
            try {
                // 开始事务
                $pdo->beginTransaction();
                
                // 插入评论
                $stmt = $pdo->prepare("
                    INSERT INTO comments (user_email, access_id, content, created_at, likes)
                    VALUES (?, ?, ?, NOW(), 0)
                ");
                $stmt->execute([
                    $currentUser['email'],
                    $accessId,
                    $safeContent
                ]);

                // 获取刚插入的评论
                $commentId = $pdo->lastInsertId();
                $stmt = $pdo->prepare("
                    SELECT c.*, u.username, u.avatar 
                    FROM comments c
                    JOIN user u ON c.user_email = u.email COLLATE utf8mb4_unicode_ci
                    WHERE c.id = ?
                ");
                $stmt->execute([$commentId]);
                $newComment = $stmt->fetch();

                if (!$newComment) {
                    throw new Exception("无法获取新创建的评论");
                }

                // 更新posts表中的评论数量
                $stmt = $pdo->prepare("
                    UPDATE posts 
                    SET comments = comments + 1 
                    WHERE id = ?
                ");
                $stmt->execute([$accessId]);
                
                // 提交事务
                $pdo->commit();

                echo json_encode([
                    'status' => 'success',
                    'comment' => formatComment($newComment, $currentUserEmail, $pdo)
                ]);
                exit;
            } catch (PDOException $e) {
                // 回滚事务
                $pdo->rollBack();
                handleError('评论发布失败: ' . $e->getMessage());
            }
            break;

        case 'delete_comment':
            $commentId = isset($_POST['comment_id']) ? intval($_POST['comment_id']) : 0;
            
            if ($commentId <= 0) {
                handleError('无效的评论ID');
            }
            
            // 获取评论作者信息
            $stmt = $pdo->prepare("SELECT user_email FROM comments WHERE id = ? AND access_id = ?");
            $stmt->execute([$commentId, $accessId]);
            $comment = $stmt->fetch();
            
            if (!$comment) {
                handleError('评论不存在');
            }
            
            // 检查权限：管理员或评论作者可以删除
            $canDelete = $isAdmin || ($comment['user_email'] === $currentUserEmail);
            
            if (!$canDelete) {
                handleError('没有删除权限');
            }
            
            // 管理员需要验证密码，作者不需要
            if ($isAdmin && $comment['user_email'] !== $currentUserEmail) {
                $password = $_POST['password'] ?? '';
                $isValidAdmin = false;
                
                foreach ($admins as $admin) {
                    if ($admin['email'] === $currentUser['email'] && password_verify($password, $admin['password'])) {
                        $isValidAdmin = true;
                        break;
                    }
                }
                
                if (!$isValidAdmin) {
                    handleError('管理员密码错误');
                }
            }

            // 删除评论
            try {
                // 开始事务
                $pdo->beginTransaction();
                
                // 删除评论
                $stmt = $pdo->prepare("DELETE FROM comments WHERE id = ? AND access_id = ?");
                $stmt->execute([$commentId, $accessId]);
                
                // 更新posts表中的评论数量
                $stmt = $pdo->prepare("
                    UPDATE posts 
                    SET comments = comments - 1 
                    WHERE id = ?
                ");
                $stmt->execute([$accessId]);
                
                // 提交事务
                $pdo->commit();

                echo json_encode([
                    'status' => 'success',
                    'message' => '评论已删除'
                ]);
                exit;
            } catch (PDOException $e) {
                // 回滚事务
                $pdo->rollBack();
                handleError('删除失败: ' . $e->getMessage());
            }
            break;
            
        case 'like_comment':
            // 处理点赞功能
            $commentId = isset($_POST['comment_id']) ? intval($_POST['comment_id']) : 0;
            
            if ($commentId <= 0) {
                handleError('无效的评论ID');
            }
            
            try {
                // 检查是否已经点赞
                if (hasUserLiked($pdo, $commentId, $currentUserEmail)) {
                    handleError('您已点赞过这条评论');
                }
                
                // 开始事务
                $pdo->beginTransaction();
                
                // 更新点赞数
                $stmt = $pdo->prepare("
                    UPDATE comments 
                    SET likes = likes + 1 
                    WHERE id = ? AND access_id = ?
                ");
                $stmt->execute([$commentId, $accessId]);
                
                // 记录点赞信息
                $stmt = $pdo->prepare("
                    INSERT INTO comment_likes (comment_id, user_email, created_at)
                    VALUES (?, ?, NOW())
                ");
                $stmt->execute([$commentId, $currentUserEmail]);
                
                // 获取更新后的点赞数
                $stmt = $pdo->prepare("
                    SELECT likes 
                    FROM comments 
                    WHERE id = ?
                ");
                $stmt->execute([$commentId]);
                $result = $stmt->fetch();
                
                if (!$result) {
                    throw new Exception("评论不存在");
                }
                
                // 提交事务
                $pdo->commit();
                
                echo json_encode([
                    'status' => 'success',
                    'likes' => $result['likes']
                ]);
                exit;
            } catch (PDOException $e) {
                // 回滚事务
                $pdo->rollBack();
                handleError('点赞失败: ' . $e->getMessage());
            }
            break;
            
        default:
            handleError('无效的操作');
    }
}

// 加载更多评论
if (isset($_GET['action']) && $_GET['action'] === 'load_more') {
    $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
    $limit = 20;

    if (!is_numeric($offset) || !is_numeric($limit) || $offset < 0 || $limit < 1) {
        handleError('参数错误');
    }

    try {
        // 在JOIN时显式指定排序规则
        $sql = "
            SELECT c.*, u.username, u.avatar 
            FROM comments c
            JOIN user u ON c.user_email = u.email COLLATE utf8mb4_unicode_ci
            WHERE c.access_id = ?
            ORDER BY c.created_at DESC
            LIMIT " . (int)$offset . ", " . (int)$limit;
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$accessId]);
        $comments = $stmt->fetchAll();

        // 处理每条评论
        $formattedComments = [];
        foreach ($comments as $comment) {
            $formattedComments[] = formatComment($comment, $currentUserEmail, $pdo);
        }

        echo json_encode([
            'status' => 'success',
            'comments' => $formattedComments,
            'has_more' => count($comments) == $limit
        ]);
        exit;
    } catch (PDOException $e) {
        handleError('加载评论失败: ' . $e->getMessage());
    }
}

// 如果不是API请求，输出HTML页面
// 重置Content-Type为HTML
header('Content-Type: text/html; charset=utf-8');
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
                        primary: '#3B82F6',
                        secondary: '#6B7280',
                        light: '#F3F4F6',
                        dark: '#1F2937',
                        accent: '#EF4444'
                    },
                    fontFamily: {
                        sans: ['Inter', 'system-ui', 'sans-serif']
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
            .comment-line-clamp-3 {
                display: -webkit-box;
                -webkit-line-clamp: 3;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }
            .avatar-medium {
                width: 48px;
                height: 48px;
            }
            .comment-content {
                transition: all 0.3s ease-in-out;
                text-align: left;
            }
            .comment-text {
                word-wrap: break-word;
                white-space: pre-wrap;
                line-height: 1.5;
            }
            .comment-wrapper {
                max-width: 2xl;
            }
            .fade-in {
                animation: fadeIn 0.5s ease-in;
            }
            @keyframes fadeIn {
                from { opacity: 0; transform: translateY(10px); }
                to { opacity: 1; transform: translateY(0); }
            }
        }
    </style>
</head>
<body class="bg-gray-50 font-sans">
    <div class="container mx-auto px-4 py-8 max-w-5xl">
        <?php if ($currentUser): ?>
            <!-- 评论输入框 -->
            <div class="bg-white rounded-lg shadow-md p-4 mb-8 fade-in">
                <div class="flex gap-4">
                    <img src="<?= htmlspecialchars($currentUser['avatar']) ?>" 
                         alt="<?= htmlspecialchars($currentUser['username']) ?>的头像"
                         class="avatar-medium rounded-full object-cover">
                    <div class="flex-1">
                        <div class="flex items-center gap-2 mb-2">
                            <span class="font-medium"><?= htmlspecialchars($currentUser['username']) ?></span>
                            <?php if ($isAdmin): ?>
                                <span class="bg-red-100 text-red-600 text-xs px-2 py-0.5 rounded-full">管理员</span>
                            <?php endif; ?>
                        </div>
                            <textarea id="commentInput" 
                                  class="w-full max-w-2xl border border-gray-200 rounded-lg p-2 text-sm focus:ring-2 focus:ring-primary/50 focus:border-primary transition-all resize-none focus:outline-none focus:shadow-sm"
                                  rows="1" 
                                  placeholder="分享你的想法...（最多100字）"
                                  maxlength="100"></textarea>
                        <div class="flex justify-between items-center mt-3">
                            <span id="charCount" class="text-sm text-gray-500">0/100</span>
                            <button id="submitComment" 
                                    class="bg-primary hover:bg-primary/90 text-white px-4 py-2 rounded-lg transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                                发表评论
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="bg-white rounded-lg shadow-md p-6 mb-8 text-center fade-in">
                <p class="text-secondary mb-4">请先登录后发表评论</p>
            </div>
        <?php endif; ?>

        <!-- 评论统计 -->
        <div class="flex items-center justify-between mb-6">
            <h2 class="text-xl font-semibold text-dark">评论</h2>
            <span id="commentsCount" class="text-secondary text-sm">加载中...</span>
        </div>

        <!-- 评论列表 -->
        <div id="commentsList" class="space-y-6">
            <!-- 评论将通过JavaScript动态加载 -->
        </div>

        <!-- 加载更多按钮 -->
        <div class="text-center mt-8 mb-4">
            <button id="loadMoreBtn" 
                    class="bg-white border border-gray-300 hover:bg-gray-50 text-dark px-6 py-2 rounded-lg transition-colors disabled:opacity-50">
                加载更多
                <i class="fa fa-spinner fa-spin ml-2 hidden" id="loadingSpinner"></i>
            </button>
            <p id="noMoreComments" class="text-secondary mt-4 hidden">没有更多评论了</p>
        </div>
    </div>

    <!-- 管理员删除确认框 -->
    <div id="deleteModal" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 hidden">
        <div class="bg-white rounded-lg shadow-xl p-6 max-w-md w-full mx-4">
            <h3 class="text-lg font-semibold mb-4">删除评论</h3>
            <p id="deleteModalMessage" class="text-secondary mb-4">请输入管理员密码确认删除此评论</p>
            <input type="password" id="adminPassword" 
                   class="w-full border border-gray-300 rounded-lg p-3 mb-4 focus:ring-2 focus:ring-primary focus:border-primary transition-all"
                   placeholder="管理员密码">
            <input type="hidden" id="commentToDelete">
            <div class="flex justify-end gap-3">
                <button id="cancelDelete" 
                        class="bg-gray-100 hover:bg-gray-200 text-dark px-4 py-2 rounded transition-colors">
                    取消
                </button>
                <button id="confirmDelete" 
                        class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded transition-colors">
                    确认删除
                </button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var commentsList = document.getElementById('commentsList');
            var loadMoreBtn = document.getElementById('loadMoreBtn');
            var loadingSpinner = document.getElementById('loadingSpinner');
            var noMoreComments = document.getElementById('noMoreComments');
            var submitCommentBtn = document.getElementById('submitComment');
            var commentInput = document.getElementById('commentInput');
            var charCount = document.getElementById('charCount');
            var commentsCount = document.getElementById('commentsCount');
            var deleteModal = document.getElementById('deleteModal');
            var adminPassword = document.getElementById('adminPassword');
            var commentToDelete = document.getElementById('commentToDelete');
            var cancelDeleteBtn = document.getElementById('cancelDelete');
            var confirmDeleteBtn = document.getElementById('confirmDelete');
            var deleteModalMessage = document.getElementById('deleteModalMessage');
            
            var currentOffset = 0;
            var hasMore = true;
            var accessId = <?= $accessId ?>;
            var currentUserEmail = "<?= $currentUser ? htmlspecialchars($currentUser['email']) : '' ?>";
            var isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
            var totalComments = 0;

            // 字符计数
            if (commentInput) {
                commentInput.addEventListener('input', function() {
                    var length = this.value.length;
                    charCount.textContent = length + '/150';
                    
                    // 禁用/启用提交按钮
                    if (submitCommentBtn) {
                        submitCommentBtn.disabled = length === 0 || length > 150;
                    }
                });
            }

            // 初始加载评论
            loadComments();

            // 加载更多评论
            loadMoreBtn.addEventListener('click', loadComments);

            // 提交评论
            if (submitCommentBtn) {
                submitCommentBtn.addEventListener('click', function() {
                    var content = commentInput.value.trim();
                    if (!content) {
                        alert('请输入评论内容');
                        return;
                    }

                    postComment(content);
                });

                // 回车提交评论
                if (commentInput) {
                    commentInput.addEventListener('keydown', function(e) {
                        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                            var content = this.value.trim();
                            if (content) {
                                postComment(content);
                            }
                        }
                    });
                }
            }

            // 取消删除
            cancelDeleteBtn.addEventListener('click', function() {
                hideDeleteModal();
            });

            // 确认删除
            confirmDeleteBtn.addEventListener('click', function() {
                var commentId = commentToDelete.value;
                var password = adminPassword.value;
                
                var postData = {
                    'action': 'delete_comment',
                    'comment_id': commentId,
                    'access': accessId
                };
                
                if (isAdmin) {
                    var isOwner = document.querySelector(`[data-comment-id="${commentId}"] .delete-comment`).dataset.isOwner === 'true';
                    if (!isOwner) {
                        if (!password) {
                            alert('请输入管理员密码');
                            return;
                        }
                        postData.password = password;
                    }
                }

                deleteComment(postData);
            });

            // 隐藏删除模态框
            function hideDeleteModal() {
                deleteModal.classList.add('hidden');
                adminPassword.value = '';
                commentToDelete.value = '';
            }

            // 加载评论函数
            function loadComments() {
                if (!hasMore) return;

                loadMoreBtn.disabled = true;
                loadingSpinner.classList.remove('hidden');

                fetch(`?access=${accessId}&action=load_more&offset=${currentOffset}`)
                    .then(function(response) { 
                        if (!response.ok) {
                            throw new Error('网络响应不正常');
                        }
                        return response.json(); 
                    })
                    .then(function(data) {
                        if (data.status === 'success') {
                            if (currentOffset === 0) {
                                commentsList.innerHTML = '';
                                totalComments = data.comments.length;
                            } else {
                                totalComments += data.comments.length;
                            }
                            
                            updateCommentsCount();
                            
                            data.comments.forEach(function(comment) {
                                var commentEl = createCommentElement(comment);
                                commentsList.appendChild(commentEl);
                            });
                            
                            hasMore = data.has_more;
                            currentOffset += data.comments.length;

                            if (!hasMore) {
                                loadMoreBtn.classList.add('hidden');
                                noMoreComments.classList.remove('hidden');
                            }
                        } else {
                            alert('加载评论失败: ' + (data.message || '未知错误'));
                        }
                    })
                    .catch(function(error) {
                        console.error('加载评论出错:', error);
                        alert('加载评论失败: ' + error.message);
                    })
                    .finally(function() {
                        loadMoreBtn.disabled = false;
                        loadingSpinner.classList.add('hidden');
                    });
            }

            // 更新评论数量显示
            function updateCommentsCount() {
                if (totalComments === 0) {
                    commentsCount.textContent = '暂无评论';
                } else {
                    commentsCount.textContent = `共 ${totalComments} 条评论`;
                }
            }

            // 创建评论元素
            function createCommentElement(comment) {
                var div = document.createElement('div');
                div.className = 'bg-white rounded-lg shadow-sm p-4 transition-all hover:shadow-md fade-in';
                div.dataset.commentId = comment.id;
                div.id = 'comment-' + comment.id;
                
                // 判断是否显示删除按钮：评论作者或管理员
                var canDelete = isAdmin || (comment.user_email === currentUserEmail);
                var deleteButton = canDelete ? `
                    <button class="delete-comment text-red-500 hover:text-red-600 text-sm ml-3 transition-colors" 
                            data-comment-id="${comment.id}"
                            data-is-owner="${comment.user_email === currentUserEmail ? 'true' : 'false'}">
                        <i class="fa fa-trash mr-1"></i>删除
                    </button>
                ` : '';

                // 点赞按钮状态
                var likeClass = comment.user_liked ? 'text-accent liked' : 'text-secondary hover:text-accent';
                var likeIconClass = comment.user_liked ? 'fa-heart' : 'fa-heart-o';

                // 内容HTML
                var contentHtml = `
                    <div class="comment-container bg-white rounded-xl shadow-sm p-4 transition-all hover:shadow-md fade-in hover-lift border border-gray-100">
                        <div class="comment-text ${comment.is_long ? 'comment-line-clamp-3' : ''}" 
                             id="comment-text-${comment.id}">
                            ${comment.content}
                        </div>
                    </div>
                `;

                // 展开按钮
                var toggleButton = comment.is_long ? `
                    <button class="text-primary text-sm mt-2 toggle-content transition-colors hover:text-primary/80" 
                            data-comment-id="${comment.id}"
                            data-expanded="false">
                        <i class="fa fa-chevron-down mr-1"></i>展开更多
                    </button>
                ` : '';

                div.innerHTML = `
                    <div class="flex gap-4">
                        <img src="${escapeHtml(comment.avatar)}" 
                             alt="${escapeHtml(comment.username)}的头像"
                             class="avatar-medium rounded-full object-cover flex-shrink-0">
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center flex-wrap mb-2">
                                <span class="font-medium text-dark truncate">${escapeHtml(comment.username)}</span>
                                <span class="text-gray-400 text-sm ml-2 flex-shrink-0">${formatTime(comment.created_at)}</span>
                                ${deleteButton}
                            </div>
                            ${contentHtml}
                            ${toggleButton}
                            <div class="mt-3 flex items-center">
                                <button class="like-btn ${likeClass} text-sm transition-colors flex items-center"
                                        data-comment-id="${comment.id}"
                                        ${comment.user_liked ? 'disabled' : ''}>
                                    <i class="fa ${likeIconClass} mr-1 w-4 text-center"></i> 
                                    <span class="like-count">${comment.likes}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                `;

                // 点赞按钮事件
                var likeBtn = div.querySelector('.like-btn');
                if (likeBtn && !comment.user_liked) {
                    likeBtn.addEventListener('click', function() {
                        var commentId = this.dataset.commentId;
                        var likeCountEl = this.querySelector('.like-count');
                        var likeIcon = this.querySelector('i');
                        
                        this.classList.add('liked', 'text-accent');
                        this.classList.remove('text-secondary', 'hover:text-accent');
                        likeIcon.classList.remove('fa-heart-o');
                        likeIcon.classList.add('fa-heart');
                        this.disabled = true;
                        
                        likeComment(commentId, likeCountEl);
                    });
                }

                // 删除按钮事件
                var deleteBtn = div.querySelector('.delete-comment');
                if (deleteBtn) {
                    deleteBtn.addEventListener('click', function() {
                        var commentId = this.dataset.commentId;
                        var isOwner = this.dataset.isOwner === 'true';
                        
                        commentToDelete.value = commentId;
                        
                        if (isAdmin && !isOwner) {
                            adminPassword.classList.remove('hidden');
                            deleteModalMessage.textContent = '请输入管理员密码确认删除此评论';
                        } else {
                            adminPassword.classList.add('hidden');
                            deleteModalMessage.textContent = '确定要删除这条评论吗？此操作不可撤销。';
                        }
                        
                        deleteModal.classList.remove('hidden');
                        if (isAdmin && !isOwner) {
                            adminPassword.focus();
                        }
                    });
                }

                // 展开/收起事件
                var toggleBtn = div.querySelector('.toggle-content');
                if (toggleBtn) {
                    toggleBtn.addEventListener('click', function() {
                        var commentId = this.dataset.commentId;
                        var isExpanded = this.dataset.expanded === 'true';
                        var contentDiv = document.getElementById('comment-text-' + commentId);
                        var icon = this.querySelector('i');
                        
                        if (!contentDiv) return;
                        
                        if (isExpanded) {
                            contentDiv.classList.add('comment-line-clamp-3');
                            this.innerHTML = '<i class="fa fa-chevron-down mr-1"></i>展开更多';
                            this.dataset.expanded = 'false';
                        } else {
                            contentDiv.classList.remove('comment-line-clamp-3');
                            this.innerHTML = '<i class="fa fa-chevron-up mr-1"></i>收起';
                            this.dataset.expanded = 'true';
                        }
                    });
                }

                return div;
            }

            // 发表评论
            function postComment(content) {
                if (submitCommentBtn) {
                    submitCommentBtn.disabled = true;
                    submitCommentBtn.textContent = '发布中...';
                }

                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        'action': 'post_comment',
                        'content': content,
                        'access': accessId
                    })
                })
                .then(function(response) { 
                    if (!response.ok) {
                        throw new Error('网络响应不正常');
                    }
                    return response.json(); 
                })
                .then(function(data) {
                    if (data.status === 'success') {
                        // 清空输入框和重置计数
                        if (commentInput) {
                            commentInput.value = '';
                            charCount.textContent = '0/100';
                        }
                        
                        // 添加新评论到列表顶部
                        var newCommentEl = createCommentElement(data.comment);
                        if (commentsList.firstChild) {
                            commentsList.insertBefore(newCommentEl, commentsList.firstChild);
                        } else {
                            commentsList.appendChild(newCommentEl);
                        }
                        
                        // 更新计数
                        totalComments++;
                        updateCommentsCount();
                        
                        // 高亮新评论
                        newCommentEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        newCommentEl.classList.add('ring-2', 'ring-primary', 'bg-blue-50');
                        setTimeout(function() {
                            newCommentEl.classList.remove('ring-2', 'ring-primary', 'bg-blue-50');
                        }, 3000);
                    } else {
                        alert('发表评论失败: ' + (data.message || '未知错误'));
                    }
                })
                .catch(function(error) {
                    console.error('发表评论出错:', error);
                    alert('发表评论失败: ' + error.message);
                })
                .finally(function() {
                    if (submitCommentBtn) {
                        submitCommentBtn.disabled = false;
                        submitCommentBtn.textContent = '发表评论';
                    }
                });
            }

            // 点赞评论
            function likeComment(commentId, likeCountEl) {
                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        'action': 'like_comment',
                        'comment_id': commentId,
                        'access': accessId
                    })
                })
                .then(function(response) { 
                    if (!response.ok) {
                        throw new Error('网络响应不正常');
                    }
                    return response.json(); 
                })
                .then(function(data) {
                    if (data.status === 'success') {
                        likeCountEl.textContent = data.likes;
                    } else {
                        // 恢复按钮状态
                        var likeBtn = document.querySelector(`.like-btn[data-comment-id="${commentId}"]`);
                        var likeIcon = likeBtn.querySelector('i');
                        
                        likeBtn.classList.remove('liked', 'text-accent');
                        likeBtn.classList.add('text-secondary', 'hover:text-accent');
                        likeIcon.classList.remove('fa-heart');
                        likeIcon.classList.add('fa-heart-o');
                        likeBtn.disabled = false;
                        
                        alert('点赞失败: ' + (data.message || '未知错误'));
                    }
                })
                .catch(function(error) {
                    console.error('点赞出错:', error);
                    
                    // 恢复按钮状态
                    var likeBtn = document.querySelector(`.like-btn[data-comment-id="${commentId}"]`);
                    var likeIcon = likeBtn.querySelector('i');
                    
                    likeBtn.classList.remove('liked', 'text-accent');
                    likeBtn.classList.add('text-secondary', 'hover:text-accent');
                    likeIcon.classList.remove('fa-heart');
                    likeIcon.classList.add('fa-heart-o');
                    likeBtn.disabled = false;
                    
                    alert('点赞失败: ' + error.message);
                });
            }

            // 删除评论
            function deleteComment(postData) {
                confirmDeleteBtn.disabled = true;
                confirmDeleteBtn.textContent = '删除中...';

                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams(postData)
                })
                .then(function(response) { 
                    if (!response.ok) {
                        throw new Error('网络响应不正常');
                    }
                    return response.json(); 
                })
                .then(function(data) {
                    if (data.status === 'success') {
                        // 从DOM中移除评论
                        var commentEl = document.querySelector(`[data-comment-id="${postData.comment_id}"]`);
                        if (commentEl) {
                            commentEl.style.opacity = '0';
                            commentEl.style.transform = 'translateX(-100%)';
                            setTimeout(function() {
                                commentEl.remove();
                                totalComments--;
                                updateCommentsCount();
                            }, 300);
                        }
                        
                        hideDeleteModal();
                    } else {
                        alert('删除评论失败: ' + (data.message || '未知错误'));
                    }
                })
                .catch(function(error) {
                    console.error('删除评论出错:', error);
                    alert('删除评论失败: ' + error.message);
                })
                .finally(function() {
                    confirmDeleteBtn.disabled = false;
                    confirmDeleteBtn.textContent = '确认删除';
                });
            }

            // 工具函数：格式化时间
            function formatTime(timeString) {
                var date = new Date(timeString);
                var now = new Date();
                var diffMs = now - date;
                var diffMins = Math.floor(diffMs / 60000);
                var diffHours = Math.floor(diffMins / 60);
                var diffDays = Math.floor(diffHours / 24);

                if (diffMins < 1) {
                    return '刚刚';
                } else if (diffMins < 60) {
                    return diffMins + '分钟前';
                } else if (diffHours < 24) {
                    return diffHours + '小时前';
                } else if (diffDays < 30) {
                    return diffDays + '天前';
                } else {
                    return date.getFullYear() + '-' + 
                           (date.getMonth() + 1).toString().padStart(2, '0') + '-' + 
                           date.getDate().toString().padStart(2, '0');
                }
            }

            // 工具函数：防XSS
            function escapeHtml(text) {
                if (!text) return '';
                var div = document.createElement('div');
                div.textContent = text;
                return div.innerHTML;
            }

            // 字符串补零方法
            String.prototype.padStart = String.prototype.padStart || function(targetLength, padString) {
                targetLength = targetLength >> 0;
                padString = String(padString || ' ');
                if (this.length > targetLength) {
                    return String(this);
                } else {
                    targetLength = targetLength - this.length;
                    if (targetLength > padString.length) {
                        padString += padString.repeat(targetLength / padString.length);
                    }
                    return padString.slice(0, targetLength) + String(this);
                }
            };
        });
    </script>
</body>
</html>
