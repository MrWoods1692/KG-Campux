<?php
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || strpos($line, '#') === 0) continue;
        list($key, $value) = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($value);
    }
}

loadEnv(__DIR__ . '/../.env');

$db_host = $_ENV['DB_HOST'] ?: 'localhost';
$db_port = $_ENV['DB_PORT'] ?: '3306';
$db_name = $_ENV['DB_DATABASE'];
$db_user = $_ENV['DB_USERNAME'];
$db_pass = $_ENV['DB_PASSWORD'];
// 处理投稿逻辑
$message = '';
$messageType = '';

// 检查是否有投稿提交
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_post'])) {
    // 验证必要字段
    if (empty($_POST['title']) || empty($_POST['content']) || empty($_POST['category'])) {
        $message = '标题、内容和分类不能为空！';
        $messageType = 'error';
    } else {
        // 检查投稿频率限制（30分钟 = 1800秒）
        $lastPostTime = isset($_COOKIE['last_post_time']) ? $_COOKIE['last_post_time'] : 0;
        $currentTime = time();
        
        if ($currentTime - $lastPostTime < 1800) {
            $message = '每30分钟只能投稿一次，请稍后再试！';
            $messageType = 'error';
        } else {
            // 获取用户邮箱（从Cookie读取）
            $userEmail = isset($_COOKIE['user']) ? urldecode($_COOKIE['user']) : '';
            
            // 准备投稿数据（转义特殊字符防XSS）
            $postData = [
                'title' => htmlspecialchars($_POST['title']),
                'content' => $_POST['content'],
                'author' => $userEmail,
                'category' => $_POST['category'],
                'anonymous' => isset($_POST['anonymous']) ? (bool)$_POST['anonymous'] : false,
                'time' => date('Y-m-d H:i:s')
            ];
            
            // 插入到投稿队列数据库
            try {
                $dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset=utf8mb4";
                $pdo = new PDO($dsn, $db_user, $db_pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);

                $stmt = $pdo->prepare("
                    INSERT INTO post_queue (title, content, author_email, category, anonymous, post_time) 
                    VALUES (:title, :content, :author, :category, :anonymous, :post_time)
                ");

                $stmt->execute([
                    'title' => $postData['title'],
                    'content' => $postData['content'],
                    'author' => $postData['author'],
                    'category' => $postData['category'],
                    'anonymous' => $postData['anonymous'] ? 1 : 0,
                    'post_time' => $postData['time']
                ]);

                // 设置投稿时间Cookie（有效期1天）
                setcookie('last_post_time', $currentTime, time() + 86400, '/');
                $message = '投稿成功！正在等待审核...';
                $messageType = 'success';
                
                // 清空表单
                $_POST['title'] = '';
                $_POST['content'] = '';

            } catch (PDOException $e) {
                error_log("数据库插入失败: " . $e->getMessage());
                // 临时开启调试（仅开发环境）
                $message = '投稿失败：' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
}

// 处理图片上传到京东图床API
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_image'])) {
    // 确保返回JSON格式
    header('Content-Type: application/json; charset=utf-8');
    
    try {
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['image'];
            
            // 图片大小限制（5MB）
            if ($file['size'] > 5 * 1024 * 1024) {
                echo json_encode([
                    'success' => false,
                    'message' => '文件大小超过5MB限制'
                ]);
                exit;
            }
            
            // 调用京东图床API上传
            $apiUrl = 'https://api.xinyew.cn/api/jdtc ';
            $ch = curl_init();
            
            $cfile = new CURLFile($file['tmp_name'], $file['type'], $file['name']);
            $postData = ['file' => $cfile];
            
            curl_setopt($ch, CURLOPT_URL, $apiUrl);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            
            $response = curl_exec($ch);
            curl_close($ch);
            
            $result = json_decode($response, true);
            
            if ($result && $result['errno'] === 0) {
                echo json_encode([
                    'success' => true,
                    'url' => $result['data']['url']
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => $result['message'] ?? '图片上传失败'
                ]);
            }
        } else {
            // 处理文件上传错误
            $errorMsg = '请选择要上传的图片';
            if (isset($_FILES['image']['error']) && $_FILES['image']['error'] != UPLOAD_ERR_OK) {
                switch ($_FILES['image']['error']) {
                    case UPLOAD_ERR_INI_SIZE: $errorMsg = '上传文件超过系统限制'; break;
                    case UPLOAD_ERR_FORM_SIZE: $errorMsg = '上传文件超过表单限制'; break;
                    case UPLOAD_ERR_PARTIAL: $errorMsg = '文件仅部分上传'; break;
                    case UPLOAD_ERR_NO_FILE: $errorMsg = '未选择上传文件'; break;
                    case UPLOAD_ERR_NO_TMP_DIR: $errorMsg = '缺少临时文件夹'; break;
                    case UPLOAD_ERR_CANT_WRITE: $errorMsg = '文件写入失败'; break;
                    default: $errorMsg = '上传错误，错误代码: ' . $_FILES['image']['error'];
                }
            }
            echo json_encode([
                'success' => false,
                'message' => $errorMsg
            ]);
        }
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'message' => '图片上传发生错误: ' . $e->getMessage()
        ]);
    }
    exit;
}

// 处理视频上传（修复版）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_video'])) {
    // 确保返回JSON格式
    header('Content-Type: application/json; charset=utf-8');
    $response = ['success' => false, 'message' => '未知错误'];
    
    try {
        // 检查文件上传状态
        if (!isset($_FILES['video']) || $_FILES['video']['error'] !== UPLOAD_ERR_OK) {
            $errorMsg = '请选择要上传的视频';
            if (isset($_FILES['video']['error'])) {
                switch ($_FILES['video']['error']) {
                    case UPLOAD_ERR_INI_SIZE: $errorMsg = '上传文件超过系统限制'; break;
                    case UPLOAD_ERR_FORM_SIZE: $errorMsg = '上传文件超过表单限制'; break;
                    case UPLOAD_ERR_PARTIAL: $errorMsg = '文件仅部分上传'; break;
                    case UPLOAD_ERR_NO_FILE: $errorMsg = '未选择上传文件'; break;
                    case UPLOAD_ERR_NO_TMP_DIR: $errorMsg = '缺少临时文件夹'; break;
                    case UPLOAD_ERR_CANT_WRITE: $errorMsg = '文件写入失败'; break;
                    default: $errorMsg = '上传错误，错误代码: ' . $_FILES['video']['error'];
                }
            }
            throw new Exception($errorMsg);
        }
        
        $file = $_FILES['video'];
        
        // 视频大小限制（50MB）
        if ($file['size'] > 50 * 1024 * 1024) {
            throw new Exception('文件大小超过50MB限制');
        }
        if ($file['size'] == 0) {
            throw new Exception('文件为空');
        }
        
        // 支持的视频格式
        $allowedTypes = ['video/mp4', 'video/mpeg', 'video/quicktime', 'video/x-msvideo', 'video/x-flv'];
        $allowedExtensions = ['mp4', 'mov', 'avi', 'flv', 'm4v'];
        $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        // 验证格式
        if (!in_array($file['type'], $allowedTypes) && !in_array($fileExtension, $allowedExtensions)) {
            throw new Exception('不支持的视频格式。支持格式: MP4, MOV, AVI, FLV, M4V。检测到的类型: ' . $file['type']);
        }
        
        // 生成安全文件名和存储路径
        $safeFilename = preg_replace('/[^a-zA-Z0-9\._-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
        $filename = $safeFilename . '_' . uniqid() . '.' . $fileExtension;
        $uploadDir = '../投稿/uploads/videos/';
        
        // 创建上传目录（若不存在）
        if (!file_exists($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                throw new Exception('无法创建上传目录');
            }
        }
        // 检查目录可写性
        if (!is_writable($uploadDir)) {
            throw new Exception('上传目录不可写');
        }
        
        $destination = $uploadDir . $filename;
        
        // 移动上传文件
        if (move_uploaded_file($file['tmp_name'], $destination)) {
            chmod($destination, 0644); // 设置文件权限
            $videoUrl = $uploadDir . $filename; // 相对路径（可根据实际域名修改为绝对路径）
            
            $response = [
                'success' => true,
                'url' => $videoUrl,
                'message' => '视频上传成功'
            ];
        } else {
            throw new Exception('文件移动失败，可能是权限问题');
        }
        
    } catch (Exception $e) {
        $response = [
            'success' => false,
            'message' => '视频上传失败: ' . $e->getMessage()
        ];
    }
    
    echo json_encode($response);
    exit;
}
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- 本地资源引用 -->
    <script src="../js/tailwind.min.js"></script>
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <link href="../css/font-awesome.min.css" rel="stylesheet">
    <script src="../js/marked.min.js"></script>
    <script src="../js/purify.min.js"></script>
    <link rel="stylesheet" href="../css/prism-tomorrow.min.css">
    <script src="../js/prism.min.js"></script>
    
    <!-- Tailwind配置 -->
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#3b82f6',
                        secondary: '#64748b',
                        neutral: '#f1f5f9',
                        dark: '#0f172a',
                        'editor-bg': '#ffffff',
                        'preview-bg': '#fafafa',
                        'dark-editor-bg': '#1e293b',
                        'dark-preview-bg': '#0f172a',
                    },
                    fontFamily: {
                        sans: ['Inter', 'system-ui', 'sans-serif'],
                        mono: ['Fira Code', 'Consolas', 'Monaco', 'monospace'],
                    },
                    boxShadow: {
                        'toolbar': '0 2px 10px rgba(0, 0, 0, 0.05)',
                        'card': '0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06)',
                    }
                }
            }
        }
    </script>
    
    <!-- 自定义样式 -->
    <style type="text/tailwindcss">
        @layer utilities {
            .content-auto { content-visibility: auto; }
            .toolbar-btn {
                @apply p-2 rounded-md hover:bg-gray-200 dark:hover:bg-gray-700 transition-all duration-200 flex items-center justify-center text-gray-700 dark:text-gray-300 hover:text-primary dark:hover:text-primary;
            }
            .toolbar-btn.active { @apply bg-primary/10 text-primary; }
            .editor-container {
                @apply border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden shadow-card transition-all duration-300;
            }
            .editor-container:hover { @apply shadow-lg; }
            .section-title {
                @apply text-lg font-semibold mb-3 text-gray-800 dark:text-gray-200 flex items-center;
            }
            .section-title i { @apply mr-2 text-primary; }
            .fade-in { animation: fadeIn 0.3s ease-in-out; }
        }
        
        /* 动画定义 */
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        
        /* 自定义滚动条 */
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #ccc; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #aaa; }
        .dark ::-webkit-scrollbar-thumb { background: #444; }
        .dark ::-webkit-scrollbar-thumb:hover { background: #555; }
        
        /* Markdown预览区样式 */
        #preview h1, #preview h2, #preview h3, #preview h4, #preview h5, #preview h6 {
            @apply font-bold text-gray-900 dark:text-gray-100 mt-6 mb-3 pb-1;
        }
        #preview h1 { @apply text-3xl border-b border-gray-200 dark:border-gray-700; }
        #preview h2 { @apply text-2xl border-b border-gray-200 dark:border-gray-700; }
        #preview h3 { @apply text-xl; }
        #preview h4 { @apply text-lg; }
        
        #preview p { @apply my-4 leading-relaxed; }
        #preview ul { @apply my-4 pl-6 list-disc leading-relaxed; }
        #preview ol { @apply my-4 pl-6 list-decimal leading-relaxed; }
        #preview li { @apply my-2; }
        #preview li ul, #preview li ol { @apply my-1 ml-4; }
        
        #preview pre {
            @apply my-4 p-4 rounded-md bg-gray-900 text-gray-100 font-mono text-sm overflow-x-auto;
        }
        #preview code {
            @apply font-mono text-sm px-1.5 py-0.5 rounded bg-gray-100 dark:bg-gray-800;
        }
        #preview pre code { @apply bg-transparent p-0; }
        
        #preview table { @apply w-full my-4 border-collapse; }
        #preview th, #preview td { @apply border border-gray-300 dark:border-gray-700 px-4 py-2 text-left; }
        #preview th { @apply bg-gray-100 dark:bg-gray-800 font-semibold; }
        #preview tr:nth-child(even) { @apply bg-gray-50 dark:bg-gray-800/50; }
        
        #preview a { @apply text-primary hover:underline; }
        #preview img { @apply max-w-full h-auto my-4 rounded-md shadow-sm; }
        #preview video { @apply max-w-full my-4 rounded-md shadow-sm; }
    </style>
</head>
<body class="bg-gray-50 dark:bg-gray-900 text-gray-800 dark:text-gray-200 min-h-screen flex flex-col transition-colors duration-300">
    <!-- 顶部导航（含返回父目录按钮） -->
    <header class="bg-white dark:bg-gray-800 shadow-sm py-3 px-4 sticky top-0 z-30">
        <div class="container mx-auto flex justify-between items-center">
            <div class="flex items-center space-x-4">
                <a href="../" class="toolbar-btn" title="返回">
                    <i class="fa fa-folder-open-o text-lg"></i>
                    <h1 class="text-xl font-semibold">返回</h1>
                </a>
                
            </div>
            <div class="flex items-center space-x-2">
                <button id="themeToggle" class="toolbar-btn" title="切换主题">
                    <i class="fa fa-moon-o dark:hidden"></i>
                    <i class="fa fa-sun-o hidden dark:inline-block"></i>
                </button>
                <button id="draftBtn" class="bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 px-4 py-2 rounded-md transition-all duration-200 shadow-sm hover:shadow">
                    <i class="fa fa-save mr-1"></i> 草稿
                </button>
                <button id="postBtn" class="bg-primary hover:bg-primary/90 text-white px-4 py-2 rounded-md transition-all duration-200 shadow-sm hover:shadow">
                    <i class="fa fa-paper-plane mr-1"></i> 投稿
                </button>
            </div>
        </div>
    </header>

    <!-- 消息提示（投稿成功/失败） -->
    <?php if (!empty($message)): ?>
    <div class="container mx-auto mt-4 px-4 fade-in">
        <div class="p-4 rounded-md <?php echo $messageType === 'success' ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400'; ?> flex items-center">
            <i class="fa <?php echo $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> mr-2"></i>
            <?php echo $message; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- 主内容区 -->
    <main class="flex-grow container mx-auto px-4 py-6">
        <!-- 标题输入框 -->
        <div class="mb-6">
            <h2 class="section-title">
                <i class="fa fa-header"></i> 稿件标题
            </h2>
            <input type="text" id="titleInput" name="title" placeholder="请输入引人注目的稿件标题..." 
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800 focus:outline-none focus:ring-2 focus:ring-primary transition-all duration-200 shadow-sm"
                value="<?php echo isset($_POST['title']) ? htmlspecialchars($_POST['title']) : ''; ?>">
        </div>

        <!-- 分类选择 -->
        <div class="mb-6">
            <h2 class="section-title">
                <i class="fa fa-tags"></i> 稿件分类
            </h2>
            <select id="categorySelect" name="category" 
                class="w-full max-w-md px-4 py-3 border border-gray-300 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800 focus:outline-none focus:ring-2 focus:ring-primary transition-all duration-200 shadow-sm">
                <option value="">请选择稿件分类</option>
                <option value="说说">说说</option>
                <option value="交易">交易</option>
                <option value="树洞">树洞</option>
                <option value="新闻">新闻</option>
                <option value="其他">其他</option>
            </select>
        </div>

        <!-- Markdown编辑器容器 -->
        <div class="editor-container mb-6">
            <!-- 编辑器工具栏 -->
            <div class="bg-gray-100 dark:bg-gray-800 p-2 border-b border-gray-200 dark:border-gray-700 overflow-x-auto shadow-toolbar">
                <div class="flex flex-wrap gap-1 min-w-max">
                    <!-- 文本格式 -->
                    <div class="flex border border-gray-200 dark:border-gray-700 rounded-md p-1">
                        <button class="toolbar-btn" data-command="bold" title="加粗 (Ctrl+B)">
                            <i class="fa fa-bold"></i>
                        </button>
                        <button class="toolbar-btn" data-command="italic" title="斜体 (Ctrl+I)">
                            <i class="fa fa-italic"></i>
                        </button>
                        <button class="toolbar-btn" data-command="strikethrough" title="删除线">
                            <i class="fa fa-strikethrough"></i>
                        </button>
                    </div>

                    <!-- 标题层级 -->
                    <div class="flex border border-gray-200 dark:border-gray-700 rounded-md p-1">
                        <button class="toolbar-btn" data-command="heading" data-value="1" title="标题 1">
                            <i class="fa fa-header"></i> 1
                        </button>
                        <button class="toolbar-btn" data-command="heading" data-value="2" title="标题 2">
                            <i class="fa fa-header"></i> 2
                        </button>
                        <button class="toolbar-btn" data-command="heading" data-value="3" title="标题 3">
                            <i class="fa fa-header"></i> 3
                        </button>
                    </div>

                    <!-- 列表 -->
                    <div class="flex border border-gray-200 dark:border-gray-700 rounded-md p-1">
                        <button class="toolbar-btn" data-command="list" data-value="ul" title="无序列表">
                            <i class="fa fa-list-ul"></i>
                        </button>
                        <button class="toolbar-btn" data-command="list" data-value="ol" title="有序列表">
                            <i class="fa fa-list-ol"></i>
                        </button>
                    </div>

                    <!-- 媒体上传 -->
                    <div class="flex border border-gray-200 dark:border-gray-700 rounded-md p-1">
                        <button class="toolbar-btn" data-command="link" title="链接">
                            <i class="fa fa-link"></i>
                        </button>
                        <button class="toolbar-btn" id="imageUploadBtn" title="图片上传">
                            <i class="fa fa-upload"></i> 图片
                        </button>
                        <button class="toolbar-btn" id="videoUploadBtn" title="视频上传">
                            <i class="fa fa-film"></i> 视频
                        </button>
                    </div>

                    <!-- 格式块 -->
                    <div class="flex border border-gray-200 dark:border-gray-700 rounded-md p-1">
                        <button class="toolbar-btn" data-command="code" title="代码">
                            <i class="fa fa-code"></i>
                        </button>
                        <button class="toolbar-btn" data-command="table" title="表格">
                            <i class="fa fa-table"></i>
                        </button>
                    </div>

                    <!-- 操作按钮 -->
                    <div class="flex border border-gray-200 dark:border-gray-700 rounded-md p-1">
                        <button class="toolbar-btn" data-command="undo" title="撤销 (Ctrl+Z)">
                            <i class="fa fa-undo"></i>
                        </button>
                        <button class="toolbar-btn" data-command="redo" title="重做 (Ctrl+Y)">
                            <i class="fa fa-repeat"></i>
                        </button>
                        <button class="toolbar-btn" id="syncScrollBtn" title="同步滚动">
                            <i class="fa fa-exchange"></i> 同步
                        </button>
                    </div>
                </div>

                <!-- 隐藏的文件上传输入框 -->
                <input type="file" id="imageUploadInput" accept="image/*" class="hidden">
                <input type="file" id="videoUploadInput" accept="video/*" class="hidden">
            </div>

            <!-- 编辑区与预览区（响应式布局） -->
            <div class="flex flex-col md:flex-row">
                <!-- 编辑区 -->
                <div class="w-full md:w-1/2 border-b md:border-b-0 md:border-r border-gray-200 dark:border-gray-700 bg-editor-bg dark:bg-dark-editor-bg">
                    <div class="p-3 bg-gray-100 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 flex justify-between items-center">
                        <span class="font-medium text-sm flex items-center">
                            <i class="fa fa-edit mr-2 text-primary"></i>编辑区
                        </span>
                        <span id="wordCount" class="text-xs text-gray-500 px-2 py-1 bg-gray-200 dark:bg-gray-700 rounded-full">0 个字</span>
                    </div>
                    <textarea id="editor" name="content" rows="20" 
                        class="w-full p-4 bg-transparent border-none focus:outline-none resize-none font-mono text-sm h-[60vh]"
                        placeholder="请使用Markdown格式编写内容..."><?php echo isset($_POST['content']) ? htmlspecialchars($_POST['content']) : ''; ?></textarea>
                </div>

                <!-- 预览区 -->
                <div class="w-full md:w-1/2 bg-preview-bg dark:bg-dark-preview-bg">
                    <div class="p-3 bg-gray-100 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700">
                        <span class="font-medium text-sm flex items-center">
                            <i class="fa fa-eye mr-2 text-primary"></i>预览区
                        </span>
                    </div>
                    <div id="preview" class="p-6 overflow-auto h-[60vh]"></div>
                </div>
            </div>
        </div>

        <!-- 草稿箱 -->
        <div class="mb-6">
            <h2 class="section-title">
                <i class="fa fa-file-text-o"></i> 草稿箱
            </h2>
            <div id="draftsContainer" class="grid gap-3">
                <!-- 无草稿时显示 -->
                <div class="text-gray-500 text-center py-6 border border-dashed rounded-lg bg-white dark:bg-gray-800" id="noDraftsMessage">
                    暂无保存的草稿
                </div>
            </div>
        </div>
    </main>

    <!-- 投稿确认弹窗 -->
    <div id="postModal" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center backdrop-blur-sm">
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl w-full max-w-md p-6 transform transition-all duration-300 scale-95 opacity-0" id="modalContent">
            <h3 class="text-xl font-semibold mb-4 flex items-center">
                <i class="fa fa-paper-plane mr-2 text-primary"></i>确认投稿
            </h3>
            <p class="mb-4 text-gray-600 dark:text-gray-300">请选择投稿方式：</p>
            <form id="postForm" method="post">
                <input type="hidden" name="title" id="modalTitle">
                <input type="hidden" name="content" id="modalContentInput">
                <input type="hidden" name="category" id="modalCategory">
                
                <!-- 匿名/实名选择 -->
                <div class="flex items-center mb-6 p-3 bg-gray-50 dark:bg-gray-700/50 rounded-md">
                    <label class="flex items-center mr-6 cursor-pointer">
                        <input type="radio" name="anonymous" value="0" class="mr-2 accent-primary" checked>
                        <span>实名投稿</span>
                    </label>
                    <label class="flex items-center cursor-pointer">
                        <input type="radio" name="anonymous" value="1" class="mr-2 accent-primary">
                        <span>匿名投稿</span>
                    </label>
                </div>
                
                <!-- 弹窗按钮 -->
                <div class="flex justify-end space-x-3">
                    <button type="button" id="cancelPostBtn" class="px-4 py-2 border border-gray-300 dark:border-gray-700 rounded-md hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors duration-200">
                        取消
                    </button>
                    <button type="submit" name="submit_post" class="px-4 py-2 bg-primary text-white rounded-md hover:bg-primary/90 transition-colors duration-200 shadow-sm hover:shadow">
                        确认投稿
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- 核心功能JS -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // DOM元素缓存
            const elements = {
                editor: document.getElementById('editor'),
                preview: document.getElementById('preview'),
                titleInput: document.getElementById('titleInput'),
                categorySelect: document.getElementById('categorySelect'),
                wordCount: document.getElementById('wordCount'),
                postBtn: document.getElementById('postBtn'),
                postModal: document.getElementById('postModal'),
                modalContent: document.getElementById('modalContent'),
                cancelPostBtn: document.getElementById('cancelPostBtn'),
                postForm: document.getElementById('postForm'),
                modalTitle: document.getElementById('modalTitle'),
                modalContentInput: document.getElementById('modalContentInput'),
                modalCategory: document.getElementById('modalCategory'),
                imageUploadBtn: document.getElementById('imageUploadBtn'),
                imageUploadInput: document.getElementById('imageUploadInput'),
                videoUploadBtn: document.getElementById('videoUploadBtn'),
                videoUploadInput: document.getElementById('videoUploadInput'),
                syncScrollBtn: document.getElementById('syncScrollBtn'),
                draftBtn: document.getElementById('draftBtn'),
                draftsContainer: document.getElementById('draftsContainer'),
                noDraftsMessage: document.getElementById('noDraftsMessage'),
                themeToggle: document.getElementById('themeToggle')
            };
            
            // 检查依赖库
            if (typeof marked === 'undefined') {
                console.error('marked库未加载');
                alert('Markdown编辑器依赖库加载失败，请刷新页面重试');
                return;
            }
            if (typeof DOMPurify === 'undefined') {
                console.error('DOMPurify库未加载');
                alert('HTML净化库加载失败，请刷新页面重试');
                return;
            }
            
            // 编辑器状态管理
            const state = {
                history: [elements.editor.value], // 编辑历史
                historyIndex: 0, // 当前历史索引
                MAX_HISTORY: 100, // 最大历史记录数
                syncScroll: false, // 同步滚动状态
                lastAutoSavedTitle: elements.titleInput.value, // 上次自动保存标题
                lastAutoSavedContent: elements.editor.value, // 上次自动保存内容
                // 主题状态（优先本地存储，其次系统偏好）
                isDarkMode: localStorage.getItem('darkMode') === 'true' || 
                            window.matchMedia('(prefers-color-scheme: dark)').matches
            };
            
            // 初始化主题
            if (state.isDarkMode) {
                document.documentElement.classList.add('dark');
            }
            
            /* ------------------------------ 核心功能函数 ------------------------------ */
            // 1. 更新预览区（Markdown转HTML）
            function updatePreview() {
                try {
                    const markdown = elements.editor.value;

                    // 1. 先用 marked 解析 Markdown
                    const rawHtml = marked(markdown);

                    // 2. 用 DOMPurify 净化，但允许 <video> 和 <source>
                    const cleanHtml = DOMPurify.sanitize(rawHtml, {
                        ADD_TAGS: ['video', 'source'],
                        ADD_ATTR: ['controls', 'width', 'height', 'src', 'type']
                    });

                    elements.preview.innerHTML = cleanHtml;

                    // 3. 高亮代码
                    Prism.highlightAllUnder(elements.preview);

                    // 4. 更新字数
                    elements.wordCount.textContent = `${markdown.length} 个字`;
                    saveToHistory();
                    if (state.syncScroll) syncScrollPositions();
                } catch (error) {
                    console.error('预览更新失败:', error);
                    elements.preview.innerHTML = `<div class="text-red-500 p-4">预览生成失败: ${error.message}</div>`;
                }
            }
                        
            // 2. 保存编辑历史
            function saveToHistory() {
                // 内容无变化则不保存
                if (state.history[state.historyIndex] === elements.editor.value) return;
                
                // 清除当前索引后的历史（避免分支历史）
                if (state.historyIndex < state.history.length - 1) {
                    state.history = state.history.slice(0, state.historyIndex + 1);
                }
                
                // 添加新历史
                state.history.push(elements.editor.value);
                state.historyIndex++;
                
                // 限制历史记录数量
                if (state.history.length > state.MAX_HISTORY) {
                    state.history.shift();
                    state.historyIndex--;
                }
            }
            
            // 3. 执行Markdown命令（加粗、标题等）
            function executeCommand(command, value = null) {
                const start = elements.editor.selectionStart;
                const end = elements.editor.selectionEnd;
                const selectedText = elements.editor.value.substring(start, end);
                let newText = '';
                let cursorOffset = 0; // 光标偏移量（插入内容后光标位置）
                
                switch(command) {
                    case 'bold':
                        newText = `**${selectedText || '粗体文本'}**`;
                        cursorOffset = selectedText ? 0 : 4;
                        break;
                    case 'italic':
                        newText = `*${selectedText || '斜体文本'}*`;
                        cursorOffset = selectedText ? 0 : 2;
                        break;
                    case 'strikethrough':
                        newText = `~~${selectedText || '删除线文本'}~~`;
                        cursorOffset = selectedText ? 0 : 4;
                        break;
                    case 'heading':
                        const level = value;
                        newText = `${'#'.repeat(level)} ${selectedText || `标题 ${level}`}`;
                        cursorOffset = selectedText ? 0 : level + 2;
                        break;
                    case 'list':
                        newText = value === 'ul' 
                            ? `- ${selectedText || '列表项'}` 
                            : `1. ${selectedText || '列表项'}`;
                        cursorOffset = selectedText ? 0 : 3;
                        break;
                    case 'link':
                        const linkText = selectedText || '链接文本';
                        const url = prompt('请输入链接地址:', 'https://');
                        if (!url) return; // 取消则不执行
                        newText = `[${linkText}](${url})`;
                        cursorOffset = selectedText ? 0 : linkText.length + 3;
                        break;
                    case 'code':
                        if (selectedText.includes('\n')) {
                            newText = "```\n" + selectedText + "\n```"; // 代码块
                        } else {
                            newText = `\`${selectedText || '代码'}\``; // 行内代码
                        }
                        cursorOffset = selectedText ? 0 : 1;
                        break;
                    case 'table':
                        // 默认3列表格模板
                        newText = `| 表头1 | 表头2 | 表头3 |\n| --- | --- | --- |\n| 内容1 | 内容2 | 内容3 |`;
                        cursorOffset = 0;
                        break;
                    case 'undo':
                        undo();
                        return;
                    case 'redo':
                        redo();
                        return;
                    default:
                        return;
                }
                
                // 替换选中内容并设置光标位置
                elements.editor.value = elements.editor.value.substring(0, start) + newText + elements.editor.value.substring(end);
                const newCursorPos = start + newText.length - cursorOffset;
                elements.editor.focus();
                elements.editor.setSelectionRange(newCursorPos, newCursorPos);
                
                // 更新预览
                updatePreview();
            }
            
            // 4. 撤销操作
            function undo() {
                if (state.historyIndex > 0) {
                    state.historyIndex--;
                    elements.editor.value = state.history[state.historyIndex];
                    updatePreview();
                    elements.editor.focus();
                }
            }
            
            // 5. 重做操作
            function redo() {
                if (state.historyIndex < state.history.length - 1) {
                    state.historyIndex++;
                    elements.editor.value = state.history[state.historyIndex];
                    updatePreview();
                    elements.editor.focus();
                }
            }
            
            // 6. 同步滚动（编辑区与预览区）
            function syncScrollPositions() {
                // 计算编辑区滚动比例
                const editorScrollPercent = elements.editor.scrollTop / 
                                           (elements.editor.scrollHeight - elements.editor.clientHeight || 1);
                
                // 设置预览区滚动位置
                const previewScrollTarget = editorScrollPercent * 
                                           (elements.preview.scrollHeight - elements.preview.clientHeight || 1);
                
                elements.preview.scrollTo({
                    top: previewScrollTarget,
                    behavior: 'auto' // 关闭平滑滚动以提高响应速度
                });
            }
            
            // 7. 图片上传（调用京东图床）
            function uploadImage(file) {
                const formData = new FormData();
                formData.append('image', file);
                formData.append('upload_image', '1');
                
                // 按钮加载状态
                const originalBtnHtml = elements.imageUploadBtn.innerHTML;
                elements.imageUploadBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> 上传中';
                elements.imageUploadBtn.disabled = true;
                
                // 发送上传请求
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // 插入图片Markdown语法
                        const start = elements.editor.selectionStart;
                        const end = elements.editor.selectionEnd;
                        const altText = elements.editor.value.substring(start, end) || '上传的图片';
                        const imageMd = `![${altText}](${data.url})`;
                        
                        elements.editor.value = elements.editor.value.substring(0, start) + imageMd + elements.editor.value.substring(end);
                        elements.editor.focus();
                        elements.editor.setSelectionRange(start + imageMd.length, start + imageMd.length);
                        updatePreview();
                    } else {
                        alert('图片上传失败: ' + (data.message || '未知错误'));
                    }
                })
                .catch(error => {
                    console.error('图片上传错误:', error);
                    alert('图片上传失败，请重试');
                })
                .finally(() => {
                    // 恢复按钮状态
                    elements.imageUploadBtn.innerHTML = originalBtnHtml;
                    elements.imageUploadBtn.disabled = false;
                });
            }
            
            // 8. 视频上传（本地存储）
            function uploadVideo(file) {
                // 按钮加载状态
                const originalBtnHtml = elements.videoUploadBtn.innerHTML;
                elements.videoUploadBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> 上传中';
                elements.videoUploadBtn.disabled = true;
                
                // 构建FormData
                const formData = new FormData();
                formData.append('video', file);
                formData.append('upload_video', '1');
                
                // 发送上传请求
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    if (!response.ok) throw new Error(`HTTP错误: ${response.status}`);
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        // 插入视频HTML标签
                        const start = elements.editor.selectionStart;
                        const end = elements.editor.selectionEnd;
                        const videoHtml = `<video controls width="100%" src="${data.url}"></video>`;
                        
                        elements.editor.value = elements.editor.value.substring(0, start) + videoHtml + elements.editor.value.substring(end);
                        elements.editor.focus();
                        elements.editor.setSelectionRange(start + videoHtml.length, start + videoHtml.length);
                        updatePreview();
                        alert('视频上传成功！');
                    } else {
                        alert('视频上传失败: ' + (data.message || '未知错误'));
                    }
                })
                .catch(error => {
                    console.error('视频上传错误:', error);
                    alert('视频上传失败: ' + error.message);
                })
                .finally(() => {
                    // 恢复按钮状态
                    elements.videoUploadBtn.innerHTML = originalBtnHtml;
                    elements.videoUploadBtn.disabled = false;
                });
            }
            
            // 9. 保存草稿（本地存储）
            function saveDraft() {
                // 空内容不保存
                if (!elements.titleInput.value.trim() && !elements.editor.value.trim()) {
                    alert('标题和内容都为空，无法保存草稿');
                    return;
                }
                
                // 构建草稿数据
                const draft = {
                    id: Date.now(), // 唯一ID（时间戳）
                    title: elements.titleInput.value.trim() || '无标题草稿',
                    content: elements.editor.value,
                    category: elements.categorySelect.value,
                    timestamp: new Date().toISOString() // 保存时间
                };
                
                // 读取现有草稿（最多保存10条）
                let drafts = JSON.parse(localStorage.getItem('markdownDrafts') || '[]');
                drafts.unshift(draft); // 新增草稿放最前面
                if (drafts.length > 10) drafts = drafts.slice(0, 10);
                
                // 保存到本地存储
                localStorage.setItem('markdownDrafts', JSON.stringify(drafts));
                
                // 更新草稿列表UI
                loadDrafts();
                
                // 临时提示
                showTemporaryMessage('草稿保存成功');
            }
            
            // 10. 加载草稿列表
            function loadDrafts() {
                elements.draftsContainer.innerHTML = '';
                const drafts = JSON.parse(localStorage.getItem('markdownDrafts') || '[]');
                
                // 无草稿时显示提示
                if (drafts.length === 0) {
                    elements.draftsContainer.appendChild(elements.noDraftsMessage);
                    return;
                }
                
                // 渲染草稿列表
                drafts.forEach(draft => {
                    const draftEl = document.createElement('div');
                    draftEl.className = 'bg-white dark:bg-gray-800 p-4 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 transition-all duration-200 hover:shadow-md overflow-hidden';
                    
                    // 格式化时间
                    const date = new Date(draft.timestamp);
                    const formattedDate = date.toLocaleString();
                    
                    draftEl.innerHTML = `
                        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-start mb-2 gap-2">
                            <h3 class="font-medium break-words sm:max-w-[70%]">${draft.title}</h3>
                            <span class="text-xs text-gray-500 flex-shrink-0">${formattedDate}</span>
                        </div>
                        <div class="text-sm text-gray-600 dark:text-gray-400 mb-3 line-clamp-2 break-words">
                            ${draft.content.substring(0, 100)}${draft.content.length > 100 ? '...' : ''}
                        </div>
                        <div class="flex justify-end space-x-2 mt-1 flex-wrap gap-2">
                            <button class="load-draft-btn text-sm px-3 py-1 bg-primary/10 text-primary rounded hover:bg-primary/20 transition-colors flex-shrink-0" data-id="${draft.id}">
                                加载
                            </button>
                            <button class="delete-draft-btn text-sm px-3 py-1 bg-red-100 text-red-600 dark:bg-red-900/30 dark:text-red-400 rounded hover:bg-red-200 dark:hover:bg-red-900/50 transition-colors flex-shrink-0" data-id="${draft.id}">
                                删除
                            </button>
                        </div>
                    `;
                    
                    elements.draftsContainer.appendChild(draftEl);
                });
                
                // 绑定草稿操作事件
                bindDraftEvents();
            }
            
            // 11. 绑定草稿加载/删除事件
            function bindDraftEvents() {
                // 加载草稿
                document.querySelectorAll('.load-draft-btn').forEach(btn => {
                    btn.addEventListener('click', function() {
                        const draftId = parseInt(this.getAttribute('data-id'));
                        const drafts = JSON.parse(localStorage.getItem('markdownDrafts') || '[]');
                        const draft = drafts.find(d => d.id === draftId);
                        
                        if (draft) {
                            elements.titleInput.value = draft.title;
                            elements.editor.value = draft.content;
                            elements.categorySelect.value = draft.category || '';
                            updatePreview();
                            
                            // 重置编辑历史
                            state.history = [elements.editor.value];
                            state.historyIndex = 0;
                            
                            showTemporaryMessage('草稿加载成功');
                        }
                    });
                });
                
                // 删除草稿
                document.querySelectorAll('.delete-draft-btn').forEach(btn => {
                    btn.addEventListener('click', function() {
                        const draftId = parseInt(this.getAttribute('data-id'));
                        if (confirm('确定要删除这个草稿吗？删除后无法恢复')) {
                            let drafts = JSON.parse(localStorage.getItem('markdownDrafts') || '[]');
                            drafts = drafts.filter(d => d.id !== draftId);
                            localStorage.setItem('markdownDrafts', JSON.stringify(drafts));
                            loadDrafts();
                        }
                    });
                });
            }
            
            // 12. 显示临时提示消息
            function showTemporaryMessage(text) {
                // 移除现有提示
                const existingMsg = document.querySelector('.temp-message');
                if (existingMsg) existingMsg.remove();
                
                // 创建新提示
                const msgEl = document.createElement('div');
                msgEl.className = 'temp-message fixed bottom-4 right-4 bg-primary text-white px-4 py-2 rounded-md shadow-lg z-40 fade-in';
                msgEl.textContent = text;
                document.body.appendChild(msgEl);
                
                // 4秒后自动消失
                setTimeout(() => {
                    msgEl.style.opacity = '0';
                    msgEl.style.transition = 'opacity 0.3s ease';
                    setTimeout(() => msgEl.remove(), 300);
                }, 4000);
            }
            
            // 13. 自动保存草稿（每2分钟）
            function setupAutoSave() {
                setInterval(() => {
                    // 仅当内容变化时自动保存
                    if ((elements.titleInput.value !== state.lastAutoSavedTitle || 
                         elements.editor.value !== state.lastAutoSavedContent) && 
                        (elements.titleInput.value.trim() || elements.editor.value.trim())) {
                        saveDraft();
                        state.lastAutoSavedTitle = elements.titleInput.value;
                        state.lastAutoSavedContent = elements.editor.value;
                    }
                }, 120000); // 120秒 = 2分钟
            }
            
            // 14. 切换主题（亮色/暗色）
            function toggleTheme() {
                state.isDarkMode = !state.isDarkMode;
                localStorage.setItem('darkMode', state.isDarkMode);
                
                if (state.isDarkMode) {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
                
                // 重新高亮代码（适配主题）
                Prism.highlightAllUnder(elements.preview);
            }
            
            // 15. 显示投稿弹窗
            function showPostModal() {
                // 表单验证
                if (!elements.titleInput.value.trim()) {
                    alert('请输入稿件标题');
                    elements.titleInput.focus();
                    return;
                }
                if (!elements.editor.value.trim()) {
                    alert('请输入稿件内容');
                    elements.editor.focus();
                    return;
                }
                if (!elements.categorySelect.value) {
                    alert('请选择稿件分类');
                    elements.categorySelect.focus();
                    return;
                }
                
                // 填充弹窗表单数据
                elements.modalTitle.value = elements.titleInput.value;
                elements.modalContentInput.value = elements.editor.value;
                elements.modalCategory.value = elements.categorySelect.value;
                
                // 显示弹窗（带动画）
                elements.postModal.classList.remove('hidden');
                setTimeout(() => {
                    elements.modalContent.classList.remove('scale-95', 'opacity-0');
                    elements.modalContent.classList.add('scale-100', 'opacity-100');
                }, 10);
            }
            
            // 16. 隐藏投稿弹窗
            function hidePostModal() {
                elements.modalContent.classList.remove('scale-100', 'opacity-100');
                elements.modalContent.classList.add('scale-95', 'opacity-0');
                
                // 动画结束后隐藏弹窗
                setTimeout(() => {
                    elements.postModal.classList.add('hidden');
                }, 300);
            }
            
            /* ------------------------------ 事件绑定 ------------------------------ */
            // 1. 编辑区输入事件（实时更新预览）
            elements.editor.addEventListener('input', updatePreview);
            
            // 2. 编辑区滚动事件（同步预览区）
            elements.editor.addEventListener('scroll', function() {
                if (state.syncScroll) syncScrollPositions();
            });
            
            // 3. 预览区滚动事件（同步编辑区）
            elements.preview.addEventListener('scroll', function() {
                if (state.syncScroll) {
                    const previewScrollPercent = elements.preview.scrollTop / 
                                               (elements.preview.scrollHeight - elements.preview.clientHeight || 1);
                    elements.editor.scrollTop = previewScrollPercent * 
                                              (elements.editor.scrollHeight - elements.editor.clientHeight || 1);
                }
            });
            
            // 4. 工具栏按钮点击事件
            document.querySelectorAll('.toolbar-btn[data-command]').forEach(btn => {
                btn.addEventListener('click', function() {
                    const command = this.getAttribute('data-command');
                    const value = this.getAttribute('data-value');
                    executeCommand(command, value);
                });
            });
            
            // 5. 图片上传按钮点击（触发隐藏输入框）
            elements.imageUploadBtn.addEventListener('click', function() {
                elements.imageUploadInput.click();
            });
            // 图片选择后上传
            elements.imageUploadInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    uploadImage(this.files[0]);
                    this.value = ''; // 重置输入框（允许重复选择同一文件）
                }
            });
            
            // 6. 视频上传按钮点击（触发隐藏输入框）
            elements.videoUploadBtn.addEventListener('click', function() {
                elements.videoUploadInput.click();
            });
            // 视频选择后上传
            elements.videoUploadInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    uploadVideo(this.files[0]);
                    this.value = ''; // 重置输入框
                }
            });
            
            // 7. 同步滚动按钮切换
            elements.syncScrollBtn.addEventListener('click', function() {
                state.syncScroll = !state.syncScroll;
                this.classList.toggle('active', state.syncScroll);
                if (state.syncScroll) syncScrollPositions(); // 立即同步一次
            });
            
            // 8. 投稿按钮点击（显示弹窗）
            elements.postBtn.addEventListener('click', showPostModal);
            
            // 9. 取消投稿按钮点击（隐藏弹窗）
            elements.cancelPostBtn.addEventListener('click', hidePostModal);
            
            // 10. 点击弹窗外部关闭弹窗
            elements.postModal.addEventListener('click', function(e) {
                if (e.target === this) hidePostModal();
            });
            
            // 11. 保存草稿按钮点击
            elements.draftBtn.addEventListener('click', saveDraft);
            
            // 12. 主题切换按钮点击
            elements.themeToggle.addEventListener('click', toggleTheme);
            
            // 13. 键盘快捷键
            document.addEventListener('keydown', function(e) {
                // Ctrl+B：加粗
                if (e.ctrlKey && e.key === 'b') {
                    e.preventDefault();
                    executeCommand('bold');
                }
                // Ctrl+I：斜体
                else if (e.ctrlKey && e.key === 'i') {
                    e.preventDefault();
                    executeCommand('italic');
                }
                // Ctrl+Z：撤销
                else if (e.ctrlKey && e.key === 'z') {
                    e.preventDefault();
                    undo();
                }
                // Ctrl+Y：重做
                else if (e.ctrlKey && e.key === 'y') {
                    e.preventDefault();
                    redo();
                }
                // Esc：关闭弹窗
                else if (e.key === 'Escape' && !elements.postModal.classList.contains('hidden')) {
                    hidePostModal();
                }
            });
            
            /* ------------------------------ 初始化 ------------------------------ */
            updatePreview(); // 初始渲染预览区
            loadDrafts(); // 加载草稿列表
            setupAutoSave(); // 启动自动保存
        });
    </script>
</body>
</html>