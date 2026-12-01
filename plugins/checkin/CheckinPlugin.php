<?php
declare(strict_types=1);

namespace Plugin\checkin;

use App\Auth\Auth;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;

/** 打卡插件：教务端任务管理 + 学生端打卡。 */
final class CheckinPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'checkin';
    }

    public function register(Router $router): void
    {
        $manage = [Auth::requireRole(2, 3), FeatureGate::middleware('checkin.manage')];
        $student = [[Auth::class, 'requireUser'], FeatureGate::middleware('checkin.student')];

        $router->get('/', [controllers\CheckinController::class, 'index'], $manage);
        $router->get('/create', [controllers\CheckinController::class, 'create'], $manage);
        $router->post('/create', [controllers\CheckinController::class, 'store'], $manage);
        $router->get('/edit/{id}', [controllers\CheckinController::class, 'edit'], $manage);
        $router->post('/edit/{id}', [controllers\CheckinController::class, 'update'], $manage);
        $router->get('/delete/{id}', [controllers\CheckinController::class, 'delete'], $manage);
        $router->get('/end/{id}', [controllers\CheckinController::class, 'endTask'], $manage);
        $router->get('/records/{id}', [controllers\CheckinController::class, 'records'], $manage);
        $router->get('/review/{id}', [controllers\CheckinController::class, 'reviewForm'], $manage);
        $router->post('/review/{id}', [controllers\CheckinController::class, 'review'], $manage);

        $router->get('/mine', [controllers\CheckinController::class, 'mine'], $student);
        $router->get('/checkin/{id}', [controllers\CheckinController::class, 'checkinForm'], $student);
        $router->post('/checkin/{id}', [controllers\CheckinController::class, 'checkin'], $student);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：checkin_tasks / checkin_records 由 sql/schema-clean.sql 建立
    }
}
