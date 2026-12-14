<?php
declare(strict_types=1);

namespace Plugin\demo;

use App\Core\PluginInterface;
use App\Core\Router;

/**
 * 示例插件入口：演示插件契约的标准写法。
 * 新插件复制本目录，改 plugin.json 和本文件即可。
 */
class DemoPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'demo';
    }

    public function register(Router $router): void
    {
        // 路由路径自动带插件名前缀：这里注册后的实际路径是 /demo、/demo/add、/demo/delete/{id}
        $router->get('/', [controllers\DemoController::class, 'index']);
        $router->post('/add', [controllers\DemoController::class, 'add']);
        $router->get('/delete/{id}', [controllers\DemoController::class, 'delete'], [\App\Core\Csrf::getMiddleware()]);

        // P2 守卫示例：/demo/protected 需登录；/demo/admin 需教务角色
        $router->get('/protected', [controllers\DemoController::class, 'protected'], [[\App\Auth\Auth::class, 'requireUser']]);
        $router->get('/admin', [controllers\DemoController::class, 'admin'], [\App\Auth\Auth::requireRole(3)]);
    }

    public function menu(): array
    {
        return [
            ['path' => '', 'title' => '示例列表', 'group' => '系统', 'icon' => '◆'],
        ];
    }

    public function install(): void
    {
        // 幂等迁移：插件自己的表，重复执行不报错
        \App\Core\Db::execute(<<<'SQL'
        CREATE TABLE IF NOT EXISTS `plugin_demo_notes` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `content` VARCHAR(255) NOT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }
}
