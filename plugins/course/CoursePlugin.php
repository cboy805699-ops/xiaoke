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
        $router->get('/delete/{id}', [controllers\CourseController::class, 'delete'], $editGuard);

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
