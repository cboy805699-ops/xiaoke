<?php
declare(strict_types=1);

namespace App\Auth;

use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Tenant\TenantResolver;

/**
 * 鉴权守卫：支持三类身份（机构用户、推广人、平台超管），
 * 可直接作为 Router 中间件使用。
 */
class Auth
{
    /** 当前机构用户（含角色），未登录返回 null */
    public static function user(): ?array
    {
        $id = Session::get('user_id');
        if (!$id) {
            return null;
        }
        return [
            'id'        => (int)$id,
            'username'  => Session::get('username'),
            'real_name' => Session::get('real_name'),
            'role'      => Session::get('role'),
            'avatar'    => Session::get('avatar'),
            'tenant_id' => (int)Session::get('tenant_id', 0),
            'type'      => 'user',
        ];
    }

    public static function promoter(): ?array
    {
        $id = Session::get('promoter_id');
        return $id ? ['id' => (int)$id, 'username' => Session::get('promoter_username'), 'type' => 'promoter'] : null;
    }

    public static function platformAdmin(): ?array
    {
        $id = Session::get('platform_admin_id');
        return $id ? ['id' => (int)$id, 'name' => Session::get('platform_admin_name'), 'type' => 'platform'] : null;
    }

    public static function isUserLoggedIn(): bool
    {
        return (bool)Session::get('user_id');
    }

    public static function isLoggedIn(): bool
    {
        return self::isUserLoggedIn() || (bool)Session::get('promoter_id');
    }

    public static function hasRole(int|string $role): bool
    {
        return (string)Session::get('role') === (string)$role;
    }

    public static function isAdmin(): bool
    {
        return self::hasRole(defined('ROLE_ADMIN') ? ROLE_ADMIN : 3);
    }

    /** 中间件：要求机构用户已登录；租户不匹配时清会话并要求重新登录 */
    public static function requireUser(Request $req): void
    {
        if (!self::isUserLoggedIn()) {
            Response::redirect(TenantResolver::legacyUrl('login'));
        }
        $sessionTenant = (int)Session::get('tenant_id', 0);
        $currentTenant = TenantResolver::id();
        if ($sessionTenant > 0 && $currentTenant > 0 && $sessionTenant !== $currentTenant) {
            self::clearUser();
            Response::redirect(TenantResolver::legacyUrl('login'));
        }
    }

    /** 中间件：要求指定角色（传常量值，如 ROLE_TEACHER） */
    public static function requireRole(int ...$roles): callable
    {
        return function (Request $req) use ($roles): void {
            self::requireUser($req);
            $role = (int)Session::get('role', 0);
            if (!in_array($role, $roles, true)) {
                Response::html('<h1>无权访问</h1><p>您没有权限访问此页面。</p>', 403);
            }
        };
    }

    /** 中间件：要求平台超管 */
    public static function requirePlatformAdmin(Request $req): void
    {
        if (!self::platformAdmin()) {
            Response::redirect('/v2.php?_r=platform/login');
        }
    }

    /**
     * 平台超管登录（旧 platformAdminLogin，modules/saas/bootstrap.php:42）：
     * platform_admins 表 + status=1 + password_verify，成功后重置会话 id 并轮换 CSRF。
     * @return array{success:bool,message:string}
     */
    public static function platformAdminLogin(string $username, string $password): array
    {
        try {
            $admin = Db::first('SELECT * FROM platform_admins WHERE username = ? AND status = 1 LIMIT 1', [$username]);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '平台尚未初始化，请先运行安装脚本'];
        }
        if (!$admin || !password_verify($password, (string)$admin['password'])) {
            return ['success' => false, 'message' => '账号或密码错误'];
        }
        Session::regenerate();
        Session::set('platform_admin_id', (int)$admin['id']);
        Session::set('platform_admin_name', (string)($admin['real_name'] ?: $admin['username']));
        Csrf::rotate();
        return ['success' => true, 'message' => '登录成功'];
    }

    /** 平台超管登出（旧 platformAdminLogout：仅清平台键，不影响同会话的机构用户登录） */
    public static function clearPlatformAdmin(): void
    {
        Session::forget('platform_admin_id', 'platform_admin_name');
        Csrf::rotate();
    }

    /** 中间件：机构用户或推广人任一 */
    public static function requireAny(Request $req): void
    {
        if (!self::isLoggedIn()) {
            Response::redirect(TenantResolver::legacyUrl('login'));
        }
    }

    /**
     * 用户名密码登录：与旧版行为一致（password_hash 优先，兼容旧 MD5 并自动升级）。
     * @return array{success:bool,message:string,user:?array}
     */
    public static function login(string $username, string $password): array
    {
        $where = 'username = ? AND status = 1';
        $params = [$username];
        $tenantId = TenantResolver::id();
        if ($tenantId > 0) {
            $where .= ' AND tenant_id = ?';
            $params[] = $tenantId;
        }
        $user = Db::first("SELECT * FROM users WHERE {$where} LIMIT 1", $params);
        if (!$user) {
            return ['success' => false, 'message' => '用户不存在或已被禁用', 'user' => null];
        }

        $valid = password_verify($password, (string)$user['password']);
        $rehash = false;
        if (!$valid && preg_match('/^[a-f0-9]{32}$/i', (string)$user['password']) && $user['password'] === md5($password)) {
            $valid = true;
            $rehash = true;
        }
        if (!$valid) {
            return ['success' => false, 'message' => '密码错误', 'user' => null];
        }

        self::clearPromoter();
        Session::regenerate();
        Session::set('user_id', $user['id']);
        Session::set('username', $user['username']);
        Session::set('real_name', $user['real_name']);
        Session::set('role', $user['role']);
        Session::set('avatar', $user['avatar']);
        if ($tenantId > 0) {
            Session::set('tenant_id', $tenantId);
            Session::set('tenant_slug', TenantResolver::slug());
        }
        if ($rehash) {
            try {
                Db::update('users', ['password' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [(int)$user['id']]);
            } catch (\Throwable $e) {
                // 升级失败不影响登录
            }
        }
        return ['success' => true, 'message' => '登录成功', 'user' => $user];
    }

    public static function clearUser(): void
    {
        Session::forget('user_id', 'username', 'real_name', 'role', 'avatar', 'tenant_id', 'campus_id');
    }

    public static function clearPromoter(): void
    {
        Session::forget('promoter_id', 'promoter_username', 'promoter_name', 'promoter_avatar');
    }

    public static function logout(): void
    {
        self::clearUser();
    }
}
