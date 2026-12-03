<?php
declare(strict_types=1);

namespace Plugin\platform;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\PluginInterface;
use App\Core\Router;

/**
 * SaaS 平台侧插件（P8 分批迁移自旧 platform/）：
 *   批次1：超管登录/登出/仪表盘；
 *   后续批次：租户管理、订单、套餐/功能/用户组、设置、官网与注册。
 *
 * 上下文说明：平台路由经 /v2.php?_r=platform/... 访问，无 tenant 参数，
 * TenantResolver 通常落在 website 上下文（TENANT_ID=0），平台页面不依赖租户，
 * 也不挂 FeatureGate（平台超管不受套餐门控，与旧版一致）。
 */
class PlatformPlugin implements PluginInterface
{
    /** 后台侧边导航（批次推进时追加；active 按路由 path 匹配） */
    public const NAV = [
        ['path' => 'index', 'label' => '概览'],
        ['path' => 'tenants', 'label' => '租户管理'],
        ['path' => 'orders', 'label' => '订单管理'],
        ['path' => 'plans', 'label' => '套餐版本'],
        ['path' => 'features', 'label' => '功能定义'],
        ['path' => 'tenant-groups', 'label' => '用户组权限'],
        ['path' => 'notices', 'label' => '平台公告'],
        ['path' => 'settings', 'label' => '系统设置'],
        ['path' => 'ops', 'label' => '运维监控'],
        ['path' => 'poster-presets', 'label' => '海报预设'],
    ];

    public function name(): string
    {
        return 'platform';
    }

    public function register(Router $router): void
    {
        $csrf = Csrf::middleware();

        // 登录/登出：不挂守卫
        $router->get('/login', [controllers\AuthController::class, 'form']);
        $router->post('/login', [controllers\AuthController::class, 'form'], [$csrf]);
        $router->get('/logout', [controllers\AuthController::class, 'logout']);

        // 控制台（均挂 requirePlatformAdmin；POST 另挂 csrf）
        $admin = [[Auth::class, 'requirePlatformAdmin']];

        $router->get('/index', [controllers\DashboardController::class, 'index'], $admin);
        $router->get('', [controllers\DashboardController::class, 'index'], $admin);

        // 批次 2：租户 / 订单
        $router->get('/tenants', [controllers\TenantsController::class, 'index'], $admin);
        $router->get('/tenants/edit/{id}', [controllers\TenantsController::class, 'edit'], $admin);
        $router->post('/tenants/edit/{id}', [controllers\TenantsController::class, 'edit'], [$admin[0], $csrf]);
        $router->get('/orders', [controllers\OrdersController::class, 'index'], $admin);

        // 批次 3：套餐 / 功能定义 / 用户组权限 / 公告
        $router->get('/plans', [controllers\PlansController::class, 'index'], $admin);
        $router->get('/plans/edit/{id}', [controllers\PlansController::class, 'edit'], $admin);
        $router->post('/plans/edit/{id}', [controllers\PlansController::class, 'edit'], [$admin[0], $csrf]);
        $router->get('/features', [controllers\ExtrasController::class, 'features'], $admin);
        $router->get('/tenant-groups', [controllers\ExtrasController::class, 'tenantGroups'], $admin);
        $router->post('/tenant-groups', [controllers\ExtrasController::class, 'tenantGroups'], [$admin[0], $csrf]);
        $router->get('/notices', [controllers\ExtrasController::class, 'notices'], $admin);
        $router->post('/notices', [controllers\ExtrasController::class, 'notices'], [$admin[0], $csrf]);

        // 批次 4：SaaS 官网（website 上下文，无需登录；注册流 POST 挂 csrf）
        $router->get('/site/home', [controllers\WebsiteController::class, 'home']);
        $router->get('/site/pricing', [controllers\WebsiteController::class, 'pricing']);
        $router->get('/site/features', [controllers\WebsiteController::class, 'features']);
        $router->get('/site/help', [controllers\WebsiteController::class, 'help']);
        $router->get('/site/faq', [controllers\WebsiteController::class, 'faq']);
        $router->get('/site/register', [controllers\WebsiteController::class, 'register']);
        $router->post('/site/register', [controllers\WebsiteController::class, 'register'], [$csrf]);
        $router->post('/site/sms-send', [controllers\WebsiteController::class, 'smsSend'], [$csrf]);

        // 批次 5（P11a）：支付域 —— checkout 挂官网上下文（无需登录）；
        // 回调端点无守卫无 CSRF（微信 POST XML / 支付宝 POST form），各自输出应答体
        $router->get('/site/checkout', [controllers\PaymentController::class, 'checkout']);
        $router->post('/site/checkout', [controllers\PaymentController::class, 'checkout'], [$csrf]);
        $router->post('/site/pay-notify/wechat', [controllers\PaymentController::class, 'notifyWechat']);
        $router->post('/site/pay-notify/alipay', [controllers\PaymentController::class, 'notifyAlipay']);

        // 批次 6（P11a）：系统设置 / 运维监控 / 海报预设（超管守卫 + POST 挂 csrf）
        $router->get('/settings', [controllers\SettingsController::class, 'settings'], $admin);
        $router->post('/settings', [controllers\SettingsController::class, 'settings'], [$admin[0], $csrf]);
        $router->get('/upload-settings', [controllers\SettingsController::class, 'uploadSettings'], $admin);
        $router->post('/upload-settings', [controllers\SettingsController::class, 'uploadSettings'], [$admin[0], $csrf]);
        $router->get('/ops', [controllers\OpsController::class, 'index'], $admin);
        $router->get('/cloud-migrate', [controllers\OpsController::class, 'cloudMigrate'], $admin);
        $router->post('/cloud-migrate', [controllers\OpsController::class, 'cloudMigrate'], [$admin[0], $csrf]);
        $router->get('/poster-presets', [controllers\PosterPresetsController::class, 'index'], $admin);
        $router->post('/poster-presets', [controllers\PosterPresetsController::class, 'index'], [$admin[0], $csrf]);
    }

    public function menu(): array
    {
        return []; // 平台侧不进租户导航菜单
    }

    public function install(): void
    {
        // 平台表（plans/platform_admins/platform_users/features/plan_features/orders/
        // platform_notices/tenant_role_groups/tenant_group_features 等）已在 sql/schema-clean.sql
    }
}
