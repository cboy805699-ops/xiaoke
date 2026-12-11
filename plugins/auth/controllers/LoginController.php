<?php
declare(strict_types=1);

namespace Plugin\auth\controllers;

use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;

/**
 * 登录/登出（迁移自旧 pages/login.php + pages/logout.php，去微信登录版）：
 *  - 表单字段 username/password/_csrf 与旧版一致；
 *  - users 登录失败且消息为「用户不存在或已被禁用」时回落 promoters（仅 password_verify）；
 *  - CSRF 失败按旧 security.php 语义 302 ?csrf_err=1 回登录页；
 *  - 登录成功：机构用户跳旧站门户首页（home 未迁移前），推广员跳新框架推广人中心。
 */
final class LoginController
{
    public function form(Request $req): never
    {
        // 租户上下文：URL tenant 参数 → session → 默认租户（旧版登录 URL 恒带租户参数的等价处理）
        $slug = trim((string)$req->query('tenant', ''));
        if ($slug === '') {
            $slug = (string)Session::get('tenant_slug', '');
        }
        if ($slug === '' && TenantResolver::id() === 0) {
            $slug = (string)(SAAS_DEFAULT_TENANT_SLUG ?? '');
        }
        if ($slug !== '' && TenantResolver::id() === 0) {
            TenantResolver::activateTenant($slug); // slug 无效时返回 false，回落无租户过滤（同旧单租户兼容模式）
        }
        $formAction = TenantResolver::url('auth/login', $slug !== '' ? ['tenant' => $slug] : []);

        $error = '';
        $username = '';

        if ($req->method === 'POST') {
            if (!Csrf::verify()) {
                // 旧 security.php L102-119：登录类 action CSRF 失败 302 回登录页并提示
                Response::redirect($formAction . (str_contains($formAction, '?') ? '&' : '?') . 'csrf_err=1');
            }
            $username = trim((string)$req->input('username', ''));
            $password = (string)$req->input('password', '');

            if ($username === '' || $password === '') {
                $error = '请输入用户名和密码';
            } else {
                $result = Auth::login($username, $password);
                if ($result['success']) {
                    // 旧版 redirect('home')；按用户裁定（2026-12-11）管理端首页=portal/admin-home：
                    // 管理员/老师登录落管理宫格，学员落门户首页（会话互通，登录态直接生效）
                    $role = (int)Session::get('role', 0);
                    Response::redirect(TenantResolver::url(
                        in_array($role, [2, 3], true) ? 'portal/admin-home' : 'portal/home'
                    ));
                }
                if ($result['message'] === '用户不存在或已被禁用') {
                    // 回落推广员（旧 pages/login.php L31-45）：仅 password_verify，无 MD5 兼容/升级
                    $where = 'username = ? AND status = 1';
                    $params = [$username];
                    if (TenantResolver::id() > 0) {
                        $where .= ' AND tenant_id = ?';
                        $params[] = TenantResolver::id();
                    }
                    $promoter = Db::first("SELECT * FROM promoters WHERE {$where} LIMIT 1", $params);
                    if ($promoter && password_verify($password, (string)$promoter['password'])) {
                        Auth::promoterLogin($promoter);
                        Response::redirect(TenantResolver::url('referral/promoter/home'));
                    }
                    $error = '用户名或密码错误';
                } else {
                    $error = $result['message'];
                }
            }
        }

        Response::html(view('auth::login', [
            'pageTitle' => '登录',
            'siteName' => self::siteName(), // 旧 loadSiteName：显示当前机构名
            'error' => $error,
            'username' => $username,
            'csrfErr' => trim((string)$req->query('csrf_err', '')) !== '',
            'csrfField' => Csrf::field(),
            'formAction' => $formAction,
            'registerUrl' => '/v2.php?_r=platform/site/register',
        ]));
    }

    /**
     * 旧 loadSiteName（modules/functions.php L11-34）等价：当前租户 system_settings 的 site_name
     * → 无配置回落租户名 → 兜底「销课云」。查询失败静默回落，不影响登录页渲染。
     */
    private static function siteName(): string
    {
        try {
            $tid = TenantResolver::id();
            if ($tid > 0) {
                $row = Db::first(
                    "SELECT setting_value FROM system_settings WHERE setting_key = 'site_name' AND tenant_id = ? LIMIT 1",
                    [$tid]
                );
                $v = trim((string)($row['setting_value'] ?? ''));
                if ($v !== '') {
                    return $v;
                }
            }
        } catch (\Throwable) {
            // 表不存在等异常时按旧版语义回落默认名
        }
        $tenant = TenantResolver::current();
        $name = trim((string)($tenant['name'] ?? ''));
        return $name !== '' ? $name : '销课云';
    }

    /** 登出（旧 pages/logout.php）：仅清普通用户身份，保留推广员登录态（多身份共存） */
    public function logout(): never
    {
        Auth::logout();
        Response::redirect(Auth::loginUrl());
    }
}
