<?php
declare(strict_types=1);

namespace Plugin\checkin;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;

/** 打卡插件：教务端任务管理 + 学生端打卡 + P11d 对账侧。 */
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
        $ctl = controllers\CheckinController::class;

        // ---- 原有主链（P4）----
        $router->get('/', [$ctl, 'index'], $manage);
        $router->get('/create', [$ctl, 'create'], $manage);
        $router->post('/create', [$ctl, 'store'], [...$manage, Csrf::middleware()]);
        $router->get('/edit/{id}', [$ctl, 'edit'], $manage);
        $router->post('/edit/{id}', [$ctl, 'update'], [...$manage, Csrf::middleware()]);
        $router->get('/delete/{id}', [$ctl, 'delete'], [...$manage, Csrf::getMiddleware()]);
        $router->get('/end/{id}', [$ctl, 'endTask'], $manage);
        // DF-007：补卡开关切换（旧 checkin_task_list POST toggle_makeup）
        $router->post('/toggle-makeup/{id}', [$ctl, 'toggleMakeup'], [...$manage, Csrf::middleware()]);
        $router->get('/records/{id}', [$ctl, 'records'], $manage);
        $router->get('/review/{id}', [$ctl, 'reviewForm'], $manage);
        $router->post('/review/{id}', [$ctl, 'review'], [...$manage, Csrf::middleware()]);
        $router->get('/mine', [$ctl, 'mine'], $student);
        $router->get('/checkin/{id}', [$ctl, 'checkinForm'], $student);
        $router->post('/checkin/{id}', [$ctl, 'checkin'], [...$student, Csrf::middleware()]);

        // ---- P11d 补缺（D1 对账 / D4 多图补卡）----
        $router->get('/student-records/{id}', [$ctl, 'studentRecords'], $manage);
        $router->post('/student-records/{id}', [$ctl, 'studentRecords'], [...$manage, Csrf::middleware()]);
        $router->get('/task-student', [$ctl, 'taskStudent'], $student);
        $router->get('/detail/{id}', [$ctl, 'detail'], $manage);
        $router->post('/notify-unchecked/{id}', [$ctl, 'notifyUnchecked'], [...$manage, Csrf::middleware()]);
        $router->get('/record-edit/{id}', [$ctl, 'recordEditForm'], $student);
        $router->post('/record-edit/{id}', [$ctl, 'recordEdit'], [...$student, Csrf::middleware()]);
        $router->post('/record-delete/{id}', [$ctl, 'recordDelete'], [...$student, Csrf::middleware()]);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：checkin_tasks/checkin_records 由 sql/schema-clean.sql 建立
    }
}
