<?php
require 'config.php';
checkAdmin();

if (!isset($_GET['email'])) {
    header('Location: index.php?status=error');
    exit;
}

$email = urldecode($_GET['email']);

try {
    // 删除用户
    $stmt = $db->prepare("DELETE FROM user WHERE email = :email");
    $stmt->execute([':email' => $email]);
    
    // 记录操作日志（可选功能）
    $adminEmail = $_SESSION['admin_email'] ?? '未知管理员';
    error_log("管理员 {$adminEmail} 删除了用户: {$email} 于 " . date('Y-m-d H:i:s'));
    
    header('Location: index.php?status=deleted');
    exit;
} catch (PDOException $e) {
    error_log("删除用户失败: " . $e->getMessage());
    header('Location: index.php?status=error');
    exit;
}
?>
    