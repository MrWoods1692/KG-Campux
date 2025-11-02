<?php
require_once 'config.php';

class Database {
    private static $instance = null;
    private $conn;

    private function __construct() {
        $host = Config::get('DB_HOST');
        $db   = Config::get('DB_DATABASE');
        $user = Config::get('DB_USERNAME');
        $pass = Config::get('DB_PASSWORD');
        $port = Config::get('DB_PORT', 3306);

        try {
            $this->conn = new PDO(
                "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4",
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
                ]
            );
            
            // 检查并创建用户表
            $this->createUserTable();
        } catch(PDOException $e) {
            die("数据库连接失败: " . $e->getMessage());
        }
    }

    // 单例模式
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    // 防止克隆
    private function __clone() {}

    // 防止反序列化
    private function __wakeup() {}

    // 获取数据库连接
    public function getConnection() {
        return $this->conn;
    }

    // 创建用户表（如果不存在）
    private function createUserTable() {
        $sql = "CREATE TABLE IF NOT EXISTS `user` (
            `email` VARCHAR(255) NOT NULL PRIMARY KEY,
            `username` VARCHAR(100) NOT NULL,
            `avatar` VARCHAR(255) DEFAULT NULL,
            `password` VARCHAR(255) NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
        
        $this->conn->exec($sql);
    }

    // 检查邮箱是否已存在
    public function emailExists($email) {
        $stmt = $this->conn->prepare("SELECT email FROM user WHERE email = :email");
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        return $stmt->rowCount() > 0;
    }

    // 注册新用户
    public function registerUser($email, $username, $avatar, $password) {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        $stmt = $this->conn->prepare("
            INSERT INTO user (email, username, avatar, password) 
            VALUES (:email, :username, :avatar, :password)
        ");
        
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':username', $username);
        $stmt->bindParam(':avatar', $avatar);
        $stmt->bindParam(':password', $hashedPassword);
        
        return $stmt->execute();
    }

    // 通过邮箱获取用户
    public function getUserByEmail($email) {
        $stmt = $this->conn->prepare("SELECT * FROM user WHERE email = :email");
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        return $stmt->fetch();
    }

    // 验证密码
    public function verifyPassword($user, $password) {
        return password_verify($password, $user['password']);
    }
}
?>
