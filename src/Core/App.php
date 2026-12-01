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

        // 独立配置：读取本项目 .env，不再依赖旧项目 modules/
        Config::load($rootDir);

        // 独立 PDO 连接（与旧库同源，但不加载旧代码）
        $dsn = 'mysql:host=' . (Config::get('DB_HOST', '127.0.0.1') ?? '127.0.0.1')
            . ';dbname=' . (Config::get('DB_NAME', '') ?? '')
            . ';charset=utf8mb4';
        $pdo = new \PDO($dsn, Config::get('DB_USER', '') ?? '', Config::get('DB_PASS', '') ?? '', [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        Db::boot($pdo);

        // 插件装载（enabledPlugins 为空 = 全部启用）
        $manager = new PluginManager($rootDir, $app->router, $app->menu, $enabledPlugins);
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
