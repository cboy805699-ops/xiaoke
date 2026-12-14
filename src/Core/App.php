<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 框架启动器。使用方式（v2.php 入口）：
 *
 *   $app = App::boot(__DIR__);
 *   $app->run();            // 按当前 URL 分发到插件/兜底路由
 *
 * 与旧代码共存：boot() 只加载新框架必需的文件，不引入旧 functions.php，
 * 旧系统继续由 index.php 服务，迁移完成后切换入口。
 */
class App
{
    private static ?App $instance = null;

    public readonly Router $router;
    public readonly MenuRegistry $menu;
    public readonly View $view;
    public PluginManager $plugins;

    private function __construct(public readonly string $rootDir)
    {
        $this->router = new Router();
        $this->menu = new MenuRegistry();
        $this->view = new View($rootDir);
        $this->plugins = new PluginManager($rootDir, $this->router, $this->menu);
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            throw new \RuntimeException('App 未启动');
        }
        return self::$instance;
    }

    public static function boot(string $rootDir, array $enabledPlugins = []): self
    {
        if (self::$instance !== null) {
            return self::$instance;
        }
        $app = new self(rtrim($rootDir, '/\\'));
        self::$instance = $app;

        (new Autoloader($rootDir))->register();

        // 全局帮助函数
        require_once $rootDir . '/src/helpers.php';

        // 数据库依赖原项目 D:/xiaoke 的配置与连接封装（单一数据源）。
        // 可用环境变量 XIAOKE_LEGACY_ROOT 覆盖旧项目路径。
        $legacyRoot = getenv('XIAOKE_LEGACY_ROOT') ?: 'D:/xiaoke';
        if (!is_file($legacyRoot . '/modules/config.php') || !is_file($legacyRoot . '/modules/db.php')) {
            throw new \RuntimeException("旧项目配置未找到：{$legacyRoot}/modules/（设置 XIAOKE_LEGACY_ROOT 指向旧项目）");
        }
        require_once $legacyRoot . '/modules/config.php';
        require_once $legacyRoot . '/modules/db.php';
        Db::boot(\Database::getInstance()->getConnection());

        // 会话与租户上下文（与旧系统共用 session）
        \App\Auth\Session::start($legacyRoot);
        \App\Tenant\TenantResolver::resolve(Request::capture());

        // 全局中间件：租户状态校验（不存在/停用/过期）
        $app->use(fn(Request $req) => \App\Tenant\TenantResolver::requireActive());

        // 全局中间件：POST CSRF（豁免清单对照旧 modules/security.php skipPost，2026-12-14 白1）
        $app->use(\App\Core\Csrf::globalMiddleware());

        // 插件装载（enabledPlugins 为空 = 全部启用；XIAOKE_DISABLED_PLUGINS 逗号分隔禁用清单，
        // 生产环境配置该项关闭 demo 等开发插件——白8，禁用优先于启用）
        $disabled = array_values(array_filter(array_map('trim', explode(',', (string)getenv('XIAOKE_DISABLED_PLUGINS')))));
        // 白R3-6：插件名一律小写归一，防 env 大小写笔误失效
        $disabled = array_map('strtolower', $disabled);
        $manager = new PluginManager($rootDir, $app->router, $app->menu, $enabledPlugins, $disabled);
        // 用反射注入 enabledPlugins 后替换（保持构造简单）
        $app->plugins = $manager;
        $manager->boot();

        return $app;
    }

    /** 全局中间件（登录守卫等在迁移阶段逐步挂载） */
    public function use(callable $middleware): self
    {
        $this->router->use($middleware);
        return $this;
    }

    /** 兜底路由（登录、上传等公共能力），在插件路由之后匹配 */
    public function loadFallbackRoutes(string $file): self
    {
        if (is_file($file)) {
            (require $file)($this->router, $this);
        }
        return $this;
    }

    public function run(string $pathOverride = ''): never
    {
        $this->router->dispatch(Request::capture($pathOverride));
    }

    public function installPlugins(): array
    {
        return $this->plugins->installAll();
    }
}
