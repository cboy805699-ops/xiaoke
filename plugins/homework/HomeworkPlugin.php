<?php
declare(strict_types=1);

namespace Plugin\homework;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\PluginInterface;
use App\Core\Request;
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
        $router->get('/delete/{id}', [controllers\HomeworkController::class, 'delete'], [...$manage, Csrf::getMiddleware()]);

        $router->get('/mine', [controllers\HomeworkController::class, 'mine'], $student);
        $router->get('/submit', [controllers\HomeworkController::class, 'submitForm'], $student);
        $router->post('/submit', [controllers\HomeworkController::class, 'submit'], [...$student, Csrf::middleware()]);

        // ---- P10e 作业对话/修改（旧 homework_chat.php / homework_edit.php）----
        // 对话页双端共用：路由只挂登录守卫，学生/教师归属在控制器内判定（功能码由 ACTION_FEATURES 表达）
        $chat = [static function (Request $req): void { Auth::requireUser($req); }];
        $chatCtrl = controllers\HomeworkChatController::class;
        $router->get('/chat/{id}', [$chatCtrl, 'chat'], $chat);
        $router->post('/chat/{id}', [$chatCtrl, 'chat'], [...$chat, Csrf::middleware()]);
        $router->get('/edit/{id}', [$chatCtrl, 'edit'], $student);
        $router->post('/edit/{id}', [$chatCtrl, 'edit'], [...$student, Csrf::middleware()]);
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
