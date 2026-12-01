<?php
/**
 * 销课云 v2 新框架入口（插件化）。
 *
 * 路径风格（Nginx 配 rewrite 后）：https://域名/demo
 * 兼容风格（无需 rewrite）：      https://域名/v2.php?_r=demo
 *
 * CLI 安装插件（幂等建表）：php v2.php install
 * 独立项目：D:/xiaoke1（数据库沿用原 xiaoke 的库，通过本项目 .env 配置连接）
 */
declare(strict_types=1);

require_once __DIR__ . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(__DIR__))->register();

$app = App\Core\App::boot(__DIR__);

// CLI：php v2.php install —— 执行所有插件 install()（幂等）
if (PHP_SAPI === 'cli') {
    $cmd = $argv[1] ?? '';
    if ($cmd === 'install') {
        $done = $app->installPlugins();
        echo "已安装插件: " . implode(', ', $done) . PHP_EOL;
        foreach ($app->plugins->errors() as $err) {
            echo "[错误] {$err}" . PHP_EOL;
        }
        exit(0);
    }
    echo "用法: php v2.php install\n";
    exit(0);
}

// 兼容无 rewrite 环境：/v2.php?_r=demo
$app->run($_GET['_r'] ?? '');
