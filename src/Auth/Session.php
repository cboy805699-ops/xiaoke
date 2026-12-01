<?php
declare(strict_types=1);

namespace App\Auth;

/**
 * 会话启动：与旧系统共用同一个 session（名称、保存路径、Cookie 策略），
 * 保证已在旧系统登录的用户切到新框架后仍然在线。
 */
class Session
{
    private static bool $started = false;

    public static function start(string $legacyRoot): void
    {
        if (self::$started || session_status() !== PHP_SESSION_NONE) {
            self::$started = true;
            return;
        }
        self::$started = true;

        // 复用旧项目的安全 Cookie 配置函数（只读引用，不改旧代码）
        $security = rtrim($legacyRoot, '/\\') . '/modules/security.php';
        if (is_file($security)) {
            require_once $security;
        }

        $savePath = rtrim($legacyRoot, '/\\') . '/data/sessions';
        if (!is_dir($savePath)) {
            @mkdir($savePath, 0755, true);
        }
        if (is_dir($savePath) && is_writable($savePath)) {
            session_save_path($savePath);
        }

        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_strict_mode', '1');
        session_cache_limiter('nocache');
        if (function_exists('configureSecureSession')) {
            configureSecureSession();
        }
        session_name(defined('SESSION_NAME') ? SESSION_NAME : 'school_system_session');
        session_start();
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string ...$keys): void
    {
        foreach ($keys as $key) {
            unset($_SESSION[$key]);
        }
    }
}
