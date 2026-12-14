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

    /**
     * 路由中间件：GET 破坏性操作（删除类）校验 token，失败 403。
     * 2026-12-14 PM 裁定白2：旧 modules/security.php:158 csrfGetActions 明确含
     * course_delete / student_delete 等 GET 删除，新版对全部 GET /delete/{id} 路由
     * 统一挂此中间件；token 由视图经 TenantResolver::url params 以 _csrf 查询参数携带。
     */
    public static function getMiddleware(): callable
    {
        return function (Request $req): void {
            if ($req->method === 'GET' && !self::verify()) {
                Response::html('安全校验失败，请返回刷新页面后重试。', 403);
            }
        };
    }

    /**
     * 全局 POST 豁免清单（对照旧 security.php:148 skipPost，原样移植）：
     *   saas_pay_notify_wechat/alipay → 支付回调（第三方服务器调用，无会话 token）
     *   mp_record_upload / mp_subscribe_report / mp_copybook_upload → 小程序原生页
     *   回传（一次性票据鉴权，非表单场景）。mp_ticket_login / mp_tenant_info 为 GET，不在 POST 范围。
     */
    public const POST_EXEMPT = [
        '/platform/site/pay-notify/wechat',
        '/platform/site/pay-notify/alipay',
        '/mp/homework/record-upload',
        '/mp/subscribe/report',
        '/mp/copybook/upload',
    ];

    /**
     * 全局中间件：所有 POST 一律校验 token（豁免见 POST_EXEMPT），失败 403。
     * 2026-12-14 PM 裁定白1：挂 App::boot（旧版 index.php 对每个 POST action 都走
     * csrfProtectCurrentRequest，新版此前只有路由级 $csrf，存在漏挂表单）。
     * 已挂路由级 $csrf 的路由会被重复校验一次，语义不变。
     */
    public static function globalMiddleware(): callable
    {
        return function (Request $req): void {
            if ($req->method !== 'POST' || in_array($req->path, self::POST_EXEMPT, true)) {
                return;
            }
            if (!self::verify()) {
                Response::html('安全校验失败，请返回刷新页面后重试。', 403);
            }
        };
    }
}
