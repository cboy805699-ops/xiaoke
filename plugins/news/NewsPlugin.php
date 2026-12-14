<?php
declare(strict_types=1);

namespace Plugin\news;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\PluginInterface;
use App\Core\Router;

/**
 * 新闻插件：教务端发布管理 + 学生端浏览。
 *
 * 与旧版一致，新闻属于全套餐基础功能：features 表无 news.manage 码，
 * 因此不挂 FeatureGate，仅用角色守卫（旧页面也只有 requireRole([ROLE_ADMIN])）。
 */
final class NewsPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'news';
    }

    public function register(Router $router): void
    {
        $manage = [Auth::requireRole(3)];

        $router->get('/', [controllers\NewsController::class, 'index'], $manage);
        $router->get('/create', [controllers\NewsController::class, 'create'], $manage);
        $router->post('/create', [controllers\NewsController::class, 'store'], $manage);
        $router->get('/edit/{id}', [controllers\NewsController::class, 'edit'], $manage);
        $router->post('/edit/{id}', [controllers\NewsController::class, 'update'], $manage);
        $router->get('/delete/{id}', [controllers\NewsController::class, 'delete'], [...$manage, Csrf::getMiddleware()]);
        $router->get('/toggle_top/{id}', [controllers\NewsController::class, 'toggleTop'], $manage);

        // 评论/互动 AJAX（P11e）：公开端点，POST 受 CSRF；旧站无功能码（登录分支在契约内）
        $router->get('/comment-ajax', [controllers\NewsController::class, 'commentAjax'], [Csrf::middleware()]);
        $router->post('/comment-ajax', [controllers\NewsController::class, 'commentAjax'], [Csrf::middleware()]);

        // 学生端浏览为公开访问（旧 news_list_public.php / news_detail.php 均无登录守卫）
        $router->get('/portal', [controllers\NewsController::class, 'portal']);
        $router->get('/view/{id}', [controllers\NewsController::class, 'view']);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：news / news_comments / news_reactions / news_comment_reactions 由 sql/schema-clean.sql 建立
    }
}
