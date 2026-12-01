<?php
/**
 * 简易 PSR-4 自动加载器（避免引入 composer 依赖，保持部署简单）。
 * 映射：
 *   App\          -> src/
 *   Plugin\{名称}\ -> plugins/{名称}/
 */
declare(strict_types=1);

namespace App\Core;

final class Autoloader
{
    private string $rootDir;

    public function __construct(string $rootDir)
    {
        $this->rootDir = rtrim($rootDir, '/\\');
    }

    public function register(): void
    {
        spl_autoload_register([$this, 'load']);
    }

    public function load(string $class): void
    {
        if (str_starts_with($class, 'App\\')) {
            $path = $this->rootDir . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        } elseif (preg_match('/^Plugin\\\\([A-Za-z0-9_]+)\\\\(.+)$/', $class, $m)) {
            // Plugin\demo\controllers\DemoController -> plugins/demo/controllers/DemoController.php
            $path = $this->rootDir . '/plugins/' . strtolower($m[1]) . '/' . str_replace('\\', '/', $m[2]) . '.php';
        } else {
            return;
        }
        if (is_file($path)) {
            require $path;
        }
    }
}
