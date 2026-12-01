<?php
declare(strict_types=1);

namespace App\Tenant;

use App\Auth\Auth;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;

/**
 * 功能开关：把旧版 FeatureGate 的套餐校验迁到新框架。
 * 插件可在路由上挂 FeatureGate::middleware('xxx.manage')，
 * 或在 plugin.json 里声明 feature 字段。
 */
class FeatureGate
{
    private static array $tenantFeatures = [];  // tenantId => codes[]
    private static ?array $userFeatures = null;  // 当前请求缓存

    /** 中间件工厂：要求当前用户具备指定功能 */
    public static function middleware(string $code): callable
    {
        return function (Request $req) use ($code): void {
            self::requireFeature($code);
        };
    }

    /** 校验功能（供路由/插件直接调用） */
    public static function requireFeature(string $code): void
    {
        if (!TenantResolver::isTenant() || !TenantResolver::tablesReady()) {
            return; // 平台层或 SaaS 未安装时不拦截
        }
        if (Auth::isUserLoggedIn() && self::hasFeature($code)) {
            return;
        }
        if (!Auth::isUserLoggedIn()) {
            Response::redirect(TenantResolver::legacyUrl('login'));
        }
        // 返回 200：微信小程序 web-view 下 403 会显示「网页无法打开」
        $plan = self::currentPlan();
        $upgrade = self::upgradePlans($code);
        $options = '';
        foreach ($upgrade as $p) {
            $options .= '<li>' . htmlspecialchars((string)($p['name'] ?? $p['code'] ?? ''), ENT_QUOTES) . '</li>';
        }
        Response::html(
            '<h1>功能未开通</h1><p>当前套餐不含此功能：' . htmlspecialchars($code, ENT_QUOTES) . '</p>'
            . '<p>当前套餐：' . htmlspecialchars((string)($plan['name'] ?? '未开通'), ENT_QUOTES) . '</p>'
            . ($options !== '' ? '<p>可升级套餐：</p><ul>' . $options . '</ul>' : ''),
            200
        );
    }

    /** 当前用户是否拥有功能（租户套餐 ∩ 角色/用户组） */
    public static function hasFeature(string $code): bool
    {
        return in_array($code, self::userFeatures(), true);
    }

    public static function tenantHasFeature(string $code): bool
    {
        return in_array($code, self::tenantFeatures(TenantResolver::id()), true);
    }

    /** 当前租户套餐已开通的全部功能码 */
    public static function tenantFeatures(int $tenantId): array
    {
        if (isset(self::$tenantFeatures[$tenantId])) {
            return self::$tenantFeatures[$tenantId];
        }
        if ($tenantId <= 0 || !TenantResolver::tablesReady()) {
            return self::$tenantFeatures[$tenantId] = [];
        }
        try {
            $rows = Db::select(
                'SELECT f.code FROM tenants t
                 JOIN plan_features pf ON pf.plan_id = t.plan_id
                 JOIN features f ON f.id = pf.feature_id
                 WHERE t.id = ?',
                [$tenantId]
            );
            $codes = array_column($rows, 'code');
        } catch (\Throwable $e) {
            $codes = [];
        }
        // 兼容旧版：有多校区数据或套餐允许分校时，自动具备校区管理
        try {
            if (!in_array('campus.manage', $codes, true)) {
                $plan = Db::first('SELECT p.code, p.allow_branches FROM tenants t LEFT JOIN plans p ON p.id=t.plan_id WHERE t.id=?', [$tenantId]);
                $cnt = (int)Db::scalar('SELECT COUNT(*) FROM tenant_campuses WHERE tenant_id = ?', [$tenantId]);
                $allow = !empty($plan['allow_branches']) || in_array((string)($plan['code'] ?? ''), ['pro', 'enterprise'], true) || $cnt > 0;
                if ($allow) {
                    $codes[] = 'campus.manage';
                }
            }
        } catch (\Throwable $e) {
        }
        return self::$tenantFeatures[$tenantId] = $codes;
    }

    private static function userFeatures(): array
    {
        if (self::$userFeatures !== null) {
            return self::$userFeatures;
        }
        $tenantId = TenantResolver::id();
        $planFeatures = self::tenantFeatures($tenantId);
        $user = Auth::user();
        if (!$user) {
            return self::$userFeatures = $planFeatures;
        }
        if (Auth::isAdmin()) {
            return self::$userFeatures = $planFeatures; // 教务默认拥有套餐全部功能
        }

        try {
            $groups = Db::select(
                'SELECT DISTINCT f.code FROM tenant_user_groups tug
                 JOIN tenant_group_features tgf ON tgf.group_id = tug.group_id
                 JOIN features f ON f.id = tgf.feature_id
                 JOIN tenant_role_groups trg ON trg.id = tug.group_id
                 WHERE tug.user_id = ? AND trg.tenant_id = ?',
                [$user['id'], $tenantId]
            );
            if ($groups) {
                return self::$userFeatures = array_values(array_intersect(array_column($groups, 'code'), $planFeatures));
            }
        } catch (\Throwable $e) {
        }

        // 无自定义组：按角色给默认子集（与旧版一致）
        $roleDefaults = [
            2 => ['student.manage', 'course.record', 'homework.manage', 'checkin.manage', 'notice.system', 'message.system', 'referral.system'], // 老师
            1 => ['homework.student', 'notice.system', 'message.system', 'checkin.student', 'points.shop', 'video.course', 'copybook.system', 'referral.system'], // 学生
        ];
        $role = (int)($user['role'] ?? 0);
        return self::$userFeatures = array_values(array_intersect($roleDefaults[$role] ?? [], $planFeatures));
    }

    public static function currentPlan(): ?array
    {
        $tenantId = TenantResolver::id();
        if ($tenantId <= 0) {
            return null;
        }
        try {
            return Db::first('SELECT p.* FROM tenants t JOIN plans p ON p.id=t.plan_id WHERE t.id=?', [$tenantId]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function upgradePlans(string $code): array
    {
        try {
            return Db::select(
                'SELECT DISTINCT p.* FROM plans p
                 JOIN plan_features pf ON pf.plan_id = p.id
                 JOIN features f ON f.id = pf.feature_id
                 WHERE f.code = ? AND p.status = 1 ORDER BY p.sort_order ASC',
                [$code]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }
}
