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
    header('Location: index.php');
    exit;
}

$errors = [];
$email = trim($_POST['email'] ?? '');
$loginMethod = $_POST['login_method'] ?? 'password';

// 验证邮箱
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = '请输入有效的邮箱地址';
}

// 根据登录方式验证
if ($loginMethod === 'password') {
    // 密码登录
    $password = $_POST['password'] ?? '';
    
    if (empty($password)) {
        $errors[] = '请输入密码';
    }
} else {
    // 验证码登录
    $verificationCode = $_POST['verification_code'] ?? '';
    
    if (empty($verificationCode)) {
        $errors[] = '请输入验证码';
    } elseif (!isset($_SESSION['verification_code']) || 
              $_SESSION['verification_code']['email'] !== $email || 
              $_SESSION['verification_code']['code'] != $verificationCode || 
              $_SESSION['verification_code']['expires_at'] < time()) {
        $errors[] = '验证码无效或已过期';
    }
}

// 如果有错误，返回登录页面
if (!empty($errors)) {
    $_SESSION['login_errors'] = $errors;
    header('Location: index.php');
    exit;
}

// 验证用户
$db = new Database();
$conn = $db->connect();

// 准备查询
$stmt = $conn->prepare("SELECT email, password FROM user WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();
    
    // 密码验证（如果是密码登录方式）
    if ($loginMethod === 'password' && !password_verify($password, $user['password'])) {
        $errors[] = '密码不正确';
    }
} else {
    $errors[] = '该邮箱未注册';
}

$stmt->close();
$db->close();

// 处理错误
if (!empty($errors)) {
    $_SESSION['login_errors'] = $errors;
    header('Location: index.php');
    exit;
}

// 登录成功，清除验证码会话（如果是验证码登录）
if ($loginMethod === 'code') {
    unset($_SESSION['verification_code']);
}

// 设置cookie，有效期7天
setcookie('user', $email, time() + 7 * 24 * 3600, '/');

// 跳转到主页面
header('Location: ../main');
exit;
