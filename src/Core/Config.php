<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 独立配置加载器：读取项目根目录 .env，不依赖旧项目的 modules/config.php。
 * 优先级：系统环境变量 > .env 文件 > 默认值。
 */
final class Config
{
    private static array $values = [];
    private static bool $loaded = false;

    public static function load(string $rootDir): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        $envFile = rtrim($rootDir, '/\\') . '/.env';
        if (is_file($envFile) && is_readable($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $idx => $line) {
                $line = trim((string)$line);
                if ($idx === 0) {
                    $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
                }
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $val] = explode('=', $line, 2);
                $key = trim($key);
                $val = trim($val);
                if (strlen($val) >= 2 && (($val[0] === '"' && str_ends_with($val, '"')) || ($val[0] === "'" && str_ends_with($val, "'")))) {
                    $val = substr($val, 1, -1);
                }
                if ($key !== '' && getenv($key) === false) {
                    self::$values[$key] = $val;
                    $_ENV[$key] = $val;
                }
            }
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $v = getenv($key);
        if ($v !== false && $v !== '') {
            return (string)$v;
        }
        return self::$values[$key] ?? $default;
    }
}
