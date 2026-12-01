<?php
declare(strict_types=1);

namespace Plugin\mp;

use App\Core\PluginInterface;
use App\Core\Router;

/**
 * 小程序统一接口插件（P7 第一批）。
 *
 * 迁移策略（与 P2 复用旧 db.php 同思路）：
 *   - 服务层只读引用旧项目 modules/saas/ 三个文件（旧 \TenantResolver / MiniProgramService /
 *     SubscribeService），票据文件沿用旧 data/mp_tickets —— 切流期新旧入口票据互通；
 *   - HTTP 层（鉴权/CORS/频控/响应）在本插件重写，JSON 结构与旧版逐字段一致；
 *   - 上传类接口（record-upload / copybook-upload / filesave-ticket 依赖旧 functions.php 的
 *     uploadFile 等）留待 P7b，避免本批引入 3500 行旧函数库。
 *
 * 路由映射（旧 action → 新路由，nginx 可把 /api/mp/* rewrite 到 _r=mp/*）：
 *   mp_tenant_search   → GET  /mp/tenant/search        （公开 + 频控 + CORS）
 *   mp_tenant_info     → GET  /mp/tenant/info          （公开 + 频控 + CORS）
 *   mp_ticket_login    → GET  /mp/bridge/login         （web-view 一次性票据换会话，HTML 跳转）
 *   mp_record_ticket   → POST /mp/homework/record-ticket（web-view H5 会话鉴权）
 *   mp_subscribe_ticket  → POST /mp/subscribe/ticket    （web-view H5 会话鉴权）
 *   mp_subscribe_report  → POST /mp/subscribe/report    （一次性订阅票据）
 */
final class MpPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'mp';
    }

    public function register(Router $router): void
    {
        self::bootLegacyServices();

        $c = controllers\MpController::class;

        // 公开接口（无登录；IP+slug 频控、CORS 白名单）
        $router->get('/tenant/search', [$c, 'tenantSearch']);
        $router->get('/tenant/info', [$c, 'tenantInfo']);

        // web-view 桥接：一次性登录票据换会话（HTML 响应，与旧版一致）
        $router->get('/bridge/login', [$c, 'bridgeLogin']);

        // web-view 内 H5 调用（session 鉴权）：签发票据
        $router->post('/homework/record-ticket', [$c, 'recordTicket']);
        $router->post('/subscribe/ticket', [$c, 'subscribeTicket']);

        // 原生页回传（一次性票据鉴权）
        $router->post('/subscribe/report', [$c, 'subscribeReport']);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：票据为文件存储（旧 data/mp_tickets），无表结构变更
    }

    /**
     * 只读引用旧项目 saas 服务群。文件均幂等（require_once），旧类名（\TenantResolver 等）
     * 与新框架 App\Tenant\ 命名空间不冲突。
     */
    public static function bootLegacyServices(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $legacy = rtrim(getenv('XIAOKE_LEGACY_ROOT') ?: 'D:/xiaoke', '/\\');
        $saas = $legacy . '/modules/saas';
        foreach (['TenantResolver.php', 'MiniProgramService.php', 'SubscribeService.php'] as $file) {
            if (!is_file($saas . '/' . $file)) {
                throw new \RuntimeException("旧项目 saas 服务未找到：{$saas}/{$file}");
            }
            require_once $saas . '/' . $file;
        }

        // SubscribeService 内部调用全局 sqlTenantAnd()/getTenantId()（定义在旧 saas/bootstrap.php，
        // 那个文件会连带加载 CampusService 等更多旧类，本插件按需提供等价实现，行为与旧版逐字节一致）。
        if (!function_exists('getTenantId')) {
            function getTenantId(): int
            {
                return defined('TENANT_ID') ? (int)TENANT_ID : 0;
            }
        }
        if (!function_exists('sqlTenantAnd')) {
            function sqlTenantAnd(string $alias = ''): string
            {
                $tid = getTenantId();
                if ($tid <= 0) {
                    return '';
                }
                $col = ($alias !== '' ? $alias . '.' : '') . 'tenant_id';
                return " AND {$col} = " . (int)$tid . " ";
            }
        }
    }
}
