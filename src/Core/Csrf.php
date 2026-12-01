<?php
declare(strict_types=1);

namespace App\Core;

use App\Auth\Session;
use App\Core\Request;
use App\Core\Response;

/**
 * CSRF 防护（语义与旧 modules/security.php 一致：session 内随机 token，
 * 表单隐藏字段 / X-CSRF-Token 头提交，hash_equals 比对）。
 *
 * 说明：Session::start() 只读加载了旧 security.php，其全局 csrf* 函数仍可用；
 * 此类是框架内的等价实现（旧文件未来移除时不受影响），token 存同键 $_SESSION['_csrf']。
 */
final class Csrf
{
    public static function token(): string
    {
        $t = Session::get('_csrf');
        if (!is_string($t) || $t === '') {
            $t = bin2hex(random_bytes(32));
            Session::set('_csrf', $t);
        }
        return $t;
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    public static function verify(?string $token = null): bool
    {
        $token ??= (string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_GET['_csrf'] ?? '');
        $session = (string)Session::get('_csrf', '');
        return $session !== '' && $token !== '' && hash_equals($session, $token);
    }

    /** 登录成功后轮换 token（防会话固定，与旧 regenerateSessionAfterLogin 一致） */
    public static function rotate(): void
    {
        Session::set('_csrf', bin2hex(random_bytes(32)));
    }

    /** 路由中间件：POST 请求校验 token，失败 403 */
    public static function middleware(): callable
    {
        return function (Request $req): void {
            if ($req->method === 'POST' && !self::verify()) {
                Response::html('安全校验失败，请返回刷新页面后重试。', 403);
            }
        };
    }
}
