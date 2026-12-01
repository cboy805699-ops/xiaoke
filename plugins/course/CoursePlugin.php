<?php
declare(strict_types=1);

namespace Plugin\course;

use App\Auth\Auth;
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
