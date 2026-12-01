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
 *   - 上传类接口依赖旧 functions.php（uploadFile / createCopybookFromUpload / getCopybookById 等），
 *     已审计其顶层 require 链无副作用、与 src/helpers.php 全局函数零冲突，整体只读引入；
 *   - HTTP 层（鉴权/CORS/频控/响应）在本插件重写，JSON 结构与旧版逐字段一致。
 *
 * 路由映射（旧 action → 新路由，nginx 可把 /api/mp/* rewrite 到 _r=mp/*）：
 *   mp_tenant_search   → GET  /mp/tenant/search            （公开 + 频控 + CORS）
 *   mp_tenant_info     → GET  /mp/tenant/info              （公开 + 频控 + CORS）
 *   mp_ticket_login    → GET  /mp/bridge/login             （web-view 一次性票据换会话，HTML 跳转）
 *   mp_record_ticket   → POST /mp/homework/record-ticket   （web-view H5 会话鉴权）
 *   mp_record_upload   → POST /mp/homework/record-upload   （一次性录音票据，写语音点评）
 *   mp_copybook_ticket → POST /mp/copybook/ticket          （web-view H5 会话 + 仅管理员）
 *   mp_copybook_upload → POST /mp/copybook/upload          （一次性字帖票据，写字帖库）
 *   mp_filesave_ticket → POST /mp/copybook/filesave-ticket （web-view H5 会话，字帖下载票据）
 *   mp_subscribe_ticket  → POST /mp/subscribe/ticket       （web-view H5 会话鉴权）
 *   mp_subscribe_report  → POST /mp/subscribe/report       （一次性订阅票据）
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
        $router->post('/copybook/ticket', [$c, 'copybookTicket']);
        $router->post('/copybook/filesave-ticket', [$c, 'filesaveTicket']);
        $router->post('/subscribe/ticket', [$c, 'subscribeTicket']);

        // 原生页回传（一次性票据鉴权）
        $router->post('/homework/record-upload', [$c, 'recordUpload']);
        $router->post('/copybook/upload', [$c, 'copybookUpload']);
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
     * 只读引用旧项目依赖。文件均幂等（require_once），旧类名（\TenantResolver 等）
     * 与新框架 App\Tenant\ 命名空间不冲突。
     *
     * 加载顺序约束：functions.php 必须在防御式函数定义**之前**加载——其顶层 require 的
     * saas/bootstrap.php 会定义 getTenantId()/sqlTenantAnd()（无 function_exists 包裹），
     * 先加载可避免重复声明；下面的 function_exists 定义仅作为 bootstrap 未加载时的保险丝。
     * 已审计：functions.php 全部顶层 require（auth.php / saas/* / payment / sms 等）无
     * session_start/header/echo 副作用，且与 src/helpers.php 全局函数零冲突。
     */
    public static function bootLegacyServices(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $legacy = rtrim(getenv('XIAOKE_LEGACY_ROOT') ?: 'D:/xiaoke', '/\\');
        foreach ([
            $legacy . '/modules/functions.php',
            $legacy . '/modules/saas/TenantResolver.php',
            $legacy . '/modules/saas/MiniProgramService.php',
            $legacy . '/modules/saas/SubscribeService.php',
        ] as $file) {
            if (!is_file($file)) {
                throw new \RuntimeException("旧项目依赖未找到：{$file}");
            }
            require_once $file;
        }

        // 保险丝：functions.php 已连带 saas/bootstrap.php 提供这两个函数，正常不会走到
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
