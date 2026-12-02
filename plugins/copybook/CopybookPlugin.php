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
        // 学生端页面：与 P10b/P10d 学生域一致，路由只挂登录守卫；
        // copybook.system 功能码由门户菜单/入口层（PortalPlugin::ACTION_FEATURES）表达，
        // 避免基础版租户在 web-view 内被 403 挡住（旧版 feature_denied 语义）。
        $viewer = [[Auth::class, 'requireUser']];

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

        // ---- P10e 学生端字帖预览/下载（旧 copybook_print_list / view / preview / download）----
        $stu = controllers\CopybookStudentController::class;
        $router->get('/print', [$stu, 'printList'], $viewer);
        $router->get('/preview/{id}', [$stu, 'previewH5'], $viewer);
        $router->get('/view/{id}', [$stu, 'view'], $viewer);
        // 下载：票据（小程序 filedl）或登录会话由控制器内判定，路由不挂守卫
        $router->get('/download/{id}', [$stu, 'download']);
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
