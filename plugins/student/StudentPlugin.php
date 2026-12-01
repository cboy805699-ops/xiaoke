<?php
declare(strict_types=1);

namespace Plugin\student;

use App\Auth\Auth;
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

        $router->get('/', [controllers\StudentController::class, 'index'], $guard);
        $router->get('/create', [controllers\StudentController::class, 'create'], $guard);
        $router->post('/create', [controllers\StudentController::class, 'store'], $guard);
        $router->get('/edit/{id}', [controllers\StudentController::class, 'edit'], $guard);
        $router->post('/edit/{id}', [controllers\StudentController::class, 'update'], $guard);
        $router->get('/delete/{id}', [controllers\StudentController::class, 'delete'], $guard);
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
