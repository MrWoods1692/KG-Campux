<?php
// 启动会话（如果你的应用使用会话）
session_start();

// 清除用户会话（如果使用会话）
$_SESSION = array();
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_destroy();

// 删除user cookie
if (isset($_COOKIE['user'])) {
    // 设置cookie过期时间为过去，使其被浏览器删除
    setcookie('user', '', time() - 360000, '/');
    unset($_COOKIE['user']);
}

// 重定向到登录页面或首页
header("Location: ../");
exit;
?>
