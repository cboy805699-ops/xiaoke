<?php
declare(strict_types=1);

namespace Plugin\course;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;

/** 课程管理插件：与学员插件完全独立，可单独停用。 */
final class CoursePlugin implements PluginInterface
{
    public function name(): string
    {
        return 'course';
    }

    public function register(Router $router): void
    {
        $listGuard = [Auth::requireRole(2, 3), FeatureGate::middleware('course.manage')];
        $editGuard = [Auth::requireRole(3), FeatureGate::middleware('course.manage')];

        $router->get('/', [controllers\CourseController::class, 'index'], $listGuard);
        $router->get('/create', [controllers\CourseController::class, 'create'], $editGuard);
        $router->post('/create', [controllers\CourseController::class, 'store'], $editGuard);
        $router->get('/edit/{id}', [controllers\CourseController::class, 'edit'], $editGuard);
        $router->post('/edit/{id}', [controllers\CourseController::class, 'update'], $editGuard);
        $router->get('/delete/{id}', [controllers\CourseController::class, 'delete'], [...$editGuard, Csrf::getMiddleware()]);

        // ---- P10b 学生端课程域（迁移自旧 pages/ 学生页） ----
        $student = [static function (\App\Core\Request $req): void { Auth::requireUser($req); }];
        $studentRole = [Auth::requireRole(1)];
        $portal = controllers\CoursePortalController::class;
        $router->get('/mine', [$portal, 'myCourses'], $student);
        $router->get('/mine/{id}', [$portal, 'myCourseDetail'], $student);
        $router->get('/list', [$portal, 'courseList'], $student);
        $router->post('/list', [$portal, 'courseList'], [...$student, Csrf::middleware()]);
        $router->get('/time/select', [$portal, 'selectTime'], $studentRole);
        $router->any('/time/edit/{id}', [$portal, 'editTime'], [...$studentRole, Csrf::middleware()]);

        // ---- P11c 消课 / 充值 / 课时备份（迁移自旧 pages/ 管理页） ----
        $recordGuard = [Auth::requireRole(2, 3), FeatureGate::middleware('course.manage')];
        $rechargeGuard = [Auth::requireRole(3), FeatureGate::middleware('course.manage')];
        $record = controllers\CourseRecordController::class;
        // 消课记录：管理/老师视角（学生视角走 my-records，决策 C1）
        $router->get('/records', [$record, 'records'], $recordGuard);
        $router->post('/records', [$record, 'records'], [...$recordGuard, Csrf::middleware()]);
        $router->get('/my-records', [$record, 'myRecords'], $student);
        $router->get('/record-add', [$record, 'recordAdd'], $recordGuard);
        $router->post('/record-add', [$record, 'recordAdd'], [...$recordGuard, Csrf::middleware()]);
        $router->get('/recharge', [$record, 'recharge'], $rechargeGuard);
        $router->post('/recharge', [$record, 'recharge'], [...$rechargeGuard, Csrf::middleware()]);
        // 课时备份：无 FeatureGate（决策 C4）；签名导出允许无会话访问，
        // 故此处不挂 requireRole，权限/签名校验全部在 hourBackup() 内部完成（旧 hb_sig_deny 口径）。
        $router->get('/hour-backup', [$record, 'hourBackup']);

        // ---- P11c 上课时间管理（迁移自旧 pages/class_time_list.php） ----
        $schedule = controllers\CourseScheduleController::class;
        $router->get('/class-times', [$schedule, 'index'], $rechargeGuard);
        $router->post('/class-times', [$schedule, 'index'], [...$rechargeGuard, Csrf::middleware()]);

        // ---- P11c 续费包管理（迁移自旧 pages/renewal_package_edit.php / _delete.php） ----
        $router->get('/renewal/edit', [controllers\CourseController::class, 'renewalEdit'], $editGuard);
        $router->post('/renewal/edit', [controllers\CourseController::class, 'renewalEdit'], $editGuard);
        $router->get('/renewal/edit/{id}', [controllers\CourseController::class, 'renewalEdit'], $editGuard);
        $router->post('/renewal/edit/{id}', [controllers\CourseController::class, 'renewalEdit'], $editGuard);
        $router->post('/renewal/delete/{id}', [controllers\CourseController::class, 'renewalDelete'], [...$editGuard, Csrf::middleware()]);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：courses / student_courses 由 sql/schema-clean.sql 建立
    }
}
