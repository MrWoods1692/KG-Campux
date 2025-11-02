<?php
session_start();

// 处理清除临时头像的请求
if (isset($_GET['action']) && $_GET['action'] === 'clear') {
    unset($_SESSION['temp_avatar']);
    echo json_encode(['status' => 'success', 'message' => '已清除临时头像']);
    exit;
}

// 处理头像上传
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['avatar'])) {
    $file = $_FILES['avatar'];
    
    // 检查文件是否上传成功
    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['status' => 'error', 'message' => '文件上传失败，请重试']);
        exit;
    }
    
    // 检查文件类型
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
    if (!in_array($file['type'], $allowedTypes)) {
        echo json_encode(['status' => 'error', 'message' => '只允许上传JPG、PNG或GIF格式的图片']);
        exit;
    }
    
    // 检查文件大小（5MB）
    $maxSize = 5 * 1024 * 1024; // 5MB
    if ($file['size'] > $maxSize) {
        echo json_encode(['status' => 'error', 'message' => '文件大小不能超过5MB']);
        exit;
    }
    
    // 准备上传到京东图床API
    $apiUrl = 'https://api.xinyew.cn/api/jdtc';
    
    // 创建cURL请求
    $ch = curl_init();
    
    // 准备表单数据
    $postData = [
        'file' => new CURLFile($file['tmp_name'], $file['type'], $file['name'])
    ];
    
    // 设置cURL选项
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // 生产环境建议开启
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false); // 生产环境建议开启
    
    // 执行请求并获取响应
    $response = curl_exec($ch);
    
    // 检查是否有错误
    if (curl_errno($ch)) {
        $error = curl_error($ch);
        curl_close($ch);
        echo json_encode(['status' => 'error', 'message' => '上传失败: ' . $error]);
        exit;
    }
    
    curl_close($ch);
    
    // 解析响应
    $result = json_decode($response, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        echo json_encode(['status' => 'error', 'message' => '解析响应失败']);
        exit;
    }
    
    // 检查API返回结果
    if (isset($result['errno']) && $result['errno'] === 0 && isset($result['data']['url'])) {
        // 保存头像URL到会话
        $_SESSION['temp_avatar'] = $result['data']['url'];
        
        echo json_encode([
            'status' => 'success',
            'message' => '头像上传成功',
            'url' => $result['data']['url']
        ]);
    } else {
        $message = isset($result['message']) ? $result['message'] : '上传失败，请重试';
        echo json_encode(['status' => 'error', 'message' => $message]);
    }
    
    exit;
}

// 无效请求
echo json_encode(['status' => 'error', 'message' => '无效的请求']);
exit;
