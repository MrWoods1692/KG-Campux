<?php
require_once __DIR__ . '/../vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use Redis;

// 加载环境变量
$env = include __DIR__ . '/loadEnv.php';

// Redis连接
$redis = new Redis();
$redis->connect($env['REDIS_HOST'], (int)$env['REDIS_PORT']);
$redis->auth($env['REDIS_PASSWORD']);
$redis->select((int)$env['REDIS_DB']);

// 邮件配置
$mailConfig = [
    'host' => $env['MAIL_HOST'],
    'user' => $env['MAIL_USERNAME'],
    'pass' => $env['MAIL_PASSWORD'],
    'port' => (int)($env['MAIL_PORT'] ?? 587),
    'encryption' => $env['MAIL_ENCRYPTION'] ?? 'tls',
    'from' => $env['MAIL_FROM_ADDRESS'],
    'fromName' => $env['MAIL_FROM_NAME'] ?? '校园墙管理'
];

// 常驻消费队列
while (true) {
    // 阻塞获取队列消息（避免空轮询）
    $emailJson = $redis->blPop('queue:email', 0)[1];
    $emailData = json_decode($emailJson, true);

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->CharSet = 'UTF-8';
        $mail->Encoding = 'base64';
        $mail->Host = $mailConfig['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $mailConfig['user'];
        $mail->Password = $mailConfig['pass'];
        $mail->SMTPSecure = $mailConfig['encryption'] === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $mailConfig['port'];

        $mail->setFrom($mailConfig['from'], $mailConfig['fromName']);
        $mail->addAddress($emailData['to']);
        $mail->isHTML(true);
        $mail->Subject = $emailData['subject'];
        $mail->Body = $emailData['body'];

        $mail->send();
        echo "邮件发送成功：" . $emailData['to'] . "\n";
    } catch (Exception $e) {
        // 失败重试（最多3次）
        $retryKey = "email:retry:" . md5($emailJson);
        $retryCount = (int)$redis->get($retryKey);
        if ($retryCount < 3) {
            $redis->set($retryKey, $retryCount + 1, 3600);
            $redis->rPush('queue:email', $emailJson);
            echo "邮件发送失败，重试" . ($retryCount + 1) . "次：" . $e->getMessage() . "\n";
        } else {
            // 重试失败，记录日志
            file_put_contents(__DIR__ . '/email_error.log', date('Y-m-d H:i:s') . " - " . $e->getMessage() . "\n", FILE_APPEND);
            echo "邮件发送失败（已重试3次）：" . $e->getMessage() . "\n";
        }
    }
}