<?php
declare(strict_types=1);

namespace Plugin\skin;

use App\Core\PluginInterface;
use App\Core\Router;

/**
 * 界面皮肤插件：admin/portal token 层 :root 覆盖注入 + 管理端切换页。
 *
 * 路由（ADMIN_ONLY 语义 = Auth::requireRole(3)，同 plugins/system 守卫惯例）：
 *   GET  /skin/manage  切换页（7 张预览卡）
 *   POST /skin/save    保存（Csrf 中间件 + 白名单校验，持久化 system_settings.ui_skin）
 * 注入点：plugins/portal/views/_admin_layout.php 的 admin_layout_skin() 与
 *         plugins/portal/views/_layout.php（学员端 head），均调 Skins::styleTag()。
 */
final class SkinPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'skin';
    }

    public function register(Router $router): void
    {
        $admin = [\App\Auth\Auth::requireRole(3)];
        $ctl = controllers\SkinController::class;
        $router->get('/manage', [$ctl, 'manage'], $admin);
        $router->post('/save', [$ctl, 'save'], [...$admin, \App\Core\Csrf::middleware()]);
    }

    public function menu(): array
    {
        return []; // 入口在系统设置页「界面皮肤」卡片，不进侧边栏/底栏
    }

    public function install(): void
    {
        // 持久化复用既有 system_settings 表（tenant 维度），无需建表
    }
}
