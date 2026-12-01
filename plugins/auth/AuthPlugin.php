<?php
declare(strict_types=1);

namespace Plugin\auth;

use App\Core\PluginInterface;
use App\Core\Router;

/**
 * 登录插件（P9，执行 REFACTOR-PLAN 第七章既定决策：登录界面去掉微信登录）：
 *   - /auth/login：机构用户账号密码登录（users 表，MD5 兼容自动升级），
 *     查无此人时回落推广员登录（promoters 表，与旧 pages/login.php 一致）；
 *   - /auth/logout：仅清普通用户身份（多身份共存，与旧 logout() 一致）。
 *
 * 决策执行范围：新登录页只保留账号密码方式；mp_wx_*、微信绑定审核/访客管理
 * 等旧站微信功能不迁移（随旧站退役消失）；/mp/bridge/login（web-view 票据换会话）
 * 保留——已发版小程序的字帖/录音/订阅 web-view 依赖它建立 H5 会话，属会话桥接
 * 而非微信登录，待小程序 web-view 页面原生化时一并下线。
 */
class AuthPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'auth';
    }

    public function register(Router $router): void
    {
        // 登录：不挂 Auth 守卫；CSRF 在控制器内按旧版语义处理（失败 302 ?csrf_err=1）
        $router->get('/login', [controllers\LoginController::class, 'form']);
        $router->post('/login', [controllers\LoginController::class, 'form']);
        $router->get('/logout', [controllers\LoginController::class, 'logout']);
    }

    public function menu(): array
    {
        return []; // 登录页不进任何导航
    }

    public function install(): void
    {
        // users / promoters / sessions 均为既有表，无建表动作
    }
}
