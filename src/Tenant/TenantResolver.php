<?php
declare(strict_types=1);

namespace App\Tenant;

use App\Auth\Session;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;

/**
 * 租户解析：把旧版 TenantResolver 的逻辑迁到新框架。
 * 解析顺序与旧版一致：平台/官网域名 → 自定义域名/子域名 → URL 显式 tenant
 * → session 恢复 → 单租户兼容模式。
 */
class TenantResolver
{
    private static ?array $tenant = null;
    private static ?string $context = null;
    private static ?bool $tablesReady = null;

    public static function resolve(?Request $req = null): string
    {
        if (self::$context !== null) {
            return self::$context;
        }
        $req ??= Request::capture();
        $host = strtolower((string)($req->server['HTTP_HOST'] ?? 'localhost'));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;

        if (self::hostInList($host, 'SAAS_ADMIN_HOSTS')) {
            return self::$context = APP_CONTEXT_PLATFORM;
        }

        $tenant = self::resolveByHost($host);
        if ($tenant) {
            self::$tenant = $tenant;
            self::defineTenantId((int)$tenant['id']);
            return self::$context = APP_CONTEXT_TENANT;
        }

        $tenantParam = trim((string)($req->query('tenant', '')));
        $app = trim((string)($req->query('app', '')));
        if ($tenantParam !== '' || $app === 'tenant') {
            if (self::activateTenant($tenantParam ?: (string)(SAAS_DEFAULT_TENANT_SLUG ?? ''))) {
                return self::$context;
            }
        }

        if (self::shouldRestoreFromSession($req) && self::tablesReady()) {
            $slug = (string)Session::get('tenant_slug', '');
            if ($slug === '') {
                $tenant = self::loadById((int)Session::get('tenant_id', 0));
                $slug = (string)($tenant['slug'] ?? '');
            }
            if ($slug !== '' && self::activateTenant($slug)) {
                return self::$context;
            }
        }

        if (self::hostInList($host, 'SAAS_WEBSITE_HOSTS')) {
            return self::$context = APP_CONTEXT_WEBSITE;
        }
        if (!self::tablesReady()) {
            self::defineTenantId(0);
            return self::$context = APP_CONTEXT_TENANT; // 单租户兼容模式
        }
        return self::$context = APP_CONTEXT_WEBSITE;
    }

    public static function current(): ?array
    {
        self::resolve();
        return self::$tenant;
    }

    public static function id(): int
    {
        self::resolve();
        return (int)(self::$tenant['id'] ?? (defined('TENANT_ID') ? TENANT_ID : 0));
    }

    public static function slug(): string
    {
        $tenant = self::current();
        if ($tenant && !empty($tenant['slug'])) {
            return (string)$tenant['slug'];
        }
        return (string)Session::get('tenant_slug', SAAS_DEFAULT_TENANT_SLUG ?? '');
    }

    public static function isTenant(): bool
    {
        return self::resolve() === APP_CONTEXT_TENANT;
    }

    public static function isPlatform(): bool
    {
        return in_array(self::resolve(), [APP_CONTEXT_PLATFORM, APP_CONTEXT_WEBSITE], true);
    }

    public static function activateTenant(string $slug): bool
    {
        $tenant = self::loadBySlug($slug);
        if (!$tenant) {
            return false;
        }
        self::$tenant = $tenant;
        self::$context = APP_CONTEXT_TENANT;
        Session::set('tenant_slug', $tenant['slug']);
        self::defineTenantId((int)$tenant['id']);
        return true;
    }

    /** 租户状态校验：不存在/停用/过期分别给出响应（迁移期复用旧错误页） */
    public static function requireActive(): void
    {
        $id = self::id();
        if ($id <= 0) {
            return; // 单租户兼容模式
        }
        $tenant = self::current();
        if (!$tenant) {
            Response::notFound('机构不存在');
        }
        if ((int)($tenant['status'] ?? 0) === 0) {
            Response::html(<<<'HTML'
            <h1>机构已停用</h1><p>请联系平台管理员。</p>
            HTML, 403);
        }
        if (!empty($tenant['expires_at']) && strtotime((string)$tenant['expires_at']) < time()) {
            Response::html('<h1>机构已过期</h1><p>请续费后继续使用。</p>', 403);
        }
    }

    /** 旧系统跳转链接（迁移期使用，等旧页面迁完再换成本框架链接） */
    public static function legacyUrl(string $action, array $params = []): string
    {
        $query = array_merge(['app' => 'tenant', 'tenant' => self::slug(), 'action' => $action], $params);
        // 独立部署时设置 XIAOKE_LEGACY_BASE=https://旧站域名/；同域部署留空即可
        $base = getenv('XIAOKE_LEGACY_BASE') ?: '/';
        return rtrim($base, '/') . '/index.php?' . http_build_query($query);
    }

    /** 新框架插件链接 */
    public static function url(string $pluginPath, array $params = []): string
    {
        $query = array_merge(['_r' => ltrim($pluginPath, '/')], $params);
        return '/v2.php?' . http_build_query($query);
    }

    /**
     * GET 表单专用 action（2026-12-16 手机端「查询」404 修复）：
     * 浏览器提交 GET 表单时会丢弃 action 自带的 query，只提交表单字段——
     * 因此 action 只能留脚本路径，_r 路由与租户上下文必须经 formFields() 隐藏字段提交。
     */
    public static function formAction(): string
    {
        return '/v2.php';
    }

    /** GET 表单隐藏字段（_r + 当前租户 slug）；返回可直接输出的 HTML 片段 */
    public static function formFields(string $pluginPath, array $params = []): string
    {
        $fields = array_merge(['_r' => ltrim($pluginPath, '/')], $params);
        if (!isset($fields['tenant']) && self::isTenant()) {
            $slug = self::slug();
            if ($slug !== '') {
                $fields['tenant'] = $slug;
            }
        }
        $html = '';
        foreach ($fields as $key => $value) {
            $html .= '<input type="hidden" name="' . htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8')
                . '" value="' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '">';
        }
        return $html;
    }

    private static function shouldRestoreFromSession(Request $req): bool
    {
        $app = (string)($req->query('app', ''));
        if (in_array($app, ['platform', 'website'], true)) {
            return false;
        }
        if ($app === 'tenant') {
            return true;
        }
        $action = trim((string)($req->query('action', '')));
        if ($action !== '' && $action !== 'saas_home') {
            return true;
        }
        // 新框架 _r 路由：允许从会话恢复租户。platform 插件承载官网 + 平台后台，
        // 保持公共上下文，不从租户会话恢复（避免平台页被 requireActive 的租户状态连累）。
        $r = trim((string)($req->query('_r', '')));
        if ($r === '' || str_starts_with($r, 'platform/')) {
            return false;
        }
        return true;
    }

    private static function hostInList(string $host, string $constantName): bool
    {
        if (!defined($constantName)) {
            return false;
        }
        $hosts = array_filter(array_map('trim', explode(',', (string)constant($constantName))));
        return in_array($host, $hosts, true);
    }

    private static function resolveByHost(string $host): ?array
    {
        if (!self::tablesReady() || !defined('SAAS_BASE_DOMAIN')) {
            return null;
        }
        try {
            $tenant = Db::first('SELECT * FROM tenants WHERE custom_domain = ? AND status IN (1,2) LIMIT 1', [$host]);
            if ($tenant) {
                return $tenant;
            }
            $base = (string)SAAS_BASE_DOMAIN;
            if ($base !== '' && str_ends_with($host, '.' . $base)) {
                $slug = substr($host, 0, -(strlen($base) + 1));
                if (!in_array($slug, ['', 'www', 'admin'], true)) {
                    return self::loadBySlug($slug);
                }
            }
        } catch (\Throwable $e) {
            return null;
        }
        return null;
    }

    public static function loadBySlug(string $slug): ?array
    {
        if ($slug === '' || !self::tablesReady()) {
            return null;
        }
        try {
            return Db::first('SELECT * FROM tenants WHERE slug = ? AND status IN (1,2) LIMIT 1', [$slug]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function loadById(int $id): ?array
    {
        if ($id <= 0 || !self::tablesReady()) {
            return null;
        }
        try {
            return Db::first('SELECT * FROM tenants WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function tablesReady(): bool
    {
        if (self::$tablesReady !== null) {
            return self::$tablesReady;
        }
        try {
            Db::scalar('SELECT 1 FROM tenants LIMIT 1');
            return self::$tablesReady = true;
        } catch (\Throwable $e) {
            return self::$tablesReady = false;
        }
    }

    private static function defineTenantId(int $id): void
    {
        if (!defined('TENANT_ID')) {
            define('TENANT_ID', $id);
        }
    }
}
