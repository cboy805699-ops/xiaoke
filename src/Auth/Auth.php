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

    /** 中间件：要求机构用户已登录；租户不匹配时清会话并要求重新登录（跳新登录页 auth/login） */
    public static function requireUser(Request $req): void
    {
        if (!self::isUserLoggedIn()) {
            Response::redirect(self::loginUrl());
        }
        $sessionTenant = (int)Session::get('tenant_id', 0);
        $currentTenant = TenantResolver::id();
        if ($sessionTenant > 0 && $currentTenant > 0 && $sessionTenant !== $currentTenant) {
            self::clearUser();
            Response::redirect(self::loginUrl());
        }
    }

    /** 中间件：要求指定角色（传常量值，如 ROLE_TEACHER） */
    public static function requireRole(int ...$roles): callable
    {
        return function (Request $req) use ($roles): void {
            self::requireUser($req);
            $role = (int)Session::get('role', 0);
            if (!in_array($role, $roles, true)) {
                Response::forbidden('当前账号角色无权访问该页面');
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
            Response::redirect(self::loginUrl());
        }
    }

    /** 新登录页地址（auth 插件；带 tenant 参数保证登录时按租户过滤） */
    public static function loginUrl(): string
    {
        $slug = TenantResolver::slug();
        return TenantResolver::url('auth/login', $slug !== '' ? ['tenant' => $slug] : []);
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
        // 校区会话初始化（阶段1 多校区隔离收紧 / 2026-12-17）：
        // 登录后无条件按账号绑定校区重置会话校区——总校长(0)=看全部，分校校长=锁定本校。
        // 旧逻辑「session 已有 campus_id 则不重置」会让上次手动切换的校区残留到下次登录，
        // 造成分校校长重新登录后仍看全部校区的越权入口（Session::regenerate 只换 ID 不清值）。
        // 行为变更：切换校区只在本次会话有效，重新登录一律回到账号绑定校区。
        $boundCampus = max(0, (int)($user['campus_id'] ?? 0));
        $isAdmin = (int)$user['role'] === (defined('ROLE_ADMIN') ? ROLE_ADMIN : 3);
        if ($isAdmin && $boundCampus > 0) {
            // 绑定总校的管理员视同总校长（看全部）；只有绑定分校才锁定该校
            try {
                $bound = Db::first(
                    'SELECT is_head FROM tenant_campuses WHERE id = ? AND tenant_id = ? LIMIT 1',
                    [$boundCampus, $tenantId]
                );
                if ($bound !== null && (int)($bound['is_head'] ?? 0) === 1) {
                    $boundCampus = 0;
                }
            } catch (\Throwable $e) {
                // 校区表不可用时不阻断登录，保留绑定值
            }
        }
        Session::set('campus_id', $boundCampus);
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

    /**
     * 推广人登录（旧 promoterLogin，modules/auth.php:139）：
     * 清普通用户身份避免串扰 → 重置会话 id 并轮换 CSRF → 写 4 个 promoter_* 键。
     */
    public static function promoterLogin(array $promoter): void
    {
        self::clearUser();
        Session::regenerate();
        Session::set('promoter_id', (int)$promoter['id']);
        Session::set('promoter_username', (string)$promoter['username']);
        Session::set('promoter_name', $promoter['name'] ?? $promoter['real_name'] ?? null);
        Session::set('promoter_avatar', $promoter['avatar'] ?? null);
        Csrf::rotate();
    }

    public static function logout(): void
    {
        self::clearUser();
    }
}
