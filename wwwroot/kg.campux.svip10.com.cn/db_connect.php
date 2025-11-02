<?php
class Database {
    private $conn;
    private $host;
    private $db;
    private $user;
    private $pass;
    private $port;

    // 构造函数，加载配置
    public function __construct() {
        $env = parse_ini_file('.env');
        $this->host = $env['DB_HOST'] ?? 'localhost';
        $this->db = $env['DB_DATABASE'] ?? '';
        $this->user = $env['DB_USERNAME'] ?? '';
        $this->pass = $env['DB_PASSWORD'] ?? '';
        $this->port = $env['DB_PORT'] ?? 3306;
        $this->conn = null;
    }

    // 连接数据库
    public function connect() {
        // 已连接则直接返回
        if ($this->conn !== null) {
            return $this->conn;
        }

        // 创建连接
        $this->conn = new mysqli($this->host, $this->user, $this->pass, $this->db, $this->port);

        // 检查连接
        if ($this->conn->connect_error) {
            die("连接失败: " . $this->conn->connect_error);
        }

        // 设置字符集
        $this->conn->set_charset("utf8mb4");

        // 检查并创建用户表
        $this->createUserTable();

        return $this->conn;
    }

    // 检查并创建用户表
    private function createUserTable() {
        $sql = "CREATE TABLE IF NOT EXISTS `user` (
            `email` VARCHAR(255) NOT NULL PRIMARY KEY,
            `username` VARCHAR(50) NOT NULL,
            `avatar` TEXT,
            `password` VARCHAR(255) NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        if (!$this->conn->query($sql)) {
            error_log("创建用户表失败: " . $this->conn->error);
        }
    }

    // 关闭连接
    public function close() {
        if ($this->conn !== null) {
            $this->conn->close();
            $this->conn = null;
        }
    }
}
