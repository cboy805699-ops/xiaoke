<?php
declare(strict_types=1);

namespace Plugin\booking;

use App\Auth\Auth;
use App\Core\Csrf;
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

        // 表单字段管理（POST 全挂 Csrf：旧版 security.php 对全部 POST 强制 token）
        $router->get('/', [controllers\BookingController::class, 'fields'], $manage);
        $router->get('/fields/create', [controllers\BookingController::class, 'fieldCreate'], $manage);
        $router->post('/fields/create', [controllers\BookingController::class, 'fieldStore'], [...$manage, Csrf::middleware()]);
        $router->get('/fields/edit/{id}', [controllers\BookingController::class, 'fieldEdit'], $manage);
        $router->post('/fields/edit/{id}', [controllers\BookingController::class, 'fieldUpdate'], [...$manage, Csrf::middleware()]);
        // 行内启停 / 批量排序 / 删除（旧版均 POST：booking_form_list.php L16-35、L106-110）
        $router->post('/fields/toggle/{id}', [controllers\BookingController::class, 'fieldToggle'], [...$manage, Csrf::middleware()]);
        $router->post('/fields/sort', [controllers\BookingController::class, 'fieldSort'], [...$manage, Csrf::middleware()]);
        $router->post('/fields/delete/{id}', [controllers\BookingController::class, 'fieldDelete'], [...$manage, Csrf::middleware()]);

        // 预约记录跟进
        $router->get('/records', [controllers\BookingController::class, 'records'], $manage);
        $router->post('/records/status/{id}', [controllers\BookingController::class, 'recordStatus'], [...$manage, Csrf::middleware()]);
        // 删除记录：旧版无此功能，R1-D2 裁定保留为「新版增量」（验收单标注）
        $router->post('/records/delete/{id}', [controllers\BookingController::class, 'recordDelete'], [...$manage, Csrf::middleware()]);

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
