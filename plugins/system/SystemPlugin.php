<?php
declare(strict_types=1);

namespace Plugin\system;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;

/**
 * 系统设置与杂项插件（P11f）。
 * 决策 G3：旧站有功能码映射的 action 挂 FeatureGate::middleware(旧码)；
 * 旧站无映射的端点（subscribe_manage×2/upload_file/upload_ticket/campus_switch）
 * 仅角色/登录守卫，与旧站等价。
 */
final class SystemPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'system';
    }

    public function register(Router $router): void
    {
        $admin = [Auth::requireRole(3)];
        $settings = [...$admin, FeatureGate::middleware('system.settings')];
        $teacher = [...$admin, FeatureGate::middleware('teacher.manage')];
        $stats = [...$admin, FeatureGate::middleware('stats.income')];
        $campus = [...$admin, FeatureGate::middleware('campus.manage')];
        $cms = [...$admin, FeatureGate::middleware('cms.news')];
        $login = [static function (\App\Core\Request $req): void { Auth::requireUser($req); }];

        $ctl = controllers\SystemController::class;
        $router->get('/settings', [$ctl, 'settings'], $settings);
        $router->post('/settings', [$ctl, 'settings'], [...$settings, Csrf::middleware()]);
        $router->get('/qr', [$ctl, 'qr'], $settings);

        // DF-006：租户端「上传设置」= 30 行指路存根（旧 pages/upload_settings.php:1-30，
        // 旧页仅 requireRole([ROLE_ADMIN])，真实配置在平台域且已迁移），路由仅管理员守卫。
        $router->get('/upload-settings', [$ctl, 'uploadSettings'], $admin);

        $router->get('/menus', [$ctl, 'menus'], $settings);
        $router->post('/menus', [$ctl, 'menus'], [...$settings, Csrf::middleware()]);

        $router->get('/teachers', [$ctl, 'teachers'], $teacher);
        $router->post('/teachers', [$ctl, 'teachers'], [...$teacher, Csrf::middleware()]);
        $router->get('/teachers/edit', [$ctl, 'teacherEdit'], $teacher);
        $router->post('/teachers/edit', [$ctl, 'teacherEdit'], [...$teacher, Csrf::middleware()]);
        $router->get('/teachers/edit/{id}', [$ctl, 'teacherEdit'], $teacher);
        $router->post('/teachers/edit/{id}', [$ctl, 'teacherEdit'], [...$teacher, Csrf::middleware()]);

        // 学科类别字典（2026-12-16 新功能：多类别机构——书法/美术/音乐等；老师与课程各挂单选类别）
        $router->get('/categories', [$ctl, 'categories'], $settings);
        $router->post('/categories', [$ctl, 'categories'], [...$settings, Csrf::middleware()]);
        $router->get('/categories/edit', [$ctl, 'categoryEdit'], $settings);
        $router->post('/categories/edit', [$ctl, 'categoryEdit'], [...$settings, Csrf::middleware()]);
        $router->get('/categories/edit/{id}', [$ctl, 'categoryEdit'], $settings);
        $router->post('/categories/edit/{id}', [$ctl, 'categoryEdit'], [...$settings, Csrf::middleware()]);

        $router->get('/income', [$ctl, 'income'], $stats);

        // 经营概览（2026-12-16 运营报表 P0-1）：管理员可见（不做功能码门槛，所有套餐都需要经营盘）
        $router->get('/dashboard', [$ctl, 'dashboard'], $admin);

        // 运营报表 P1（2026-12-17）：老师课耗人效 + 招生漏斗（同 dashboard 不设功能码门槛）
        $router->get('/teacher-efficiency', [$ctl, 'teacherEfficiency'], $admin);
        $router->post('/teacher-efficiency', [$ctl, 'teacherEfficiency'], [...$admin, Csrf::middleware()]);
        $router->get('/lead-funnel', [$ctl, 'leadFunnel'], $admin);
        $router->post('/lead-funnel', [$ctl, 'leadFunnel'], [...$admin, Csrf::middleware()]);

        $router->get('/subscribe', [$ctl, 'subscribe'], $admin);
        $router->post('/subscribe', [$ctl, 'subscribe'], [...$admin, Csrf::middleware()]);
        $router->post('/subscribe/batch', [$ctl, 'subscribeBatch'], [...$admin, Csrf::middleware()]);

        $router->get('/campus', [$ctl, 'campus'], $campus);
        $router->get('/campus/edit', [$ctl, 'campusEdit'], $campus);
        $router->post('/campus/edit', [$ctl, 'campusEdit'], [...$campus, Csrf::middleware()]);
        $router->get('/campus/edit/{id}', [$ctl, 'campusEdit'], $campus);
        $router->post('/campus/edit/{id}', [$ctl, 'campusEdit'], [...$campus, Csrf::middleware()]);
        $router->get('/campus/switch', [$ctl, 'campusSwitch'], $admin);

        // 统一上传端点：kindeditor 挂 cms.news（旧功能码），file/ticket 仅登录（旧无映射）
        $upload = controllers\UploadController::class;
        $router->post('/upload/kindeditor', [$upload, 'kindeditor'], [...$cms, Csrf::middleware()]);
        $router->post('/upload/file', [$upload, 'file'], [...$login, Csrf::middleware()]);
        $router->post('/upload/ticket', [$upload, 'ticket'], [...$login, Csrf::middleware()]);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // system_settings / menus / tenant_campuses / mp_* 均为既有表（schema-clean.sql）
    }
}
