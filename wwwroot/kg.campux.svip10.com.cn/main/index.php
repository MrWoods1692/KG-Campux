<?php
/* ================= 0. 自动加载 & 环境变量 ================= */
require_once __DIR__ . '/../vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

/* ----------------- 读取 .env ----------------- */
function loadEnv(string $path): void
{
    if (!file_exists($path)) throw new RuntimeException('.env 不存在');
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2)) + ['', ''];
        if ($k !== '' && !isset($_ENV[$k])) {
            putenv("$k=$v");
            $_ENV[$k] = $v;
        }
    }
}
loadEnv(__DIR__ . '/../.env');

/* ----------------- 连接数据库 ----------------- */
$dsn = 'mysql:host=' . getenv('DB_HOST') . ';dbname=' . getenv('DB_DATABASE') .
       ';port=' . (getenv('DB_PORT') ?: 3306) . ';charset=utf8mb4';
$opt = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];
try {
    $pdo = new PDO($dsn, getenv('DB_USERNAME'), getenv('DB_PASSWORD'), $opt);
} catch (PDOException $e) {
    header('Content-Type: application/json');
    die(json_encode(['status' => 'error', 'message' => '数据库连接失败: ' . $e->getMessage()]));
}

/* ================= 1. 工具函数 ================= */
function createMissingTables(PDO $pdo): void
{
    // 只建 likes 即可，user 表已存在
    $pdo->exec("CREATE TABLE IF NOT EXISTS likes (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        post_id    INT NOT NULL,
        user_id    VARCHAR(255) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_post_user (post_id,user_id),
        KEY idx_post (post_id),
        KEY idx_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户点赞记录'");
}

function isAuthor(int $postId, string $userEmail, PDO $pdo): bool
{
    $st = $pdo->prepare('SELECT author_email FROM posts WHERE id = :id LIMIT 1');
    $st->execute(['id' => $postId]);
    return $st->fetchColumn() === $userEmail;
}

function isAdmin(string $email, PDO $pdo): bool
{
    // 只读 .env 管理员列表
    $i = 1;
    while (($env = getenv("ADMIN_{$i}_EMAIL")) !== false) {
        if (strcasecmp($env, $email) === 0) return true;
        $i++;
    }
    return false;
}

function verifyAdminPassword(string $email, string $pwd, PDO $pdo): bool
{
    // 只认 .env 里的密码（已哈希）
    $i = 1;
    while (($envMail = getenv("ADMIN_{$i}_EMAIL")) !== false) {
        $envPwd = getenv("ADMIN_{$i}_PASSWORD");
        if (strcasecmp($envMail, $email) === 0 && password_verify($pwd, $envPwd)) {
            return true;
        }
        $i++;
    }
    return false;
}

function getPostLikeCount(int $postId, PDO $pdo): int
{
    $stmt = $pdo->prepare('SELECT likes FROM posts WHERE id = ?');
    $stmt->execute([$postId]);
    return (int) $stmt->fetchColumn();
}

function hasUserLikedPost(int $postId, string $userId, PDO $pdo): bool
{
    $st = $pdo->prepare('SELECT 1 FROM likes WHERE post_id = ? AND user_id = ?');
    $st->execute([$postId, $userId]);
    return $st->fetchColumn() !== false;
}

/* ================= 2. 初始化数据表 ================= */
createMissingTables($pdo);

/* ================= 3. 当前用户 & 管理员身份 ================= */
$currentUser = $_COOKIE['user'] ?? '';
$isAdmin     = isAdmin($currentUser, $pdo);   // 纯 .env 判断


/* 随机背景图 */
$bgs = ['bg1.png', 'bg2.png', 'bg3.png'];
$randomBg = $bgs[array_rand($bgs)];

/* ================= 4. POST 业务 ================= */
// 用户删自己稿件
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_delete_post'])) {
    header('Content-Type: application/json');
    $resp = ['status' => 'error', 'message' => '操作失败'];
    try {
        $postId = (int)($_POST['post_id'] ?? 0);
        if (!$postId) throw new Exception('缺少稿件ID');
        if (!$currentUser) throw new Exception('用户未登录');
        if (!isAuthor($postId, $currentUser, $pdo)) throw new Exception('您没有权限删除此稿件');

        $pdo->prepare('DELETE FROM posts WHERE id = ?')->execute([$postId]);
        $resp = ['status' => 'success', 'message' => '稿件已成功删除'];
    } catch (Throwable $e) {
        $resp['message'] = $e->getMessage();
    }
    exit(json_encode($resp));
}

// ================= 管理员删稿件 =================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_post'])) {
    header('Content-Type: application/json');
    $resp = ['status' => 'error', 'message' => '操作失败'];

    $postId   = (int)($_POST['post_id']   ?? 0);
    $admEmail = trim($_POST['admin_email'] ?? '');
    $admPwd   = $_POST['admin_password']  ?? '';

    if (!$postId || !$admEmail || !$admPwd) {
        $resp['message'] = '请填写完整信息';
        exit(json_encode($resp));
    }

    if (!verifyAdminPassword($admEmail, $admPwd, $pdo)) {
        $resp['message'] = '管理员邮箱或密码错误';
        exit(json_encode($resp));
    }

    // 取作者信息
    $st = $pdo->prepare('SELECT author_email, created_at, content FROM posts WHERE id = ?');
    $st->execute([$postId]);
    $author = $st->fetch();
    if (!$author) {
        $resp['message'] = '稿件不存在';
        exit(json_encode($resp));
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM posts WHERE id = ?')->execute([$postId]);
        $pdo->commit();

        // 邮件通知
        if ($author['author_email']) {
            try {
                $mail = new PHPMailer(true);
                $mail->isSMTP();
                $mail->CharSet  = 'UTF-8';          // 关键：字符集
                $mail->Encoding = 'base64';        // 关键：编码方式
                $mail->Host       = getenv('MAIL_HOST');
                $mail->SMTPAuth   = true;
                $mail->Username   = getenv('MAIL_USERNAME');
                $mail->Password   = getenv('MAIL_PASSWORD');
                $mail->SMTPSecure = getenv('MAIL_ENCRYPTION') ?: PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = getenv('MAIL_PORT') ?: 587;
                $mail->setFrom(getenv('MAIL_FROM_ADDRESS'), getenv('MAIL_FROM_NAME') ?: '校园墙管理');
                $mail->addAddress($author['author_email']);
                $mail->isHTML(true);
                $mail->Subject = '您的校园墙稿件已被删除';

                // HTML邮件内容
                $mail->Body    = '
                <!DOCTYPE html>
                <html lang="zh-CN">
                <head>
                    <meta charset="UTF-8">
                    <meta name="viewport" content="width=device-width, initial-scale=1.0">
                    <title>您的校园墙稿件已被删除</title>
                </head>
                <body style="margin: 0; padding: 0; font-family: \'Microsoft YaHei\', Arial, sans-serif; background-color: #f5f7fa;">
                    <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color: #f5f7fa; padding: 20px 0;">
                        <tr>
                            <td align="center">
                                <!-- 邮件容器 -->
                                <table width="90%" max-width="600px" border="0" cellspacing="0" cellpadding="0" style="background-color: #ffffff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow: hidden;">
                                    <!-- 邮件头部 -->
                                    <tr>
                                        <td style="background-color: #3498db; padding: 25px 30px;">
                                            <h1 style="margin: 0; color: #ffffff; font-size: 22px; font-weight: 600;">校园墙管理通知</h1>
                                        </td>
                                    </tr>
                                    
                                    <!-- 邮件内容 -->
                                    <tr>
                                        <td style="padding: 30px;">
                                            <p style="margin: 0 0 20px 0; color: #333333; line-height: 1.6;">您好，</p>
                                            
                                            <p style="margin: 0 0 20px 0; color: #333333; line-height: 1.6;">
                                                很抱歉地通知您，您发布的校园墙稿件已被管理员删除。
                                            </p>
                                            
                                            <!-- 稿件信息卡片 -->
                                            <div style="background-color: #f8f9fa; border-left: 4px solid #e74c3c; padding: 15px; margin: 20px 0; border-radius: 0 4px 4px 0;">
                                                <p style="margin: 0 0 10px 0; color: #555555; font-weight: 600;">稿件信息：</p>
                                                <p style="margin: 0 0 8px 0; color: #555555;">ID: <span style="font-family: monospace;">' . $postId . '</span></p>
                                                <p style="margin: 0 0 8px 0; color: #555555;">发布时间：' . $author['created_at'] . '</p>
                                            </div>
                                            
                                            <p style="margin: 0 0 15px 0; color: #333333; line-height: 1.6;">原文内容：</p>
                                            
                                            <div style="background-color: #f8f9fa; padding: 15px; border-radius: 4px; margin: 0 0 25px 0; font-size: 14px; color: #444444; line-height: 1.6;">
                                                ' . nl2br(htmlspecialchars($author['content'])) . '
                                            </div>
                                            
                                            <p style="margin: 0 0 20px 0; color: #333333; line-height: 1.6;">
                                                如有疑问，请联系管理员了解具体原因。感谢您的理解与配合。
                                            </p>
                                            
                                            <p style="margin: 0; color: #333333; line-height: 1.6;">此致<br>校园墙管理团队</p>
                                        </td>
                                    </tr>
                                    
                                    <!-- 邮件底部 -->
                                    <tr>
                                        <td style="background-color: #f8f9fa; padding: 20px 30px; font-size: 12px; color: #777777; text-align: center; border-top: 1px solid #eeeeee;">
                                            <p style="margin: 0 0 5px 0;">这是一封自动发送的系统邮件，请勿直接回复。</p>
                                            <p style="margin: 0;">© ' . date('Y') . ' KG-Campux</p>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                </body>
                </html>
                ';

                $mail->send();

                $resp = ['status' => 'success', 'message' => '稿件已删除并邮件通知投稿者'];
            } catch (Exception $e) {
                $resp = ['status' => 'success', 'message' => '稿件已删除，但邮件通知失败：' . $mail->ErrorInfo];
            }
        } else {
            $resp = ['status' => 'success', 'message' => '稿件已成功删除（匿名稿件，无需通知）'];
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $resp = ['status' => 'error', 'message' => '删除失败：' . $e->getMessage()];
    }

    exit(json_encode($resp));
}

// 点赞/取消点赞
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['like_post'])) {
    header('Content-Type: application/json');
    $resp = ['status' => 'error', 'message' => '操作失败'];
    try {
        $postId = (int)($_POST['post_id'] ?? 0);
        if (!$postId) throw new Exception('缺少稿件ID');
        if (!$currentUser) throw new Exception('用户未登录');

        // 是否存在稿件
        $stmt = $pdo->prepare('SELECT 1 FROM posts WHERE id = ?');
        $stmt->execute([$postId]);
        if (!$stmt->fetchColumn()) {
            throw new Exception('稿件不存在');
        }

        if (hasUserLikedPost($postId, $currentUser, $pdo)) {
            // 取消点赞
            $pdo->prepare('DELETE FROM likes WHERE post_id = ? AND user_id = ?')->execute([$postId, $currentUser]);
            $pdo->prepare('UPDATE posts SET likes = likes - 1 WHERE id = ?')->execute([$postId]);
            $resp = ['status' => 'success', 'action' => 'unlike', 'new_count' => getPostLikeCount($postId, $pdo)];
        } else {
            // 点赞
            $pdo->prepare('INSERT INTO likes(post_id,user_id) VALUES (?,?)')->execute([$postId, $currentUser]);
            $pdo->prepare('UPDATE posts SET likes = likes + 1 WHERE id = ?')->execute([$postId]);
            $resp = ['status' => 'success', 'action' => 'like', 'new_count' => getPostLikeCount($postId, $pdo)];
        }
    } catch (Throwable $e) {
        $resp['message'] = $e->getMessage();
    }
    exit(json_encode($resp));
}

// AJAX 筛选
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['filter_posts'])) {
    header('Content-Type: application/json');
    try {
        $category = trim($_POST['category'] ?? '');
        $month    = trim($_POST['month']    ?? '');
        $sort     = trim($_POST['sort']     ?: 'newest');
        $offset   = max(0, (int)($_POST['offset'] ?? 0));
        $limit    = 20;

        $where = '';
        $args  = [];
        if ($category !== '') {
            $where .= ' AND category = :cat';
            $args['cat'] = $category;
        }
        if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month)) {
            $where .= ' AND DATE_FORMAT(created_at,"%Y-%m") = :mon';
            $args['mon'] = $month;
        }

        $order = match ($sort) {
            'most_likes'    => 'likes DESC, created_at DESC',
            'most_comments' => 'comments DESC, created_at DESC',
            default         => 'created_at DESC',
        };

        // 总件数
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE 1=1 $where");
        $stmt->execute($args);
        $total = (int) $stmt->fetchColumn();

        // 分页数据
        $stmt = $pdo->prepare("SELECT * FROM posts WHERE 1=1 $where ORDER BY $order LIMIT :lim OFFSET :off");
        foreach ($args as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $posts = $stmt->fetchAll();

        // 拼 HTML
        ob_start();
        if (!$posts) {
            echo '<div class="col-span-full text-center p-8">暂无匹配稿件</div>';
        } else {
            foreach ($posts as $i => $p) {
                $userLiked = hasUserLikedPost($p['id'], $currentUser, $pdo);
                $isOwner   = isAuthor($p['id'], $currentUser, $pdo);
                /* 下面把你原来卡片 HTML 搬过来即可，这里简写 */
                ?>
                <div class="card-hover" data-post-id="<?=$p['id']?>">
                  <!-- 作者、内容、点赞、删除按钮等 -->
                  <div class="p-4"><?=htmlspecialchars($p['content'])?></div>
                  <?php if ($isOwner): ?>
                    <button class="user-delete-post-btn" data-post-id="<?=$p['id']?>">删除我的稿件</button>
                  <?php endif; ?>
                  <?php if ($isAdmin): ?>
                    <button class="delete-post-btn" data-post-id="<?=$p['id']?>">管理员删除</button>
                  <?php endif; ?>
                </div>
                <?php
            }
        }
        $html = ob_get_clean();

        exit(json_encode([
            'status'    => 'success',
            'html'      => $html,
            'total'     => $total,
            'has_more'  => $offset + $limit < $total,
            'next_offset'=> $offset + $limit,
        ]));
    } catch (Throwable $e) {
        exit(json_encode(['status' => 'error', 'message' => '查询失败']));
    }
}

/* ================= 5. 普通 GET：首次加载 ================= */
$category = isset($_GET['category']) ? trim($_GET['category']) : '';
$month    = isset($_GET['month'])    ? trim($_GET['month'])    : '';
$sort     = isset($_GET['sort'])     ? trim($_GET['sort'])     : 'newest';
$offset   = max(0, (int)($_GET['offset'] ?? 0));
$limit    = 20;

$where = '';
$args  = [];
if ($category !== '') {
    $where .= ' AND category = :cat';
    $args['cat'] = $category;
}
if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month)) {
    $where .= ' AND DATE_FORMAT(created_at,"%Y-%m") = :mon';
    $args['mon'] = $month;
}
$order = match ($sort) {
    'most_likes'    => 'likes DESC, created_at DESC',
    'most_comments' => 'comments DESC, created_at DESC',
    default         => 'created_at DESC',
};

// 1. 准备
$st = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE 1=1 $where");

// 2. 绑定参数
foreach ($args as $k => $v) {
    $st->bindValue($k, $v);
}

// 3. 执行
$st->execute();

// 4. 取值
$total = (int) $st->fetchColumn();

$stmt = $pdo->prepare("SELECT * FROM posts WHERE 1=1 $where ORDER BY $order LIMIT :lim OFFSET :off");
foreach ($args as $k=>$v) $stmt->bindValue($k, $v);
$stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$stmt->execute();
$posts = $stmt->fetchAll();

/* 分类 / 月份下拉数据 */
$categories = $pdo->query("SELECT DISTINCT category FROM posts WHERE category!='' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
$months     = $pdo->query("SELECT DISTINCT DATE_FORMAT(created_at,'%Y-%m') FROM posts ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN);

/* ================= 6. 前端需要的外置变量 ================= */
$isAdmin = isAdmin($currentUser, $pdo);
/* 后面直接接你原来的 HTML 即可 */
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>
var _hmt = _hmt || [];
(function() {
  var hm = document.createElement("script");
  hm.src = "https://hm.baidu.com/hm.js?9e0e2be8880d936bdd3a2a198ba7fe8e";
  var s = document.getElementsByTagName("script")[0]; 
  s.parentNode.insertBefore(hm, s);
})();
</script>

    <script src="../js/html2canvas.min.js"></script>
    <script src="../js/tailwind.min.js"></script>
    <!-- 本地Tailwind CSS -->
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <!-- 本地Font Awesome -->
    <link href="../css/font-awesome.min.css" rel="stylesheet">
    <!-- 本地Markdown相关库 -->
    <script src="../js/prism.min.js"></script>
    <script src="../js/marked.min.js"></script>
    <script src="../js/purify.min.js"></script>
    <!-- 本地代码高亮 -->
    <link rel="stylesheet" href="../css/prism-tomorrow.min.css">
    <script src="../js/prism.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#4F46E5',
                        secondary: '#6B7280',
                        accent: '#10B981',
                        light: '#F9FAFB',
                        dark: '#1F2937',
                        success: '#10B981',
                        error: '#EF4444',
                        orange: '#F97316'
                    },
                    fontFamily: {
                        sans: ['Inter', 'system-ui', 'sans-serif'],
                    },
                    boxShadow: {
                        'card': '0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.03)',
                        'card-hover': '0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04)',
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
            .backdrop-blur-sm {
                backdrop-filter: blur(4px);
            }
            .text-shadow {
                text-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            .card-transition {
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            }
            .scale-hover {
                transition: transform 0.3s ease;
            }
            .scale-hover:hover {
                transform: scale(1.02);
            }
            .fade-in {
                animation: fadeIn 0.5s ease-in-out;
            }
            @keyframes fadeIn {
                from { opacity: 0; transform: translateY(10px); }
                to { opacity: 1; transform: translateY(0); }
            }
            .notification-enter {
                animation: slideIn 0.3s ease-out;
            }
            @keyframes slideIn {
                from { transform: translateX(100%); }
                to { transform: translateX(0); }
            }
            .like-animation {
                animation: likePulse 0.5s ease;
            }
            @keyframes likePulse {
                0% { transform: scale(1); }
                50% { transform: scale(1.5); }
                100% { transform: scale(1); }
            }
            .image-zoom {
                transition: transform 0.3s ease;
            }
            .image-zoom:hover {
                transform: scale(1.05);
            }
            .filter-active {
                @apply border-primary bg-primary/5;
            }
            /* Markdown样式增强 */
            .post-content {
                @apply leading-relaxed;
            }
            .post-content h1 { 
                @apply text-xl font-bold mt-4 mb-2 pb-2 border-b border-gray-200; 
            }
            .post-content h2 { 
                @apply text-lg font-bold mt-3 mb-2; 
            }
            .post-content h3 { 
                @apply text-base font-bold mt-2 mb-1; 
            }
            .post-content p { 
                @apply mb-3; 
            }
            .post-content ul, .post-content ol { 
                @apply ml-6 mb-3; 
            }
            .post-content ul { 
                @apply list-disc; 
            }
            .post-content ol { 
                @apply list-decimal; 
            }
            .post-content li { 
                @apply mb-1; 
            }
            .post-content blockquote { 
                @apply border-l-4 border-primary pl-4 italic text-gray-700 my-3 bg-primary/5 p-3 rounded-r; 
            }
            .post-content strong { 
                @apply font-bold text-dark; 
            }
            .post-content em { 
                @apply italic; 
            }
            .post-content u { 
                @apply underline text-blue-600 decoration-2; 
            }
            .post-content del {
                @apply line-through text-gray-500;
            }
            .post-content code { 
                @apply bg-gray-100 px-1.5 py-0.5 rounded text-sm font-mono text-red-600; 
            }
            .post-content pre { 
                @apply bg-gray-900 text-gray-100 p-4 rounded-lg overflow-x-auto my-4 border border-gray-700; 
            }
            .post-content pre code {
                @apply bg-transparent text-inherit p-0;
            }
            .post-content table { 
                @apply border-collapse w-full my-4 text-sm; 
            }
            .post-content th, .post-content td { 
                @apply border border-gray-300 p-2; 
            }
            .post-content th { 
                @apply bg-gray-50 font-semibold; 
            }
            .post-content tr:nth-child(even) { 
                @apply bg-gray-50; 
            }
            .post-content a { 
                @apply text-primary hover:underline cursor-pointer; 
            }
            .post-content img {
                @apply max-w-full h-auto rounded-lg shadow-sm;
            }
            .post-content hr {
                @apply my-4 border-t border-gray-300;
            }
            
            /* 代码高亮样式增强 */
            .hljs {
                @apply bg-transparent;
            }
            
            /* 媒体下载按钮样式 */
            .media-download-btn {
                @apply absolute bottom-2 right-2 bg-black/70 text-white p-2 rounded-full opacity-0 hover:opacity-100 transition-all duration-300 backdrop-blur-sm;
            }
            .media-container:hover .media-download-btn {
                @apply opacity-100;
            }
            
            /* 图片查看器样式 */
            .image-viewer-controls {
                @apply absolute bottom-4 left-1/2 transform -translate-x-1/2 flex space-x-2 bg-black/70 backdrop-blur-sm rounded-full px-4 py-2;
            }
            .zoom-controls {
                @apply absolute right-4 top-1/2 transform -translate-y-1/2 flex flex-col space-y-2 bg-black/70 backdrop-blur-sm rounded-full p-2;
            }
        }
    </style>
</head>
<body class="min-h-screen font-sans text-dark bg-gray-50">
    <!-- 背景图片 - 降低不透明度 -->
    <div class="fixed inset-0 z-0">
        <img src="./images/<?php echo htmlspecialchars($randomBg); ?>" alt="校园墙背景图" class="w-full h-full object-cover">
        <div class="absolute inset-0 bg-black/15"></div> <!-- 降低背景遮罩透明度 -->
    </div>

    <!-- 通知提示 -->
    <div id="notificationContainer" class="fixed top-4 right-4 z-50 flex flex-col gap-2 max-w-xs"></div>

    <!-- 公告弹窗 -->
    <?php if (!isset($_COOKIE['hide_announcement'])): ?>
    <div id="announcementModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 fade-in">
        <div class="absolute inset-0 bg-black/10 backdrop-blur-sm" id="announcementOverlay"></div>
        <div class="relative bg-white/80 backdrop-blur-sm rounded-xl shadow-xl w-full max-w-md p-6 z-10 transform transition-all">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-primary flex items-center">
                    <i class="fa fa-bullhorn mr-2"></i>校园墙公告
                </h3>
                <div class="w-10 h-10 rounded-full bg-primary/10 flex items-center justify-center">
                    <i class="fa fa-school text-primary"></i>
                </div>
            </div>
            <p class="mb-6 text-gray-600">欢迎使用校园墙！请遵守社区规范，文明发言。分享校园生活，共建和谐校园环境。</p>
            <div class="flex items-center justify-between">
                <label class="flex items-center cursor-pointer">
                    <input type="checkbox" id="hideAnnouncementToday" class="form-checkbox h-5 w-5 text-primary rounded focus:ring-primary">
                    <span class="text-sm text-gray-600 ml-2">今日不再提示</span>
                </label>
                <button id="closeAnnouncement" class="bg-primary text-white px-5 py-2 rounded-lg hover:bg-primary/90 transition shadow-md hover:shadow-lg touch-manipulation">
                    我知道了
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- 主内容 -->
    <div class="relative z-10 container mx-auto px-4 py-8">
        <!-- 导航栏 - 增加透明度 -->
        <nav class="bg-white/70 backdrop-blur-sm rounded-xl shadow-lg p-4 mb-8 transition-all duration-300 sticky top-4 z-30">
            <div class="flex justify-between items-center">
                <h1 class="text-2xl font-bold text-primary flex items-center">
                    <i class="fa fa-flag mr-2"></i>校园墙
                </h1>
                <div class="flex space-x-1 md:space-x-4">
                    <a href="../个人/" class="flex items-center px-3 py-2 text-dark hover:text-primary rounded-lg hover:bg-primary/5 transition-all">
                        <i class="fa fa-user-circle mr-2"></i>
                        <span class="hidden sm:inline">个人</span>
                    </a>
                    <a href="../投稿/" class="flex items-center px-3 py-2 text-dark hover:text-primary rounded-lg hover:bg-primary/5 transition-all">
                        <i class="fa fa-pencil mr-2"></i>
                        <span class="hidden sm:inline">投稿</span>
                    </a>
                    <?php if ($isAdmin): ?>
                    <a href="http://154.37.213.101:8848/" class="flex items-center px-3 py-2 text-dark hover:text-primary rounded-lg hover:bg-primary/5 transition-all">
                        <i class="fa fa-cog mr-2"></i>
                        <span class="hidden sm:inline">管理</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </nav>

        <!-- 筛选和排序（默认折叠） -->
        <div class="bg-white/70 backdrop-blur-sm rounded-xl shadow-lg overflow-hidden transition-all mb-8">
            <!-- 筛选标题和展开/折叠按钮 -->
            <div id="filterHeader" class="p-4 cursor-pointer flex justify-between items-center">
                <h2 class="text-lg font-semibold text-gray-700 flex items-center">
                    <i class="fa fa-filter mr-2"></i>筛选条件
                </h2>
                <i id="filterToggleIcon" class="fa fa-chevron-down text-gray-500 transition-transform duration-300"></i>
            </div>
            
            <!-- 筛选内容（默认隐藏） -->
            <div id="filterContent" class="hidden p-4 md:p-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <!-- 分类筛选 -->
                    <div class="relative">
                        <label class="block text-sm font-medium text-gray-700 mb-1">分类</label>
                        <select id="categoryFilter" class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/50 focus:border-primary appearance-none">
                            <option value="">所有分类</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $category === $cat ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="absolute inset-y-0 right-0 flex items-center px-3 pointer-events-none">
                            <i class="fa fa-chevron-down text-gray-400"></i>
                        </div>
                    </div>

                    <!-- 月份筛选 -->
                    <div class="relative">
                        <label class="block text-sm font-medium text-gray-700 mb-1">月份</label>
                        <select id="monthFilter" class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/50 focus:border-primary appearance-none">
                            <option value="">所有月份</option>
                            <?php foreach ($months as $m): ?>
                                <option value="<?php echo htmlspecialchars($m); ?>" <?php echo $month === $m ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($m); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="absolute inset-y-0 right-0 flex items-center px-3 pointer-events-none">
                            <i class="fa fa-chevron-down text-gray-400"></i>
                        </div>
                    </div>

                    <!-- 排序方式 -->
                    <div class="relative">
                        <label class="block text-sm font-medium text-gray-700 mb-1">排序方式</label>
                        <select id="sortFilter" class="w-full p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/50 focus:border-primary appearance-none">
                            <option value="newest" <?php echo $sort === 'newest' ? 'selected' : ''; ?>>最新发布</option>
                            <option value="most_likes" <?php echo $sort === 'most_likes' ? 'selected' : ''; ?>>点赞最多</option>
                            <option value="most_comments" <?php echo $sort === 'most_comments' ? 'selected' : ''; ?>>评论最多</option>
                        </select>
                        <div class="absolute inset-y-0 right-0 flex items-center px-3 pointer-events-none">
                            <i class="fa fa-chevron-down text-gray-400"></i>
                        </div>
                    </div>
                </div>
                
                <!-- 移动端筛选按钮 -->
                <div class="mt-4 md:hidden">
                    <button id="applyFiltersBtn" class="w-full bg-primary text-white p-3 rounded-lg hover:bg-primary/90 transition-all shadow-md">
                        <i class="fa fa-filter mr-2"></i>应用筛选
                    </button>
                </div>
            </div>
        </div>

        <!-- 加载指示器 -->
        <div id="loadingIndicator" class="hidden fixed inset-0 z-40 flex items-center justify-center bg-black/10 backdrop-blur-sm">
            <div class="bg-white/90 backdrop-blur-sm p-6 rounded-xl shadow-2xl flex flex-col items-center">
                <div class="w-16 h-16 border-4 border-primary/30 border-t-primary rounded-full animate-spin"></div>
                <p class="mt-4 text-gray-700">加载中...</p>
            </div>
        </div>

        <!-- 稿件列表 -->
        <div id="postsContainer" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php if (empty($posts)): ?>
                <div class="col-span-full bg-white/70 backdrop-blur-sm rounded-xl p-8 text-center shadow-card">
                    <i class="fa fa-search text-5xl text-gray-300 mb-4"></i>
                    <h3 class="text-xl font-semibold text-gray-700 mb-2">未找到相关稿件</h3>
                    <p class="text-gray-500">尝试调整筛选条件或查看其他分类</p>
                    <button id="resetFilters" class="mt-4 bg-primary text-white px-6 py-2 rounded-lg hover:bg-primary/90 transition-all">
                        重置筛选条件
                    </button>
                </div>
            <?php else: ?>
                <?php foreach ($posts as $index => $post): ?>
                    <?php 
                    $userLiked = hasUserLikedPost($post['id'], $currentUser, $pdo); 
                    $isOwner = isAuthor($post['id'], $currentUser, $pdo);
                    ?>
                    <!-- 稿件卡片 -->
                    <div class="bg-white/70 backdrop-blur-sm rounded-xl shadow-card overflow-hidden card-hover card-transition fade-in" 
                         data-post-id="<?php echo $post['id']; ?>"
                         style="animation-delay: <?php echo ($index % 6) * 0.1; ?>s">
                        <!-- 作者信息 -->
                        <div class="p-4 border-b border-gray-100">
                            <div class="flex items-center">
                                <img src="<?php echo !empty($post['avatar']) ? htmlspecialchars($post['avatar']) : 'https://picsum.photos/200 '; ?>" 
                                     alt="<?php echo htmlspecialchars($post['username']); ?>的头像" 
                                     class="w-12 h-12 rounded-full object-cover border-2 border-primary/20">
                                <div class="ml-3">
                                    <h3 class="font-semibold text-dark"><?php echo htmlspecialchars($post['username']); ?></h3>
                                    <?php if ($post['anonymous'] == 0): ?>
                                        <p class="text-sm text-gray-500"><?php echo htmlspecialchars($post['author_email']); ?></p>
                                    <?php else: ?>
                                        <p class="text-sm text-gray-500">匿名用户</p>
                                    <?php endif; ?>
                                </div>
                                <div class="ml-auto text-xs text-gray-500 bg-gray-100 px-2 py-1 rounded-full">
                                    稿件 #<?php echo $post['id']; ?>
                                </div>
                            </div>
                        </div>

                        <!-- 分类 -->
                        <div class="px-4 py-2 bg-gray-50">
                            <span class="inline-block px-3 py-1 bg-primary/10 text-primary text-xs rounded-full font-medium">
                                <?php echo htmlspecialchars($post['category']); ?>
                            </span>
                        </div>

                        <!-- 标题 -->
                        <?php if (!empty($post['title'])): ?>
                        <div class="px-4 py-3">
                            <h2 class="text-lg font-bold text-dark line-clamp-2"><?php echo htmlspecialchars($post['title']); ?></h2>
                        </div>
                        <?php endif; ?>

                        <!-- 内容 -->
                        <div class="p-4 border-y border-gray-100">
                            <div class="post-content text-gray-700" data-markdown="<?php echo htmlspecialchars($post['content']); ?>"></div>
                            
                            <!-- 媒体内容容器 -->
                            <div class="mt-4 media-container"></div>
                        </div>

                        <!-- 统计信息 -->
                        <div class="p-4 flex justify-between items-center text-sm">
                            <div class="text-gray-500 flex items-center">
                                <i class="fa fa-clock-o mr-1"></i>
                                <?php echo date('Y-m-d H:i', strtotime($post['created_at'])); ?>
                            </div>
                            <div class="flex space-x-4">
                                <!-- 点赞按钮 -->
                                <button class="like-btn flex items-center text-gray-500 hover:text-red-500 transition-all px-2 py-1 rounded-full hover:bg-red-50" data-post-id="<?php echo $post['id']; ?>">
                                    <i class="fa <?php echo $userLiked ? 'fa-heart text-red-500' : 'fa-heart-o'; ?> mr-1"></i>
                                    <span class="like-count"><?php echo $post['likes']; ?></span>
                                </button>
                                
                                <!-- 评论按钮 -->
                                <button class="comment-btn flex items-center text-gray-500 hover:text-primary transition-all px-2 py-1 rounded-full hover:bg-primary/5" data-post-id="<?php echo $post['id']; ?>">
                                    <i class="fa fa-comment-o mr-1"></i>
                                    <span><?php echo $post['comments']; ?></span>
                                </button>
                                
                                <!-- 分享按钮 -->
                                <button class="share-btn flex items-center text-gray-500 hover:text-accent transition-all px-2 py-1 rounded-full hover:bg-accent/5" data-post-id="<?php echo $post['id']; ?>">
                                    <i class="fa fa-share-alt mr-1"></i>
                                    <span>分享</span>
                                </button>
                            </div>
                        </div>

                        <!-- 用户操作区（删除自己的帖子） -->
                        <?php if ($isOwner): ?>
                        <div class="p-3 bg-gray-50 border-t border-gray-100">
                            <button class="user-delete-post-btn w-full bg-orange-500 text-white py-2 rounded-lg hover:bg-orange-600 transition-all shadow-sm hover:shadow flex items-center justify-center font-medium text-sm" data-post-id="<?php echo $post['id']; ?>">
                                <i class="fa fa-trash mr-2"></i>删除我的稿件
                            </button>
                        </div>
                        <?php endif; ?>
                        
                        <!-- 管理员操作 -->
                        <?php if ($isAdmin): ?>
                            <div class="p-3 bg-gray-50 border-t border-gray-100">
                                <button class="delete-post-btn w-full bg-red-500 text-white py-2 rounded-lg hover:bg-red-600 transition-all shadow-sm hover:shadow flex items-center justify-center font-medium text-sm" data-post-id="<?php echo $post['id']; ?>">
                                    <i class="fa fa-trash mr-2"></i>管理员删除
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- 加载更多按钮 -->
        <?php if ($offset + $limit < $total && !empty($posts)): ?>
        <div class="mt-10 text-center">
            <button id="loadMoreBtn" class="bg-primary text-white px-8 py-3 rounded-lg hover:bg-primary/90 transition-all shadow-md hover:shadow-lg scale-hover flex items-center justify-center mx-auto" data-offset="<?php echo $offset + $limit; ?>">
                加载更多
                <i class="fa fa-refresh ml-2"></i>
            </button>
        </div>
        <?php elseif (!$offset && empty($posts)): ?>
            <!-- 当没有任何稿件时显示 -->
            <div class="mt-10 text-center py-10 bg-white/70 backdrop-blur-sm rounded-xl">
                <i class="fa fa-file-text-o text-4xl text-gray-300 mb-4"></i>
                <p class="text-gray-500">目前还没有任何稿件，成为第一个投稿的人吧！</p>
                <a href="../投稿/" class="inline-block mt-4 bg-accent text-white px-6 py-2 rounded-lg hover:bg-accent/90 transition-all">
                    <i class="fa fa-pencil mr-2"></i>立即投稿
                </a>
            </div>
        <?php endif; ?>

        <!-- 返回顶部按钮 -->
        <button id="backToTop" class="fixed bottom-8 right-8 bg-primary text-white w-12 h-12 rounded-full flex items-center justify-center shadow-lg opacity-0 invisible transition-all duration-300 hover:bg-primary/90 scale-hover z-40">
            <i class="fa fa-arrow-up"></i>
        </button>
    </div>

    <!-- 图片查看器模态框 -->
    <div id="imageViewer" class="fixed inset-0 z-50 hidden fade-in">
        <div class="absolute inset-0 bg-black/90 flex items-center justify-center" id="imageViewerOverlay"></div>
        <button id="closeImageViewer" class="absolute top-6 right-6 text-white text-3xl z-10 hover:text-gray-300 transition-colors">
            <i class="fa fa-times"></i>
        </button>
        <!-- 图片下载按钮 -->
        <button id="downloadImageBtn" class="absolute top-6 left-6 bg-white/20 backdrop-blur-sm text-white text-xl z-10 hover:bg-white/30 transition-colors p-2 rounded-full">
            <i class="fa fa-download"></i>
        </button>
        
        <!-- 缩放控制 -->
        <div class="zoom-controls">
            <button id="zoomInBtn" class="bg-white/20 backdrop-blur-sm text-white p-2 rounded-full hover:bg-white/30 transition-colors">
                <i class="fa fa-search-plus"></i>
            </button>
            <button id="zoomOutBtn" class="bg-white/20 backdrop-blur-sm text-white p-2 rounded-full hover:bg-white/30 transition-colors">
                <i class="fa fa-search-minus"></i>
            </button>
            <button id="resetZoomBtn" class="bg-white/20 backdrop-blur-sm text-white p-2 rounded-full hover:bg-white/30 transition-colors">
                <i class="fa fa-refresh"></i>
            </button>
        </div>
        
        <!-- 导航控制 -->
        <div class="image-viewer-controls">
            <button id="prevImageBtn" class="bg-white/20 backdrop-blur-sm text-white p-2 rounded-full hover:bg-white/30 transition-colors">
                <i class="fa fa-chevron-left"></i>
            </button>
            <span id="imageCounter" class="text-white px-3 py-1 text-sm">1/1</span>
            <button id="nextImageBtn" class="bg-white/20 backdrop-blur-sm text-white p-2 rounded-full hover:bg-white/30 transition-colors">
                <i class="fa fa-chevron-right"></i>
            </button>
        </div>
        
        <div class="relative z-10 max-w-4xl w-full px-4">
            <div class="overflow-auto max-h-[80vh]">
                <img id="viewerImage" src="" alt="大图预览" class="mx-auto rounded-lg shadow-2xl transition-transform duration-300">
            </div>
        </div>
    </div>

    <!-- 评论弹窗框 - 优化版 -->
    <div id="commentModal" class="fixed inset-0 z-50 hidden fade-in">
        <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" id="commentOverlay"></div>
        <div class="relative bg-white/90 backdrop-blur-sm rounded-xl shadow-2xl w-full max-w-4xl h-[85vh] z-10 mx-auto transform transition-all flex flex-col">
            <!-- 头部 -->
            <div class="p-4 border-b border-gray-200 flex justify-between items-center bg-white/80 rounded-t-xl">
                <h3 class="text-xl font-bold text-primary flex items-center">
                    <i class="fa fa-comments mr-2"></i>评论
                    <span id="commentPostTitle" class="ml-2 text-sm text-gray-600 font-normal"></span>
                </h3>
                <div class="flex items-center space-x-2">
                    <button id="refreshCommentsBtn" class="text-primary hover:text-primary/80 transition-colors p-2 rounded-full hover:bg-primary/5">
                        <i class="fa fa-refresh"></i>
                    </button>
                    <button id="closeCommentModal" class="text-gray-500 hover:text-gray-700 p-2 rounded-full hover:bg-gray-100 transition-colors">
                        <i class="fa fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <!-- 内容区域 -->
            <div class="flex-1 flex flex-col min-h-0">
                <!-- 加载状态 -->
                <div id="commentLoading" class="flex-1 flex items-center justify-center">
                    <div class="text-center">
                        <div class="w-12 h-12 border-4 border-primary/30 border-t-primary rounded-full animate-spin mx-auto mb-4"></div>
                        <p class="text-gray-500">加载评论中...</p>
                    </div>
                </div>
                
                <!-- 评论内容 -->
                <iframe id="commentIframe" src="" frameborder="0" class="w-full flex-1 hidden"></iframe>
            </div>
            
        </div>
    </div>

    <!-- 链接弹窗 -->
    <div id="linkModal" class="fixed inset-0 z-50 hidden fade-in">
        <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" id="linkOverlay"></div>
        <div class="relative bg-white/90 backdrop-blur-sm rounded-xl shadow-2xl w-full max-w-md p-6 z-10 transform transition-all">
            <div class="text-center mb-6">
                <div class="w-16 h-16 bg-primary/10 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fa fa-link text-2xl text-primary"></i>
                </div>
                <h3 class="text-xl font-bold text-primary mb-2">链接信息</h3>
                <p class="text-gray-600 break-all text-sm bg-gray-100 p-3 rounded-lg" id="linkUrlDisplay"></p>
            </div>
            <div class="flex space-x-3">
                <button id="copyLinkBtn" class="flex-1 bg-accent text-white p-3 rounded-lg hover:bg-accent/90 transition-all shadow-sm hover:shadow font-medium flex items-center justify-center">
                    <i class="fa fa-copy mr-2"></i>复制
                </button>
                <button id="closeLinkModal" class="flex-1 bg-gray-200 text-gray-800 p-3 rounded-lg hover:bg-gray-300 transition-all font-medium">
                    关闭
                </button>
            </div>
        </div>
    </div>

    <!-- 分享弹窗 -->
    <div id="shareModal" class="fixed inset-0 z-50 hidden fade-in">
        <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" id="shareOverlay"></div>
        <div class="relative bg-white/90 backdrop-blur-sm rounded-xl shadow-2xl w-full max-w-md p-6 z-10 transform transition-all">
            <div class="text-center mb-6">
                <div class="w-16 h-16 bg-primary/10 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fa fa-share-alt text-2xl text-primary"></i>
                </div>
                <h3 class="text-xl font-bold text-primary">分享稿件</h3>
                <p class="text-gray-500 text-sm mt-1">选择分享方式</p>
            </div>
            <div class="space-y-4">
                <button id="screenshotShareBtn" class="w-full flex items-center justify-center p-4 border border-gray-200 rounded-xl hover:bg-gray-50 transition-all shadow-sm hover:shadow">
                    <i class="fa fa-camera text-xl mr-3 text-gray-700"></i>
                    <span>截图分享</span>
                </button>
                <button id="copyContentBtn" class="w-full flex items-center justify-center p-4 border border-gray-200 rounded-xl hover:bg-gray-50 transition-all shadow-sm hover:shadow">
                    <i class="fa fa-copy text-xl mr-3 text-gray-700"></i>
                    <span>复制内容</span>
                </button>

                <div class="pt-2">
                    <button id="closeShareModal" class="w-full mt-2 bg-gray-100 text-gray-800 p-4 rounded-xl hover:bg-gray-200 transition-all">
                        取消
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- 用户删除确认弹窗 -->
    <div id="userDeleteConfirmModal" class="fixed inset-0 z-50 hidden fade-in">
        <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" id="userDeleteOverlay"></div>
        <div class="relative bg-white/90 backdrop-blur-sm rounded-xl shadow-2xl w-full max-w-md p-6 z-10 transform transition-all">
            <div class="text-center mb-4">
                <div class="w-16 h-16 bg-orange-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fa fa-exclamation-triangle text-2xl text-orange-500"></i>
                </div>
                <h3 class="text-xl font-bold text-orange-500">删除稿件确认</h3>
                <p class="text-gray-600 mt-2">确定要删除您发布的这篇稿件吗？此操作不可撤销。</p>
            </div>
            <form id="userDeleteForm">
                <input type="hidden" id="userDeletePostId" name="post_id" value="">
                <input type="hidden" name="user_delete_post" value="1">
                <div class="flex space-x-3">
                    <button type="submit" class="flex-1 bg-orange-500 text-white p-3 rounded-lg hover:bg-orange-600 transition-all shadow-sm hover:shadow font-medium flex items-center justify-center">
                        <i class="fa fa-trash mr-2"></i>确认删除
                    </button>
                    <button type="button" id="cancelUserDelete" class="flex-1 bg-gray-200 text-gray-800 p-3 rounded-lg hover:bg-gray-300 transition-all font-medium">
                        取消
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- 管理员删除确认弹窗 -->
        <div id="deleteConfirmModal"
            class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-black/40 backdrop-blur-sm">
        <div class="relative bg-white/90 rounded-2xl shadow-2xl w-full max-w-md p-6 space-y-4">
            <!-- 头部 -->
            <div class="flex items-center space-x-3">
            <div class="w-12 h-12 bg-red-100 rounded-full flex items-center justify-center">
                <i class="fa fa-exclamation-triangle text-red-500 text-xl"></i>
            </div>
            <div>
                <h3 class="text-lg font-bold text-red-600">管理员删除确认</h3>
                <p class="text-sm text-gray-600">此操作不可撤销，系统将邮件通知投稿者。</p>
            </div>
            </div>

            <!-- 表单 -->
            <form id="deleteForm" class="space-y-4">
            <input type="hidden" name="delete_post" value="1">
            <input type="hidden" id="deletePostId" name="post_id">

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                <i class="fa fa-envelope mr-1"></i>管理员邮箱
                </label>
                <input type="email" name="admin_email" id="adminEmail" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-400">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                <i class="fa fa-lock mr-1"></i>管理员密码
                </label>
                <input type="password" name="admin_password" id="adminPassword" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-400">
            </div>

            <!-- 按钮组 -->
            <div class="flex space-x-3 pt-2">
                <button type="submit"
                        class="flex-1 bg-red-500 text-white py-2.5 rounded-lg hover:bg-red-600 transition shadow-sm flex items-center justify-center">
                <i class="fa fa-trash mr-2"></i>确认删除
                </button>
                <button type="button" id="cancelDelete"
                        class="flex-1 bg-gray-200 text-gray-800 py-2.5 rounded-lg hover:bg-gray-300 transition">
                取消
                </button>
            </div>
            </form>
        </div>
        </div>

    <script>
        // 通知提示函数
        function showNotification(message, type = 'info') {
            const container = document.getElementById('notificationContainer');
            const notification = document.createElement('div');
            
            // 设置通知样式和图标
            let bgColor, icon;
            switch(type) {
                case 'success':
                    bgColor = 'bg-success text-white';
                    icon = 'fa-check-circle';
                    break;
                case 'error':
                    bgColor = 'bg-error text-white';
                    icon = 'fa-exclamation-circle';
                    break;
                default:
                    bgColor = 'bg-primary text-white';
                    icon = 'fa-info-circle';
            }
            
            notification.className = `px-4 py-3 rounded-lg shadow-lg ${bgColor} notification-enter flex items-center justify-between`;
            notification.innerHTML = `
                <div class="flex items-center">
                    <i class="fa ${icon} mr-2"></i>
                    <span>${message}</span>
                </div>
                <button class="ml-4 text-white hover:text-gray-200">
                    <i class="fa fa-times"></i>
                </button>
            `;
            
            container.appendChild(notification);
            
            // 关闭按钮事件
            notification.querySelector('button').addEventListener('click', () => {
                notification.style.opacity = '0';
                setTimeout(() => notification.remove(), 300);
            });
            
            // 自动关闭
            setTimeout(() => {
                notification.style.opacity = '0';
                setTimeout(() => notification.remove(), 300);
            }, 5000);
        }

        // 显示加载指示器
        function showLoading() {
            document.getElementById('loadingIndicator').classList.remove('hidden');
        }
        
        // 隐藏加载指示器
        function hideLoading() {
            document.getElementById('loadingIndicator').classList.add('hidden');
        }

        // 下载文件函数 - 优化版本
        function downloadFile(url, filename) {
            showNotification('开始下载文件...', 'info');
            
            // 创建下载链接
            const a = document.createElement('a');
            a.href = url;
            a.download = filename || 'download';
            a.style.display = 'none';
            
            // 添加点击事件监听器来处理下载完成
            a.addEventListener('click', function() {
                setTimeout(() => {
                    showNotification('文件下载完成', 'success');
                }, 1000);
            });
            
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            
            // 备用方案：如果直接下载失败，使用fetch
            setTimeout(() => {
                if (!a.download) {
                    fetch(url)
                        .then(response => {
                            if (!response.ok) {
                                throw new Error('网络响应不正常');
                            }
                            return response.blob();
                        })
                        .then(blob => {
                            const url = window.URL.createObjectURL(blob);
                            const a = document.createElement('a');
                            a.href = url;
                            a.download = filename || 'download';
                            document.body.appendChild(a);
                            a.click();
                            window.URL.revokeObjectURL(url);
                            document.body.removeChild(a);
                            showNotification('文件下载完成', 'success');
                        })
                        .catch(error => {
                            console.error('下载失败:', error);
                            showNotification('下载失败，请重试', 'error');
                        });
                }
            }, 1000);
        }

        document.addEventListener('DOMContentLoaded', function() {
            // 用户识别函数 - 从cookie读取用户邮箱
            function getCurrentUser() {
                const cookies = document.cookie.split(';');
                for (let cookie of cookies) {
                    const [name, value] = cookie.trim().split('=');
                    if (name === 'user') {
                        return decodeURIComponent(value);
                    }
                }
                return null;
            }

            // 验证用户登录状态
            function validateUserLogin() {
                const user = getCurrentUser();
                if (!user) {
                    showNotification('请先登录', 'error');
                    setTimeout(() => {
                        window.location.href = '../login.php';
                    }, 1500);
                    return false;
                }
                return true;
            }
            
            // 页面加载时验证登录状态
            if (!getCurrentUser()) {
                showNotification('请先登录', 'error');
                setTimeout(() => {
                    window.location.href = '../login.php';
                }, 1500);
            }
            
            // 筛选区域折叠/展开功能
            const filterHeader = document.getElementById('filterHeader');
            const filterContent = document.getElementById('filterContent');
            const filterToggleIcon = document.getElementById('filterToggleIcon');
            
            filterHeader.addEventListener('click', function() {
                filterContent.classList.toggle('hidden');
                filterToggleIcon.classList.toggle('rotate-180');
            });
            
            // 配置marked选项以支持更好的渲染
            marked.setOptions({
                highlight: function(code, lang) {
                    if (lang && Prism.languages[lang]) {
                        return Prism.highlight(code, Prism.languages[lang], lang);
                    }
                    return Prism.highlight(code, Prism.languages.plaintext || {}, 'plaintext');
                },
                breaks: true,
                gfm: true,
                tables: true,
                sanitize: false,
                smartLists: true,
                smartypants: true
            });

            // 渲染Markdown内容并提取媒体
            function renderMarkdownContent() {
                document.querySelectorAll('.post-content:not([data-rendered])').forEach(function(el) {
                    const markdown = el.getAttribute('data-markdown');
                    
                    // 预处理Markdown，处理下划线和引用
                    let processedMarkdown = markdown
                        // 处理下划线语法 __下划线内容__ 或 _下划线内容_
                        .replace(/(^|\s)__(.*?)__($|\s)/g, '$1<u>$2</u>$3')
                        .replace(/(^|\s)_(.*?)_($|\s)/g, '$1<u>$2</u>$3')
                        // 处理删除线语法 ~~删除线内容~~
                        .replace(/~~(.*?)~~/g, '<del>$1</del>');
                    
                    try {
                        const html = marked.parse(processedMarkdown);
                        el.innerHTML = html;
                        el.setAttribute('data-rendered', 'true');
                        
                        // 高亮代码块
                        el.querySelectorAll('pre code').forEach((block) => {
                            Prism.highlightElement(block);
                        });
                        
                        // 处理链接点击事件
                        el.querySelectorAll('a').forEach(link => {
                            link.classList.add('text-primary', 'hover:underline', 'cursor-pointer');
                            link.addEventListener('click', function(e) {
                                e.preventDefault();
                                const url = this.getAttribute('href');
                                const text = this.textContent;
                                
                                // 显示链接弹窗
                                document.getElementById('linkUrlDisplay').textContent = url;
                                document.getElementById('linkModal').classList.remove('hidden');
                                
                                document.getElementById('copyLinkBtn').onclick = function() {
                                    navigator.clipboard.writeText(url).then(() => {
                                        showNotification('链接已复制到剪贴板', 'success');
                                        document.getElementById('linkModal').classList.add('hidden');
                                    }).catch(err => {
                                        console.error('无法复制链接: ', err);
                                        showNotification('复制链接失败，请手动复制', 'error');
                                    });
                                };
                            });
                        });
                        
                        // 提取图片、视频和音频到媒体容器
                        const mediaContainer = el.nextElementSibling;
                        if (!mediaContainer || !mediaContainer.classList.contains('media-container')) {
                            return;
                        }
                        
                        const images = Array.from(el.querySelectorAll('img'));
                        const videos = Array.from(el.querySelectorAll('video'));
                        const audios = Array.from(el.querySelectorAll('audio'));
                        
                        // 处理图片 - 添加下载和查看功能
                        if (images.length > 0) {
                            const imageContainer = document.createElement('div');
                            imageContainer.className = 'grid grid-cols-2 gap-2 image-grid';
                            
                            images.forEach((img, index) => {
                                // 移除原图片
                                const parent = img.parentElement;
                                img.remove();
                                
                                // 生成文件名
                                const urlParts = img.src.split('/');
                                let fileName = urlParts[urlParts.length - 1];
                                if (!fileName || fileName.includes('?')) {
                                    fileName = `image_${Date.now()}_${index}.jpg`;
                                }
                                
                                const imgWrapper = document.createElement('div');
                                imgWrapper.className = 'relative overflow-hidden rounded-lg cursor-pointer shadow-sm scale-hover media-container';
                                imgWrapper.innerHTML = `
                                    <div class="aspect-w-1 aspect-h-1 bg-gray-100">
                                        <img src="${img.src}" alt="${img.alt || '图片'}" 
                                             class="w-full h-40 object-cover transition-transform duration-500 hover:scale-110"
                                             data-src="${img.src}" data-index="${index}">
                                    </div>
                                    <!-- 图片下载按钮 -->
                                    <button class="media-download-btn" data-src="${img.src}" data-filename="${fileName}" title="下载图片">
                                        <i class="fa fa-download"></i>
                                    </button>
                                    ${images.length > 1 ? `<div class="absolute top-2 right-2 bg-black/60 text-white text-xs px-2 py-1 rounded-full">
                                        ${index + 1}/${images.length}
                                    </div>` : ''}
                                `;
                                
                                imageContainer.appendChild(imgWrapper);
                            });
                            
                            mediaContainer.appendChild(imageContainer);
                        }
                        
                        // 处理视频 - 支持在线播放
                        videos.forEach(video => {
                            const parent = video.parentElement;
                            video.remove();

                            const urlParts = video.src.split('/');
                            let fileName = urlParts[urlParts.length - 1];
                            if (!fileName || fileName.includes('?')) fileName = `video_${Date.now()}.mp4`;

                            const videoWrapper = document.createElement('div');
                            videoWrapper.className = 'rounded-lg overflow-hidden shadow-sm relative media-container';
                            videoWrapper.innerHTML = `
                                <video controls playsinline preload="metadata" class="w-full" poster="${video.poster || ''}">
                                <source src="${video.src}" type="${video.type || 'video/mp4'}">
                                您的设备不支持视频播放
                                </video>
                                <button class="media-download-btn" data-src="${video.src}" data-filename="${fileName}" title="下载视频">
                                <i class="fa fa-download"></i>
                                </button>
                            `;
                            mediaContainer.appendChild(videoWrapper);
                        });
                        
                        // 处理音频
                        audios.forEach(audio => {
                            // 移除原音频
                            const parent = audio.parentElement;
                            audio.remove();
                            
                            const audioWrapper = document.createElement('div');
                            audioWrapper.className = 'media-container';
                            audioWrapper.innerHTML = `
                                <audio controls class="w-full bg-gray-100 p-2 rounded-lg">
                                    <source src="${audio.src}" type="${audio.type}">
                                    您的设备不支持音频播放
                                </audio>
                            `;
                            
                            mediaContainer.appendChild(audioWrapper);
                        });
                    } catch (error) {
                        console.error('Markdown渲染错误:', error);
                        el.innerHTML = `<div class="text-gray-500">内容渲染失败: ${error.message}</div>`;
                        el.setAttribute('data-rendered', 'true');
                    }
                });
            }

            // 初始渲染
            renderMarkdownContent();
            
            // 媒体下载按钮事件绑定
            document.addEventListener('click', function(e) {
                const downloadBtn = e.target.closest('.media-download-btn');
                if (downloadBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    
                    const url = downloadBtn.dataset.src;
                    const filename = downloadBtn.dataset.filename;
                    
                    if (url) {
                        downloadFile(url, filename);
                    } else {
                        showNotification('无法获取下载链接', 'error');
                    }
                }
            });

            // 图片查看器功能 - 优化版本
            const imageViewer = document.getElementById('imageViewer');
            const viewerImage = document.getElementById('viewerImage');
            const imageCounter = document.getElementById('imageCounter');
            let currentImageIndex = 0;
            let currentImageList = [];
            let currentScale = 1;

            // 打开图片查看器
            document.addEventListener('click', function(e) {
                if (e.target.closest('.image-grid img')) {
                    const clickedImg = e.target.closest('.image-grid img');
                    const imageGrid = clickedImg.closest('.image-grid');
                    
                    // 获取所有图片
                    currentImageList = Array.from(imageGrid.querySelectorAll('img')).map(img => img.dataset.src);
                    currentImageIndex = parseInt(clickedImg.dataset.index);
                    
                    // 显示图片
                    showImage(currentImageIndex);
                    imageViewer.classList.remove('hidden');
                    
                    // 重置缩放
                    resetZoom();
                }
            });

            function showImage(index) {
                if (currentImageList.length > 0) {
                    viewerImage.src = currentImageList[index];
                    imageCounter.textContent = `${index + 1}/${currentImageList.length}`;
                    currentImageIndex = index;
                }
            }

            function resetZoom() {
                currentScale = 1;
                viewerImage.style.transform = `scale(${currentScale})`;
            }

            function zoomIn() {
                currentScale = Math.min(currentScale + 0.2, 3);
                viewerImage.style.transform = `scale(${currentScale})`;
            }

            function zoomOut() {
                currentScale = Math.max(currentScale - 0.2, 0.5);
                viewerImage.style.transform = `scale(${currentScale})`;
            }

            // 图片查看器控制按钮
            document.getElementById('zoomInBtn').addEventListener('click', zoomIn);
            document.getElementById('zoomOutBtn').addEventListener('click', zoomOut);
            document.getElementById('resetZoomBtn').addEventListener('click', resetZoom);
            document.getElementById('prevImageBtn').addEventListener('click', () => {
                showImage((currentImageIndex - 1 + currentImageList.length) % currentImageList.length);
            });
            document.getElementById('nextImageBtn').addEventListener('click', () => {
                showImage((currentImageIndex + 1) % currentImageList.length);
            });

            // 图片查看器中的下载按钮
            document.getElementById('downloadImageBtn').addEventListener('click', function() {
                const imgSrc = viewerImage.src;
                if (imgSrc) {
                    const urlParts = imgSrc.split('/');
                    let fileName = urlParts[urlParts.length - 1];
                    if (!fileName || fileName.includes('?')) {
                        fileName = `image_${Date.now()}.jpg`;
                    }
                    downloadFile(imgSrc, fileName);
                }
            });

            // 关闭图片查看器
            document.getElementById('closeImageViewer').addEventListener('click', function() {
                imageViewer.classList.add('hidden');
            });
            
            document.getElementById('imageViewerOverlay').addEventListener('click', function() {
                imageViewer.classList.add('hidden');
            });

            // 键盘导航图片查看器
            document.addEventListener('keydown', function(e) {
                if (!imageViewer.classList.contains('hidden')) {
                    if (e.key === 'Escape') {
                        imageViewer.classList.add('hidden');
                    } else if (e.key === 'ArrowLeft') {
                        showImage((currentImageIndex - 1 + currentImageList.length) % currentImageList.length);
                    } else if (e.key === 'ArrowRight') {
                        showImage((currentImageIndex + 1) % currentImageList.length);
                    } else if (e.key === '+') {
                        zoomIn();
                    } else if (e.key === '-') {
                        zoomOut();
                    } else if (e.key === '0') {
                        resetZoom();
                    }
                }
            });

            // 评论弹窗功能 - 优化版本
            const commentModal = document.getElementById('commentModal');
            const commentIframe = document.getElementById('commentIframe');
            const commentLoading = document.getElementById('commentLoading');
            let currentPostId = null;

            document.querySelectorAll('.comment-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    if (!validateUserLogin()) return;
                    
                    currentPostId = this.dataset.postId;
                    const postCard = this.closest('.card-hover');
                    const postTitle = postCard.querySelector('h2') ? postCard.querySelector('h2').textContent : '未知稿件';
                    
                    // 更新弹窗标题
                    document.getElementById('commentPostTitle').textContent = `- ${postTitle}`;
                    
                    // 显示加载状态
                    commentLoading.classList.remove('hidden');
                    commentIframe.classList.add('hidden');
                    
                    commentIframe.src = `../评论/?access=${currentPostId}`;
                    commentModal.classList.remove('hidden');
                    
                    // iframe加载完成后隐藏加载状态
                    commentIframe.onload = function() {
                        commentLoading.classList.add('hidden');
                        commentIframe.classList.remove('hidden');
                    };
                });
            });

            document.getElementById('closeCommentModal').addEventListener('click', function() {
                commentModal.classList.add('hidden');
            });
            
            document.getElementById('commentOverlay').addEventListener('click', function() {
                commentModal.classList.add('hidden');
            });

            // 刷新评论功能
            document.getElementById('refreshCommentsBtn').addEventListener('click', function() {
                if (currentPostId) {
                    commentLoading.classList.remove('hidden');
                    commentIframe.classList.add('hidden');
                    commentIframe.src = `../评论/?access=${currentPostId}&refresh=${Date.now()}`;
                }
            });

            // 链接弹窗功能
            const linkModal = document.getElementById('linkModal');
            
            document.getElementById('closeLinkModal').addEventListener('click', function() {
                linkModal.classList.add('hidden');
            });
            
            document.getElementById('linkOverlay').addEventListener('click', function() {
                linkModal.classList.add('hidden');
            });

            // 分享弹窗功能
            const shareModal = document.getElementById('shareModal');
            let currentSharePostId = null;
            
            document.querySelectorAll('.share-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    if (!validateUserLogin()) return;
                    
                    currentSharePostId = this.dataset.postId;
                    shareModal.classList.remove('hidden');
                });
            });
            
            document.getElementById('closeShareModal').addEventListener('click', function() {
                shareModal.classList.add('hidden');
            });
            
            document.getElementById('shareOverlay').addEventListener('click', function() {
                shareModal.classList.add('hidden');
            });
            

            
            // 截图分享
            document.getElementById('screenshotShareBtn').addEventListener('click', function() {
                const postCard = document.querySelector(`.card-hover[data-post-id="${currentSharePostId}"]`);
                
                showNotification('正在生成截图...');
                
                html2canvas(postCard, {
                    scale: 3,
                    useCORS: true,
                    logging: false,
                    letterRendering: true,
                    allowTaint: true
                }).then(canvas => {
                    const link = document.createElement('a');
                    link.download = `校园墙稿件${currentSharePostId}.png`;
                    link.href = canvas.toDataURL('image/png');
                    link.click();
                    
                    shareModal.classList.add('hidden');
                    showNotification('截图已生成并下载', 'success');
                }).catch(err => {
                    console.error('截图失败:', err);
                    showNotification('截图生成失败，请重试', 'error');
                });
            });
            
            // 复制内容
            document.getElementById('copyContentBtn').addEventListener('click', function() {
                const postCard = document.querySelector(`.card-hover[data-post-id="${currentSharePostId}"]`);
                const contentEl = postCard.querySelector('.post-content');
                const titleEl = postCard.querySelector('h2') ? postCard.querySelector('h2').textContent : '';
                const textContent = (titleEl ? titleEl + '\n\n' : '') + contentEl.textContent.trim();
                
                navigator.clipboard.writeText(textContent).then(() => {
                    shareModal.classList.add('hidden');
                    showNotification('内容已复制到剪贴板', 'success');
                }).catch(err => {
                    console.error('无法复制内容: ', err);
                    showNotification('复制失败，请手动复制', 'error');
                });
            });

            // 用户删除稿件功能
            const userDeleteConfirmModal = document.getElementById('userDeleteConfirmModal');
            
            document.querySelectorAll('.user-delete-post-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    if (!validateUserLogin()) return;
                    
                    const postId = this.dataset.postId;
                    document.getElementById('userDeletePostId').value = postId;
                    userDeleteConfirmModal.classList.remove('hidden');
                });
            });
            
            document.getElementById('cancelUserDelete').addEventListener('click', function() {
                userDeleteConfirmModal.classList.add('hidden');
            });
            
            document.getElementById('userDeleteOverlay').addEventListener('click', function() {
                userDeleteConfirmModal.classList.add('hidden');
            });
            
            // 处理用户删除表单提交
            document.getElementById('userDeleteForm').addEventListener('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                const submitBtn = this.querySelector('button[type="submit"]');
                const originalText = submitBtn.innerHTML;
                
                // 显示加载状态
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fa fa-spinner fa-spin mr-2"></i>处理中...';
                
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.text().then(text => {
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        return {
                            status: 'error',
                            message: '服务器返回无效响应: ' + text.substring(0, 100)
                        };
                    }
                }))
                .then(data => {
                    if (data.status === 'success') {
                        userDeleteConfirmModal.classList.add('hidden');
                        showNotification(data.message, 'success');
                        const postCard = document.querySelector(`.card-hover[data-post-id="${document.getElementById('userDeletePostId').value}"]`);
                        if (postCard) {
                            postCard.style.opacity = '0';
                            postCard.style.transform = 'scale(0.9)';
                            setTimeout(() => postCard.remove(), 300);
                        }
                    } else {
                        showNotification(data.message || '删除失败', 'error');
                    }
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                })
                .catch(error => {
                    console.error('删除请求失败:', error);
                    showNotification('删除失败，请重试', 'error');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                });
            });

            // 管理员删除按钮事件
            document.querySelectorAll('.delete-post-btn').forEach(btn => {
                btn.addEventListener('click', function () {
                    const postId = this.dataset.postId;
                    document.getElementById('deletePostId').value = postId;
                    document.getElementById('adminEmail').value = '';
                    document.getElementById('adminPassword').value = '';
                    deleteConfirmModal.classList.remove('hidden');
                });
            });

            // 管理员双击卡片删除稿件
            if (window.IS_ADMIN) {
                document.querySelectorAll('.card-hover').forEach(card => {
                    let lastTap = 0;
                    card.addEventListener('click', function (e) {
                    const now = Date.now();
                    if (now - lastTap < 300) {          // 双击
                        const postId = this.dataset.postId;
                        document.getElementById('deletePostId').value = postId;
                        document.getElementById('adminEmail').value = '';   // 可留空或默认填第一个管理员
                        document.getElementById('adminPassword').value = '';
                        deleteConfirmModal.classList.remove('hidden');
                    }
                    lastTap = now;
                    });
                });
            }
            
            document.getElementById('cancelDelete').addEventListener('click', function() {
                deleteConfirmModal.classList.add('hidden');
            });
            
            document.getElementById('deleteConfirmModal').addEventListener('click', function(e) {
                if (e.target === this) {
                    this.classList.add('hidden');
                }
            });
            
            // 处理管理员删除表单提交
            document.getElementById('deleteForm').addEventListener('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                const submitBtn = this.querySelector('button[type="submit"]');
                const originalText = submitBtn.innerHTML;
                
                // 显示加载状态
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fa fa-spinner fa-spin mr-2"></i>验证中...';
                
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.text().then(text => {
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        return {
                            status: 'error',
                            message: '服务器返回无效响应: ' + text.substring(0, 100)
                        };
                    }
                }))
                .then(data => {
                    if (data.status === 'success') {
                        deleteConfirmModal.classList.add('hidden');
                        showNotification(data.message, 'success');
                        const postCard = document.querySelector(`.card-hover[data-post-id="${document.getElementById('deletePostId').value}"]`);
                        if (postCard) {
                            postCard.style.opacity = '0';
                            postCard.style.transform = 'scale(0.9)';
                            setTimeout(() => postCard.remove(), 300);
                        }
                    } else {
                        showNotification(data.message || '删除失败', 'error');
                    }
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                })
                .catch(error => {
                    console.error('删除请求失败:', error);
                    showNotification('删除失败，请重试', 'error');
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                });
            });

            // 点赞功能
            document.querySelectorAll('.like-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    if (!validateUserLogin()) return;
                    
                    const postId = this.dataset.postId;
                    const likeCountEl = this.querySelector('.like-count');
                    const iconEl = this.querySelector('i');
                    
                    if (this.classList.contains('processing')) return;
                    this.classList.add('processing');
                    const originalIcon = iconEl.className;
                    iconEl.className = 'fa fa-spinner fa-spin mr-1';
                    
                    fetch('', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `like_post=1&post_id=${encodeURIComponent(postId)}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            likeCountEl.textContent = data.new_count;
                            
                            if (data.action === 'like') {
                                iconEl.classList.remove('fa-spinner', 'fa-spin');
                                iconEl.classList.add('fa-heart', 'text-red-500', 'like-animation');
                                showNotification('点赞成功', 'success');
                            } else {
                                iconEl.classList.remove('fa-spinner', 'fa-spin');
                                iconEl.classList.add('fa-heart-o');
                                showNotification('已取消点赞', 'info');
                            }
                            
                            setTimeout(() => {
                                iconEl.classList.remove('like-animation');
                            }, 500);
                        } else {
                            iconEl.className = originalIcon;
                            showNotification('操作失败: ' + data.message, 'error');
                        }
                        this.classList.remove('processing');
                    })
                    .catch(error => {
                        console.error('点赞请求失败:', error);
                        iconEl.className = originalIcon;
                        showNotification('操作失败，请重试', 'error');
                        this.classList.remove('processing');
                    });
                });
            });

            // 筛选和排序功能
            const categoryFilter = document.getElementById('categoryFilter');
            const monthFilter = document.getElementById('monthFilter');
            const sortFilter = document.getElementById('sortFilter');
            const applyFiltersBtn = document.getElementById('applyFiltersBtn');
            
            function applyFilters(append = false) {
                const category = categoryFilter.value;
                const month = monthFilter.value;
                const sort = sortFilter.value;
                const offset = append ? parseInt(document.getElementById('loadMoreBtn')?.dataset.offset || 0) : 0;
                
                showLoading();
                
                const formData = new FormData();
                formData.append('filter_posts', '1');
                formData.append('category', category);
                formData.append('month', month);
                formData.append('sort', sort);
                formData.append('offset', offset);
                
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    hideLoading();
                    
                    if (data.status === 'success') {
                        const postsContainer = document.getElementById('postsContainer');
                        
                        if (!append) {
                            postsContainer.innerHTML = '';
                        }
                        
                        const tempDiv = document.createElement('div');
                        tempDiv.innerHTML = data.html;
                        const newPosts = tempDiv.children;
                        
                        while (newPosts.length > 0) {
                            postsContainer.appendChild(newPosts[0]);
                        }
                        
                        bindNewPostEvents();
                        
                        const loadMoreBtn = document.getElementById('loadMoreBtn');
                        if (data.has_more) {
                            if (!loadMoreBtn) {
                                const loadMoreContainer = document.createElement('div');
                                loadMoreContainer.className = 'mt-10 text-center';
                                loadMoreContainer.innerHTML = `
                                    <button id="loadMoreBtn" class="bg-primary text-white px-8 py-3 rounded-lg hover:bg-primary/90 transition-all shadow-md hover:shadow-lg scale-hover flex items-center justify-center mx-auto" data-offset="${data.next_offset}">
                                        加载更多
                                        <i class="fa fa-refresh ml-2"></i>
                                    </button>
                                `;
                                postsContainer.parentNode.appendChild(loadMoreContainer);
                                
                                document.getElementById('loadMoreBtn').addEventListener('click', function() {
                                    applyFilters(true);
                                });
                            } else {
                                loadMoreBtn.dataset.offset = data.next_offset;
                            }
                        } else if (loadMoreBtn) {
                            loadMoreBtn.remove();
                            
                            if (data.total > 0) {
                                const endMessage = document.createElement('div');
                                endMessage.className = 'mt-10 text-center py-6 text-gray-500';
                                endMessage.innerHTML = `
                                    <i class="fa fa-check-circle text-accent text-2xl mb-2"></i>
                                    <p>已经显示全部稿件</p>
                                `;
                                postsContainer.parentNode.appendChild(endMessage);
                            }
                        }
                        
                        if (!append) {
                            showNotification(`已找到 ${data.total} 条结果`, 'success');
                            window.scrollTo({
                                top: 0,
                                behavior: 'smooth'
                            });
                        }
                    } else {
                        showNotification(data.message || '筛选失败', 'error');
                    }
                })
                .catch(error => {
                    console.error('筛选请求失败:', error);
                    hideLoading();
                    showNotification('筛选失败，请重试', 'error');
                });
            }
            
            // 桌面端筛选变化时直接应用
            if (window.innerWidth >= 768) {
                categoryFilter.addEventListener('change', () => applyFilters());
                monthFilter.addEventListener('change', () => applyFilters());
                sortFilter.addEventListener('change', () => applyFilters());
            }
            
            // 移动端点击应用筛选按钮
            applyFiltersBtn?.addEventListener('click', () => applyFilters());
            
            // 重置筛选条件
            document.getElementById('resetFilters')?.addEventListener('click', function() {
                categoryFilter.value = '';
                monthFilter.value = '';
                sortFilter.value = 'newest';
                applyFilters();
            });
            
            // 加载更多功能
            document.getElementById('loadMoreBtn')?.addEventListener('click', function() {
                applyFilters(true);
            });
            
            // 为新加载的稿件绑定事件
            function bindNewPostEvents() {
                // 重新渲染Markdown
                renderMarkdownContent();
                
                // 重新绑定媒体下载按钮
                document.querySelectorAll('.media-download-btn:not([data-bound])').forEach(btn => {
                    btn.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        
                        const url = this.dataset.src;
                        const filename = this.dataset.filename;
                        
                        if (url) {
                            downloadFile(url, filename);
                        } else {
                            showNotification('无法获取下载链接', 'error');
                        }
                    });
                    btn.setAttribute('data-bound', 'true');
                });
                
                // 重新绑定点赞事件
                document.querySelectorAll('.like-btn:not([data-bound])').forEach(btn => {
                    btn.addEventListener('click', function() {
                        if (!validateUserLogin()) return;
                        
                        const postId = this.dataset.postId;
                        const likeCountEl = this.querySelector('.like-count');
                        const iconEl = this.querySelector('i');
                        
                        if (this.classList.contains('processing')) return;
                        this.classList.add('processing');
                        const originalIcon = iconEl.className;
                        iconEl.className = 'fa fa-spinner fa-spin mr-1';
                        
                        fetch('', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: `like_post=1&post_id=${encodeURIComponent(postId)}`
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.status === 'success') {
                                likeCountEl.textContent = data.new_count;
                                
                                if (data.action === 'like') {
                                    iconEl.classList.remove('fa-spinner', 'fa-spin');
                                    iconEl.classList.add('fa-heart', 'text-red-500', 'like-animation');
                                    showNotification('点赞成功', 'success');
                                } else {
                                    iconEl.classList.remove('fa-spinner', 'fa-spin');
                                    iconEl.classList.add('fa-heart-o');
                                    showNotification('已取消点赞', 'info');
                                }
                                
                                setTimeout(() => {
                                    iconEl.classList.remove('like-animation');
                                }, 500);
                            } else {
                                iconEl.className = originalIcon;
                                showNotification('操作失败: ' + data.message, 'error');
                            }
                            this.classList.remove('processing');
                        })
                        .catch(error => {
                            console.error('点赞请求失败:', error);
                            iconEl.className = originalIcon;
                            showNotification('操作失败，请重试', 'error');
                            this.classList.remove('processing');
                        });
                    });
                    btn.setAttribute('data-bound', 'true');
                });
                
                // 重新绑定评论事件
                document.querySelectorAll('.comment-btn:not([data-bound])').forEach(btn => {
                    btn.addEventListener('click', function() {
                        if (!validateUserLogin()) return;
                        
                        currentPostId = this.dataset.postId;
                        const postCard = this.closest('.card-hover');
                        const postTitle = postCard.querySelector('h2') ? postCard.querySelector('h2').textContent : '未知稿件';
                        
                        document.getElementById('commentPostTitle').textContent = `- ${postTitle}`;
                        commentLoading.classList.remove('hidden');
                        commentIframe.classList.add('hidden');
                        
                        commentIframe.src = `../评论/?access=${currentPostId}`;
                        commentModal.classList.remove('hidden');
                    });
                    btn.setAttribute('data-bound', 'true');
                });
                
                // 重新绑定分享事件
                document.querySelectorAll('.share-btn:not([data-bound])').forEach(btn => {
                    btn.addEventListener('click', function() {
                        if (!validateUserLogin()) return;
                        
                        currentSharePostId = this.dataset.postId;
                        shareModal.classList.remove('hidden');
                    });
                    btn.setAttribute('data-bound', 'true');
                });
                
                // 重新绑定用户删除事件
                document.querySelectorAll('.user-delete-post-btn:not([data-bound])').forEach(btn => {
                    btn.addEventListener('click', function() {
                        if (!validateUserLogin()) return;
                        
                        const postId = this.dataset.postId;
                        document.getElementById('userDeletePostId').value = postId;
                        userDeleteConfirmModal.classList.remove('hidden');
                    });
                    btn.setAttribute('data-bound', 'true');
                });
                
                // 重新绑定管理员删除事件
                document.querySelectorAll('.delete-post-btn:not([data-bound])').forEach(btn => {
                    btn.addEventListener('click', function() {
                        if (!validateUserLogin()) return;
                        
                        const postId = this.dataset.postId;
                        document.getElementById('deletePostId').value = postId;
                        deleteConfirmModal.classList.remove('hidden');
                    });
                    btn.setAttribute('data-bound', 'true');
                });
                
                // 重新绑定管理员双击删除事件
                document.querySelectorAll('.card-hover:not([data-double-bound])').forEach(card => {
                    if (card.querySelector('.delete-post-btn')) {
                        let lastClick = 0;
                        card.addEventListener('click', function() {
                            const now = new Date().getTime();
                            if (now - lastClick < 300) {
                                const postId = this.dataset.postId;
                                document.getElementById('deletePostId').value = postId;
                                deleteConfirmModal.classList.remove('hidden');
                                document.getElementById('adminEmail').value = '';
                                document.getElementById('adminPassword').value = '';
                            }
                            lastClick = now;
                        });
                        card.setAttribute('data-double-bound', 'true');
                    }
                });
            }
            
            // 返回顶部按钮
            const backToTopBtn = document.getElementById('backToTop');
            
            window.addEventListener('scroll', function() {
                if (window.pageYOffset > 300) {
                    backToTopBtn.classList.remove('opacity-0', 'invisible');
                    backToTopBtn.classList.add('opacity-100', 'visible');
                } else {
                    backToTopBtn.classList.remove('opacity-100', 'visible');
                    backToTopBtn.classList.add('opacity-0', 'invisible');
                }
            });
            
            backToTopBtn.addEventListener('click', function() {
                window.scrollTo({
                    top: 0,
                    behavior: 'smooth'
                });
            });
            
            // 公告弹窗处理
            const announcementModal = document.getElementById('announcementModal');
            if (announcementModal) {
                const closeAnnouncement = document.getElementById('closeAnnouncement');
                
                closeAnnouncement.addEventListener('click', handleCloseAnnouncement);
                
                    function handleCloseAnnouncement() {
                        const hide = document.getElementById('hideAnnouncementToday').checked;
                            if (hide) {
                                // 24h 后自动失效
                                localStorage.setItem('hideAnnouncement', Date.now() + 24 * 60 * 60 * 1000);
                            }
                        announcementModal.classList.add('hidden');
                    }

                    // 3) 页面加载时检查
                    if (announcementModal) {
                        const hideUntil = parseInt(localStorage.getItem('hideAnnouncement') || '0');
                            if (hideUntil > Date.now()) {
                                announcementModal.classList.add('hidden');
                            } else {
                                announcementModal.classList.remove('hidden');
                            }
                    }
                
                document.getElementById('announcementOverlay').addEventListener('click', function() {
                    announcementModal.classList.add('hidden');
                });
            }
            
            // 导航栏滚动效果
            const nav = document.querySelector('nav');
            let lastScrollY = window.scrollY;
            
            window.addEventListener('scroll', () => {
                const currentScrollY = window.scrollY;
                
                if (currentScrollY > 100) {
                    nav.classList.add('py-2', 'shadow-md');
                    nav.classList.remove('py-4');
                } else {
                    nav.classList.add('py-4');
                    nav.classList.remove('py-2', 'shadow-md');
                }
                
                if (currentScrollY > lastScrollY && currentScrollY > 300) {
                    nav.style.transform = 'translateY(-100%)';
                } else {
                    nav.style.transform = 'translateY(0)';
                }
                
                lastScrollY = currentScrollY;
            });
            
            // 页面加载完成后的初始化
            showNotification('服务器连接成功', 'success');
            
            // 检查URL参数，如果有post参数则滚动到对应稿件
            const urlParams = new URLSearchParams(window.location.search);
            const targetPostId = urlParams.get('post');
            if (targetPostId) {
                const targetPost = document.querySelector(`.card-hover[data-post-id="${targetPostId}"]`);
                if (targetPost) {
                    setTimeout(() => {
                        targetPost.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        targetPost.classList.add('ring-2', 'ring-primary');
                        setTimeout(() => {
                            targetPost.classList.remove('ring-2', 'ring-primary');
                        }, 3000);
                    }, 500);
                }
            }
        });
    </script>
    <script> window.IS_ADMIN = <?= $isAdmin ? 'true' : 'false' ?>; </script>
</body>
</html>
