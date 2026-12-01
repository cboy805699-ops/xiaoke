<?php
declare(strict_types=1);

namespace Plugin\copybook;

use App\Auth\Auth;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;

/** 字帖插件：教务管理字帖与字库，学生查看启用字帖。 */
final class CopybookPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'copybook';
    }

    public function register(Router $router): void
    {
        $gate = FeatureGate::middleware('copybook.system');
        $manage = [Auth::requireRole(3), $gate];
        $viewer = [[Auth::class, 'requireUser'], $gate];

        $router->get('/', [controllers\CopybookController::class, 'index'], $manage);
        $router->get('/create', [controllers\CopybookController::class, 'create'], $manage);
        $router->post('/create', [controllers\CopybookController::class, 'store'], $manage);
        $router->get('/edit/{id}', [controllers\CopybookController::class, 'edit'], $manage);
        $router->post('/edit/{id}', [controllers\CopybookController::class, 'update'], $manage);
        $router->get('/delete/{id}', [controllers\CopybookController::class, 'delete'], $manage);
        $router->get('/toggle/{id}', [controllers\CopybookController::class, 'toggle'], $manage);
        $router->get('/categories', [controllers\CopybookController::class, 'categories'], $manage);
        $router->post('/categories/add', [controllers\CopybookController::class, 'addChar'], $manage);
        $router->get('/categories/delete/{id}', [controllers\CopybookController::class, 'deleteChar'], $manage);

        $router->get('/print', [controllers\CopybookController::class, 'printList'], $viewer);
        $router->get('/preview/{id}', [controllers\CopybookController::class, 'preview'], $viewer);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：copybooks / copybook_categories / copybook_char_library 由 sql/schema-clean.sql 建立
    }
}
