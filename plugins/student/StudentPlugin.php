<?php
declare(strict_types=1);

namespace Plugin\student;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;

/**
 * 学员管理插件（第一个真实业务插件）。
 * 依赖的 users / course_records 等表来自旧库，不新建表。
 */
final class StudentPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'student';
    }

    public function register(Router $router): void
    {
        $guard = [Auth::requireRole(2, 3), FeatureGate::middleware('student.manage')];
        $adminOnly = [Auth::requireRole(3), FeatureGate::middleware('student.manage')];
        $finance = [Auth::requireRole(3), FeatureGate::middleware('student.finance')];
        $csrf = Csrf::middleware();

        $router->get('/', [controllers\StudentController::class, 'index'], $guard);
        $router->get('/create', [controllers\StudentController::class, 'create'], $guard);
        $router->post('/create', [controllers\StudentController::class, 'store'], [...$guard, $csrf]);
        $router->get('/edit/{id}', [controllers\StudentController::class, 'edit'], $guard);
        $router->post('/edit/{id}', [controllers\StudentController::class, 'update'], [...$guard, $csrf]);
        $router->get('/delete/{id}', [controllers\StudentController::class, 'delete'], [...$guard, Csrf::getMiddleware()]);

        // P11b 学员管理扩展（B 域 14 action；详情页用 /detail/{id} 避开与既有路由的通配冲突）
        $router->get('/detail/{id}', [controllers\StudentController::class, 'detail'], $guard);
        // 久未上课查询（流失预警）：有报名关系的学员按最近一次消课排序
        $router->get('/idle', [controllers\StudentController::class, 'idle'], $guard);
        $router->get('/trash', [controllers\StudentController::class, 'trash'], $guard);
        $router->post('/trash/empty', [controllers\StudentController::class, 'trashEmpty'], [...$guard, $csrf]);
        $router->post('/restore/{id}', [controllers\StudentController::class, 'restore'], [...$guard, $csrf]);
        $router->post('/destroy/{id}', [controllers\StudentController::class, 'destroy'], [...$adminOnly, $csrf]);
        // 批量软删（旧 student_list batch_delete；仅管理员，与旧版 isAdmin() 包裹一致）
        $router->post('/batch-delete', [controllers\StudentController::class, 'batchDelete'], [...$adminOnly, $csrf]);

        $router->get('/select-course', [controllers\StudentHoursController::class, 'selectCourse'], $adminOnly);
        $router->post('/select-course', [controllers\StudentHoursController::class, 'selectCourse'], [...$adminOnly, $csrf]);
        $router->get('/gift-hours', [controllers\StudentHoursController::class, 'giftHours'], $finance);
        $router->post('/gift-hours', [controllers\StudentHoursController::class, 'giftHours'], [...$finance, $csrf]);
        $router->get('/refund', [controllers\StudentHoursController::class, 'refund'], $finance);
        $router->post('/refund', [controllers\StudentHoursController::class, 'refund'], [...$finance, $csrf]);
        $router->get('/send-reminder', [controllers\StudentHoursController::class, 'sendReminder'], $guard);
        $router->post('/send-reminder', [controllers\StudentHoursController::class, 'sendReminder'], [...$guard, $csrf]);

        $router->get('/edit-schedule', [controllers\StudentScheduleController::class, 'editSchedule'], $guard);
        $router->post('/edit-schedule', [controllers\StudentScheduleController::class, 'editSchedule'], [...$guard, $csrf]);
        $router->get('/course-time', [controllers\StudentScheduleController::class, 'courseTime'], $guard);
        $router->post('/course-time', [controllers\StudentScheduleController::class, 'courseTime'], [...$guard, $csrf]);
        $router->get('/set-validity', [controllers\StudentScheduleController::class, 'setValidity'], $adminOnly);
        $router->post('/set-validity', [controllers\StudentScheduleController::class, 'setValidity'], [...$adminOnly, $csrf]);
        $router->get('/assign-teachers', [controllers\StudentScheduleController::class, 'assignTeachers'], $guard);
        $router->post('/assign-teachers', [controllers\StudentScheduleController::class, 'assignTeachers'], [...$guard, $csrf]);

        $router->get('/wx-bind', [controllers\StudentWxController::class, 'wxBind'], $adminOnly);
        $router->post('/wx-bind', [controllers\StudentWxController::class, 'wxBind'], [...$adminOnly, $csrf]);
        $router->get('/wx-guests', [controllers\StudentWxController::class, 'wxGuests'], $adminOnly);
        $router->post('/wx-guests', [controllers\StudentWxController::class, 'wxGuests'], [...$adminOnly, $csrf]);
    }

    public function menu(): array
    {
        return [];
    }

    /** 复用旧表，无需迁移；保留幂等契约便于以后加索引。 */
    public function install(): void
    {
        // no-op：users / student_courses / course_records 由 sql/schema-clean.sql 建立
    }
}
