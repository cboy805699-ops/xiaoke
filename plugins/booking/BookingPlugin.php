<?php
declare(strict_types=1);

namespace Plugin\booking;

use App\Auth\Auth;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;

/** 预约插件：教务端表单字段与记录管理 + 公开提交页。 */
final class BookingPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'booking';
    }

    public function register(Router $router): void
    {
        $manage = [Auth::requireRole(3), FeatureGate::middleware('booking.system')];

        // 表单字段管理
        $router->get('/', [controllers\BookingController::class, 'fields'], $manage);
        $router->get('/fields/create', [controllers\BookingController::class, 'fieldCreate'], $manage);
        $router->post('/fields/create', [controllers\BookingController::class, 'fieldStore'], $manage);
        $router->get('/fields/edit/{id}', [controllers\BookingController::class, 'fieldEdit'], $manage);
        $router->post('/fields/edit/{id}', [controllers\BookingController::class, 'fieldUpdate'], $manage);
        $router->get('/fields/delete/{id}', [controllers\BookingController::class, 'fieldDelete'], $manage);

        // 预约记录跟进
        $router->get('/records', [controllers\BookingController::class, 'records'], $manage);
        $router->post('/records/status/{id}', [controllers\BookingController::class, 'recordStatus'], $manage);
        $router->get('/records/delete/{id}', [controllers\BookingController::class, 'recordDelete'], $manage);

        // 公开提交页（与旧版一致：无需登录，仅必填校验）
        $router->get('/submit', [controllers\BookingController::class, 'submitForm']);
        $router->post('/submit', [controllers\BookingController::class, 'submit']);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：booking_form_fields / booking_records 由 sql/schema-clean.sql 建立
    }
}
