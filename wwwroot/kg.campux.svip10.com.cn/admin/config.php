<?php
session_start();

// 从父目录读取.env文件
$envPath = dirname(__DIR__) . '/.env';

if (!file_exists($envPath)) {
    die("找不到.env文件，请确保文件存在于父目录中");
}

// 解析.env文件
$env = [];
$lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
foreach ($lines as $line) {
    // 跳过注释
    if (strpos(trim($line), '#') === 0) {
        continue;
    }
    
    // 解析键值对
    list($key, $value) = explode('=', $line, 2);
    $env[trim($key)] = trim($value);
}

// 数据库配置
$dbHost = $env['DB_HOST'] ?? 'localhost';
$dbPort = $env['DB_PORT'] ?? '3306';
$dbName = $env['DB_DATABASE'] ?? '';
$dbUser = $env['DB_USERNAME'] ?? '';
$dbPass = $env['DB_PASSWORD'] ?? '';

// 初始化数据库连接
try {
    $db = new PDO(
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

// 获取所有管理员账号
$admins = [];
$i = 1;
while (isset($env["ADMIN_{$i}_EMAIL"]) && isset($env["ADMIN_{$i}_PASSWORD"])) {
    $admins[] = [
        'email' => $env["ADMIN_{$i}_EMAIL"],
        'password' => $env["ADMIN_{$i}_PASSWORD"]
    ];
    $i++;
}

// 检查是否已登录
function isLoggedIn() {
    return isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
}

// 验证管理员权限，如果未登录则重定向到登录页
function checkAdmin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

// 验证管理员凭据
function validateAdmin($email, $password, $admins) {
    foreach ($admins as $admin) {
        if ($admin['email'] === $email) {
            // 检查密码是否匹配（支持明文和bcrypt哈希）
            if ($password === $admin['password'] || password_verify($password, $admin['password'])) {
                return true;
            }
        }
    }
    return false;
}
?>
    