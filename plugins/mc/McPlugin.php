<?php
declare(strict_types=1);

namespace Plugin\mc;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\PluginInterface;
use App\Core\Router;

/**
 * 人工核销插件（P11d）。
 * D7：旧站 mc_* 无功能码映射，本插件只挂角色守卫，与旧站权限等价。
 */
final class McPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'mc';
    }

    public function register(Router $router): void
    {
        $guard = [Auth::requireRole(2, 3)];
        $ctl = controllers\McController::class;

        $router->get('/', [$ctl, 'index'], $guard);
        $router->get('/edit', [$ctl, 'editForm'], $guard);
        $router->get('/edit/{id}', [$ctl, 'editForm'], $guard);
        $router->post('/edit', [$ctl, 'save'], [...$guard, Csrf::middleware()]);
        $router->post('/edit/{id}', [$ctl, 'save'], [...$guard, Csrf::middleware()]);
        $router->get('/view/{id}', [$ctl, 'view'], $guard);
        // 旧 mc_list.php POST do=end（表单），保留 POST + CSRF
        $router->post('/end/{id}', [$ctl, 'end'], [...$guard, Csrf::middleware()]);
        // 旧 mc_ajax：前端用 X-CSRF-Token 头，Csrf::middleware 兼容头校验
        $router->post('/ajax', [$ctl, 'ajax'], [...$guard, Csrf::middleware()]);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        McService::ensureTables();
    }
}
