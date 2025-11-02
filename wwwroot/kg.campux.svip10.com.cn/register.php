<?php
session_start();
require_once 'db_connect.php';

// 检查是否已登录
if (isset($_COOKIE['user'])) {
    header('Location: ../main');
    exit;
}

// 仅处理POST请求
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php#register');
    exit;
}

$errors = [];

// 获取表单数据
$email = trim($_POST['email'] ?? '');
$verificationCode = $_POST['verification_code'] ?? '';
$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';

// 验证邮箱
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = '请输入有效的邮箱地址';
}

// 验证验证码
if (empty($verificationCode)) {
    $errors[] = '请输入验证码';
} elseif (!isset($_SESSION['verification_code']) || 
          $_SESSION['verification_code']['email'] !== $email || 
          $_SESSION['verification_code']['code'] != $verificationCode || 
          $_SESSION['verification_code']['expires_at'] < time()) {
    $errors[] = '验证码无效或已过期';
}

// 验证用户名
if (empty($username)) {
    $errors[] = '请输入用户名';
} elseif (strlen($username) < 2 || strlen($username) > 20) {
    $errors[] = '用户名长度必须在2-20个字符之间';
}

// 验证密码
if (empty($password)) {
    $errors[] = '请输入密码';
} elseif (strlen($password) < 6) {
    $errors[] = '密码长度不能少于6位';
}

// 验证确认密码
if (empty($confirmPassword)) {
    $errors[] = '请再次输入密码';
} elseif ($password !== $confirmPassword) {
    $errors[] = '两次输入的密码不一致';
}

// 如果有错误，返回注册页面
if (!empty($errors)) {
    $_SESSION['register_errors'] = $errors;
    header('Location: index.php#register');
    exit;
}

// 检查邮箱是否已注册
$db = new Database();
$conn = $db->connect();

$stmt = $conn->prepare("SELECT email FROM user WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $errors[] = '该邮箱已注册';
    $_SESSION['register_errors'] = $errors;
    $stmt->close();
    $db->close();
    header('Location: index.php#register');
    exit;
}

$stmt->close();

// 获取头像URL（如果已上传）
$avatar = $_SESSION['temp_avatar'] ?? 'https://img20.360buyimg.com/openfeedback/jfs/t1/166419/36/24916/1167/65593e9F04f9220/4d2c5d4e31e03a9.jpg';
unset($_SESSION['temp_avatar']); // 清除临时头像

// 插入新用户
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare("INSERT INTO user (email, username, avatar, password) VALUES (?, ?, ?, ?)");
$stmt->bind_param("ssss", $email, $username, $avatar, $hashedPassword);

if (!$stmt->execute()) {
    $errors[] = '注册失败，请稍后再试';
    $_SESSION['register_errors'] = $errors;
    $stmt->close();
    $db->close();
    header('Location: index.php#register');
    exit;
}

$stmt->close();
$db->close();

// 清除验证码会话
unset($_SESSION['verification_code']);

// 设置cookie，有效期7天
setcookie('user', $email, time() + 7 * 24 * 3600, '/');

// 跳转到主页面
header('Location: ../main');
exit;
