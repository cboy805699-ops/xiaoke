<?php
declare(strict_types=1);

namespace Plugin\banner;

use App\Auth\Auth;
use App\Core\PluginInterface;
use App\Core\Router;

/**
 * 轮播插件：教务端管理首页轮播图。
 *
 * 与旧版一致属于全套餐基础功能（features 表无 banner.manage 码），
 * 不挂 FeatureGate，仅角色守卫；小程序端接口由 P6 统一提供。
 */
final class BannerPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'banner';
    }

    public function register(Router $router): void
    {
        $manage = [Auth::requireRole(3)];

        $router->get('/', [controllers\BannerController::class, 'index'], $manage);
        $router->get('/create', [controllers\BannerController::class, 'create'], $manage);
        $router->post('/create', [controllers\BannerController::class, 'store'], $manage);
        $router->get('/edit/{id}', [controllers\BannerController::class, 'edit'], $manage);
        $router->post('/edit/{id}', [controllers\BannerController::class, 'update'], $manage);
        $router->get('/delete/{id}', [controllers\BannerController::class, 'delete'], [...$manage, \App\Core\Csrf::getMiddleware()]);
        $router->get('/toggle/{id}', [controllers\BannerController::class, 'toggle'], $manage);
        $router->post('/sort/{id}', [controllers\BannerController::class, 'sort'], $manage);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：banners 由 sql/schema-clean.sql 建立
    }
}
