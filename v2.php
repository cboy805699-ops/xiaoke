<?php
/**
 * 销课云 v2 新框架入口（插件化）。
 *
 * 路径风格（Nginx 配 rewrite 后）：https://域名/demo
 * 兼容风格（无需 rewrite）：      https://域名/v2.php?_r=demo
 *
 * CLI 安装插件（幂等建表）：php v2.php install
 * 独立项目：D:/xiaoke1（数据库依赖原项目 D:/xiaoke 的 modules/config.php + db.php，可通过 XIAOKE_LEGACY_ROOT 指定路径）
 */
declare(strict_types=1);

// 静态文件直通（php -S 内置 server：router 返回 false 即直接输出该文件）。
// 放在框架启动之前，静态请求不 boot 全框架；生产 Nginx 由 web 服务器直接服务。
if (PHP_SAPI !== 'cli') {
    $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $reqFile = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $reqPath);
    if ($reqPath !== '/' && is_file($reqFile) && !str_ends_with($reqPath, '.php')) {
        return false;
    }
}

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
    if ($cmd === 'routes') {
        foreach ($app->router->dump() as $route) {
            echo $route . PHP_EOL;
        }
        exit(0);
    }
    echo "用法: php v2.php install|routes\n";
    exit(0);
}

// 兼容无 rewrite 环境：/v2.php?_r=demo
// 根路径兜底（对齐旧站 / 即首页）：本地 php -S 与部分部署形态下 / 会落进本入口，
// 未带 _r 时跳转前台首页，避免裸 404。/v2.php 裸路径同样兜底（GET 表单 action 丢 query 时的安全网）。
if (PHP_SAPI !== 'cli' && ($_GET['_r'] ?? '') === ''
    && in_array((parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'), ['/', '/v2.php'], true)) {
    App\Tenant\TenantResolver::url('portal/home') !== ''
        ? App\Core\Response::redirect(App\Tenant\TenantResolver::url('portal/home'))
        : App\Core\Response::redirect('/v2.php?_r=portal/home');
}
$app->run($_GET['_r'] ?? '');
