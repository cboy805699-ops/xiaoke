<?php
declare(strict_types=1);

namespace Plugin\points;

use App\Auth\Auth;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;

/** 积分商城插件：教务端积分/商品/核销管理 + 学生端商城。 */
final class PointsPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'points';
    }

    public function register(Router $router): void
    {
        $manage = [Auth::requireRole(3), FeatureGate::middleware('points.manage')];

        // 积分管理（按学生）
        $router->get('/', [controllers\PointsController::class, 'index'], $manage);
        $router->get('/manage/{studentId}', [controllers\PointsController::class, 'manage'], $manage);
        $router->post('/manage/{studentId}', [controllers\PointsController::class, 'operate'], $manage);

        // 自定义积分档位保存（旧 points_presets_save AJAX JSON 端点 · R1 §4.3）：
        // 守卫语义同旧版 —— 分发层仅功能门（登录由 FeatureGate 处理），
        // 登录/管理员/方法/参数校验在控制器内以 JSON 错误体返回
        $presetsGate = [FeatureGate::middleware('points.manage')];
        $router->post('/presets/save', [controllers\PointsController::class, 'presetsSave'], $presetsGate);
        $router->get('/presets/save', [controllers\PointsController::class, 'presetsSave'], $presetsGate);

        // 商品管理
        $router->get('/products', [controllers\PointsController::class, 'products'], $manage);
        $router->get('/products/create', [controllers\PointsController::class, 'productCreate'], $manage);
        $router->post('/products/create', [controllers\PointsController::class, 'productStore'], $manage);
        $router->get('/products/edit/{id}', [controllers\PointsController::class, 'productEdit'], $manage);
        $router->post('/products/edit/{id}', [controllers\PointsController::class, 'productUpdate'], $manage);
        $router->get('/products/delete/{id}', [controllers\PointsController::class, 'productDelete'], [...$manage, \App\Core\Csrf::getMiddleware()]);
        $router->get('/products/toggle/{id}', [controllers\PointsController::class, 'productToggle'], $manage);

        // 学生端
        $student = [[Auth::class, 'requireUser'], FeatureGate::middleware('points.shop')];
        $router->get('/shop', [controllers\PointsController::class, 'shop'], $student);
        $router->post('/shop/exchange/{id}', [controllers\PointsController::class, 'exchange'], $student);
        $router->get('/mine', [controllers\PointsController::class, 'mine'], $student);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：student_points / point_products / messages 由 sql/schema-clean.sql 建立
    }
}
