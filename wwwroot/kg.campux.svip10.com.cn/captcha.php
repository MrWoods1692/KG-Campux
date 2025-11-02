
<?php
header('Content-Type: text/html; charset=utf-8');

session_start();
require 'vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// 加载环境变量
$env = parse_ini_file('.env');

// 仅处理POST请求
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['action']) || $_POST['action'] !== 'send_code') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => '无效的请求']);
    exit;
}

$email = $_POST['email'] ?? '';

// 验证邮箱
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => '请输入有效的邮箱地址']);
    exit;
}

// 生成6位数字验证码
$code = rand(100000, 999999);

// 保存验证码到会话，有效期5分钟
$_SESSION['verification_code'] = [
    'code' => $code,
    'email' => $email,
    'expires_at' => time() + 300
];

// 发送验证码邮件
$mail = new PHPMailer(true);

try {
    // 服务器配置
    // 设置编码 - 修复乱码的关键
    $mail->CharSet = 'UTF-8';
    $mail->Encoding = 'base64';
    
    $mail->isSMTP();
    $mail->Host = $env['MAIL_HOST'];
    $mail->SMTPAuth = true;
    $mail->Username = $env['MAIL_USERNAME'];
    $mail->Password = $env['MAIL_PASSWORD'];
    $mail->SMTPSecure = $env['MAIL_ENCRYPTION'];
    $mail->Port = $env['MAIL_PORT'];

    // 收件人
    $mail->setFrom($env['MAIL_FROM_ADDRESS'], $env['MAIL_FROM_NAME']);
    $mail->addAddress($email);

    // 邮件内容 - 美化的HTML模板
    $mail->isHTML(true);
    $mail->Subject = '【校园墙】您的验证码';
    
    // 美化的邮件模板
    $mail->Body = '
    <!DOCTYPE html>
    <html lang="zh-CN">
    <head>
        <meta charset="UTF-8">
        <title>校园墙验证码</title>
        <style>
            body {
                font-family: "Microsoft YaHei", "Helvetica Neue", Arial, sans-serif;
                background-color: #f5f7fa;
                margin: 0;
                padding: 0;
            }
            .container {
                max-width: 600px;
                margin: 0 auto;
                padding: 20px;
            }
            .email-card {
                background-color: #ffffff;
                border-radius: 12px;
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
                overflow: hidden;
            }
            .email-header {
                background-color: #4361EE;
                padding: 20px 30px;
                color: white;
            }
            .email-header h1 {
                margin: 0;
                font-size: 22px;
                display: flex;
                align-items: center;
            }
            .email-header h1 i {
                margin-right: 10px;
            }
            .email-body {
                padding: 30px;
            }
            .greeting {
                font-size: 16px;
                color: #333333;
                margin-bottom: 20px;
            }
            .code-container {
                text-align: center;
                margin: 30px 0;
            }
            .verification-code {
                font-size: 32px;
                font-weight: bold;
                letter-spacing: 8px;
                color: #4361EE;
                background-color: #f5f7fa;
                padding: 15px 0;
                border-radius: 8px;
                display: inline-block;
                min-width: 300px;
                box-shadow: 0 2px 8px rgba(67, 97, 238, 0.1);
            }
            .info {
                color: #666666;
                font-size: 14px;
                line-height: 1.6;
            }
            .note {
                background-color: #fff8e1;
                border-left: 4px solid #ffc107;
                padding: 12px 15px;
                margin: 20px 0;
                font-size: 14px;
                color: #6d4c41;
                border-radius: 0 4px 4px 0;
            }
            .email-footer {
                padding: 20px 30px;
                background-color: #f9fafb;
                border-top: 1px solid #f0f0f0;
                color: #999999;
                font-size: 12px;
                text-align: center;
            }
            .logo {
                display: inline-block;
                margin-right: 10px;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="email-card">
                <div class="email-header">
                    <h1>
                        <span class="logo">🏫</span>
                        校园墙验证码
                    </h1>
                </div>
                <div class="email-body">
                    <p class="greeting">亲爱的用户，您好！</p>
                    <p class="info">您正在进行校园墙的验证操作，您的验证码如下：</p>
                    
                    <div class="code-container">
                        <div class="verification-code">'.$code.'</div>
                    </div>
                    
                    <p class="info">该验证码有效期为5分钟，请在有效期内完成验证。</p>
                    
                    <div class="note">
                        <strong>注意：</strong>如非本人操作，请忽略此邮件，您的账号安全不会受到影响。
                    </div>
                </div>
                <div class="email-footer">
                    <p>校园墙 - 连接校园，分享生活</p>
                    <p>© '.date('Y').' KG-Campux</p>
                </div>
            </div>
        </div>
    </body>
    </html>
    ';
    
    $mail->send();
    
    // 返回成功响应
    echo json_encode([
        'status' => 'success',
        'message' => '验证码已发送至您的邮箱，请注意查收（有效期5分钟）'
    ]);
} catch (Exception $e) {
    // 记录错误日志
    error_log("邮件发送失败: " . $mail->ErrorInfo);
    
    // 返回错误响应
    echo json_encode([
        'status' => 'error',
        'message' => '验证码发送失败，请稍后再试'
    ]);
}
