<?php
class Config {
    private static $config = [];

    public static function load($file) {
        if (!file_exists($file)) {
            throw new Exception("Config file not found: " . $file);
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos(trim($line), '#') === 0) {
                continue;
            }

            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            self::$config[$key] = $value;
        }
    }

    public static function get($key, $default = null) {
        return isset(self::$config[$key]) ? self::$config[$key] : $default;
    }
}

// 加载配置文件
try {
    Config::load(__DIR__ . '/.env');
} catch (Exception $e) {
    die("配置文件加载失败: " . $e->getMessage());
}
?>
