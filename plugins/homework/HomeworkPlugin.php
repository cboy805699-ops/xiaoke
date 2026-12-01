<?php
declare(strict_types=1);

namespace Plugin\homework;

use App\Auth\Auth;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;

/** 作业插件：教务点评 + 学生每日提交。 */
final class HomeworkPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'homework';
    }

    public function register(Router $router): void
    {
        $manage = [Auth::requireRole(2, 3), FeatureGate::middleware('homework.manage')];
        $student = [[Auth::class, 'requireUser'], FeatureGate::middleware('homework.student')];

        $router->get('/', [controllers\HomeworkController::class, 'index'], $manage);
        $router->get('/review/{id}', [controllers\HomeworkController::class, 'reviewForm'], $manage);
        $router->post('/review/{id}', [controllers\HomeworkController::class, 'review'], $manage);
        $router->get('/delete/{id}', [controllers\HomeworkController::class, 'delete'], $manage);

        $router->get('/mine', [controllers\HomeworkController::class, 'mine'], $student);
        $router->get('/submit', [controllers\HomeworkController::class, 'submitForm'], $student);
        $router->post('/submit', [controllers\HomeworkController::class, 'submit'], $student);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：homework_submissions / homework_reviews 由 sql/schema-clean.sql 建立
    }
}
