<?php
require_once 'config.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// 引入PHPMailer库
require 'vendor/autoload.php';

class Mailer {
    private $mail;

    public function __construct() {
        $this->mail = new PHPMailer(true);
        
        try {
            // 服务器配置
            $this->mail->SMTPDebug = SMTP::DEBUG_OFF;                      // 关闭调试输出
            $this->mail->isSMTP();                                        // 使用SMTP
            $this->mail->Host       = Config::get('MAIL_HOST');            // SMTP服务器
            $this->mail->SMTPAuth   = true;                               // 启用SMTP认证
            $this->mail->Username   = Config::get('MAIL_USERNAME');        // SMTP用户名
            $this->mail->Password   = Config::get('MAIL_PASSWORD');        // SMTP密码
            $this->mail->SMTPSecure = Config::get('MAIL_ENCRYPTION');      // 启用加密
            $this->mail->Port       = Config::get('MAIL_PORT');            // 端口号
            
            // 发件人
            $this->mail->setFrom(
                Config::get('MAIL_FROM_ADDRESS'), 
                Config::get('MAIL_FROM_NAME')
            );
        } catch (Exception $e) {
            error_log("邮件初始化失败: " . $this->mail->ErrorInfo);
            throw new Exception("邮件服务初始化失败，请稍后再试");
        }
    }

    // 发送验证码邮件
    public function sendVerificationCode($toEmail, $code) {
        try {
            // 收件人
            $this->mail->addAddress($toEmail);
            
            // 邮件内容
            $this->mail->isHTML(true);                                  // 启用HTML格式
            $this->mail->Subject = '校园墙 - 验证码';
            $this->mail->Body    = "
                <h2>校园墙验证码</h2>
                <p>您的验证码是: <strong style='font-size: 24px; color: #3498db;'>{$code}</strong></p>
                <p>验证码有效期为10分钟，请尽快使用。</p>
                <p>如果不是您本人操作，请忽略此邮件。</p>
            ";
            $this->mail->AltBody = "您的验证码是: {$code}\n验证码有效期为10分钟，请尽快使用。";
            
            $this->mail->send();
            return true;
        } catch (Exception $e) {
            error_log("邮件发送失败: " . $this->mail->ErrorInfo);
            return false;
        }
    }
}
?>
