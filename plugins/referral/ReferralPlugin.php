<?php
declare(strict_types=1);

namespace Plugin\referral;

use App\Auth\Auth;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;

/**
 * 推荐佣金 / 推广人插件（P7 第三批）。
 *
 * 迁移范围（旧 13 个 action 中 12 个，详见 docs/CHANGES-P7.md 对照表）：
 *   - referral.system 功能码域：分销中心 / 推荐列表 / 奖励明细 / 申请提现 / 提现记录（登录用户）
 *     + 提现审核 / 佣金设置 / 推广明细（教务 ROLE_ADMIN）；
 *   - promoter.system 功能码域：推广人中心 / 我的推荐 / 佣金记录 / 退出（推广人独立会话）
 *     + 推广人管理（教务 ROLE_ADMIN）。
 *
 * 不迁移（评估结论）：
 *   - referral_code 页的推广海报编辑器（poster_canvas / html2canvas / 招生海报设计）属海报域，
 *     随海报/招生域后续迁移；本插件提供推荐码 / 链接 / 二维码（qrserver 外链，与旧版同源）；
 *   - poster_bg_edit（海报背景管理，cms.banner 门控）随海报域迁移；
 *   - income_stats（收支统计，stats.income 门控）属统计域；
 *   - register 注册页的 referrals 写入逻辑属登录/注册域（注册页仍在旧站，切流后随注册页迁移）。
 *
 * 结算引擎 services/ReferralService 由后续迁移的缴费确认类页面（course_recharge /
 * student_select_course / message_detail 确认）调用；触发点页面未迁移期间，旧入口照常结算，
 * 新入口页面只读展示同一套表。
 *
 * 凭证上传目录：沿用旧项目 uploads/{租户}/withdraw_vouchers/（UPLOAD_PATH 未定义时防御性
 * 指向旧项目，与 mp 插件同模式），保证切流期新旧站读到同一文件树。
 */
final class ReferralPlugin implements PluginInterface
{
    public function name(): string
    {
        return 'referral';
    }

    public function register(Router $router): void
    {
        self::bootLegacyCompat();

        $c = controllers\ReferralController::class;
        $p = controllers\PromoterController::class;

        // 学生 / 老师端（referral.system，套餐开通即可浏览——旧 tenantBrowseActions 行为）
        $user = [[Auth::class, 'requireUser'], FeatureGate::middleware('referral.system')];
        $router->get('/code', [$c, 'code'], $user);
        $router->get('/list', [$c, 'list'], $user);
        $router->get('/commissions', [$c, 'commissions'], $user);
        $router->get('/withdraw', [$c, 'withdraw'], $user);
        $router->post('/withdraw', [$c, 'withdraw'], $user);
        $router->get('/withdraw-list', [$c, 'withdrawList'], $user);

        // 教务端（R1-D4 复核改判 2026-12-07：旧 saas/routes.php:57-58 实挂 referral.system，
        // 旧分发层 index.php:85-87 对全部 action 强制 requireActionFeature——
        // 批次 A 去门属误判放宽，本处恢复双守卫；ACTION_FEATURES 同步补两映射，
        // 见 PortalPlugin::ACTION_FEATURES「R1-D6 守卫对齐微批」段）
        $manage = [Auth::requireRole(3), FeatureGate::middleware('referral.system')];
        $router->get('/withdraw-review', [$c, 'withdrawReview'], $manage);
        $router->post('/withdraw-review', [$c, 'withdrawReview'], $manage);
        $router->get('/settings', [$c, 'settings'], $manage);
        $router->post('/settings', [$c, 'settings'], $manage);
        // 推广明细不在 R1 台账范围，维持原 referral.system 守卫
        $manageDetails = [Auth::requireRole(3), FeatureGate::middleware('referral.system')];
        $router->get('/details', [$c, 'details'], $manageDetails);

        // 推广人端（独立会话；门控语义与旧版一致：只校验租户套餐是否开通 promoter.system，
        // 不走角色/用户组——旧版 getUserFeatures 对非 user 会话直接返回套餐全部功能）
        $promoterGate = [self::promoterGate()];
        $router->get('/promoter/home', [$p, 'home'], $promoterGate);
        $router->get('/promoter/referrals', [$p, 'referrals'], $promoterGate);
        $router->get('/promoter/commissions', [$p, 'commissions'], $promoterGate);
        $router->get('/promoter/logout', [$p, 'logout']);

        // 推广人管理（promoter.system + ROLE_ADMIN）
        $promoterManage = [Auth::requireRole(3), FeatureGate::middleware('promoter.system')];
        $router->get('/promoters', [$p, 'index'], $promoterManage);
        $router->get('/promoters/add', [$p, 'create'], $promoterManage);
        $router->post('/promoters/add', [$p, 'create'], $promoterManage);
        $router->get('/promoters/edit/{id}', [$p, 'edit'], $promoterManage);
        $router->post('/promoters/edit/{id}', [$p, 'edit'], $promoterManage);
        $router->get('/promoters/detail/{id}', [$p, 'detail'], $promoterManage);
        $router->get('/promoters/delete/{id}', [$p, 'delete'], [...$promoterManage, \App\Core\Csrf::getMiddleware()]);
        $router->get('/promoters/settle/{id}', [$p, 'settle'], $promoterManage);
    }

    public function menu(): array
    {
        return [];
    }

    public function install(): void
    {
        // no-op：referrals / commissions / commission_settings / promoters /
        // promoter_commissions / commission_withdrawals / course_records 由 sql/schema-clean.sql 建立
    }

    /** 凭证上传依赖 UPLOAD_PATH（旧 config.php 定义）；未定义时指向旧项目 uploads，保证切流期文件互通 */
    private static function bootLegacyCompat(): void
    {
        if (!defined('UPLOAD_PATH')) {
            $legacy = rtrim(getenv('XIAOKE_LEGACY_ROOT') ?: 'D:/xiaoke', '/\\');
            define('UPLOAD_PATH', $legacy . '/uploads/');
        }
    }

    /**
     * 推广人端门控（对齐旧版 requireActionFeature('promoter_*') 语义）：
     * 推广人会话无 user_id，旧版 getUserFeatures 对其返回套餐全部功能，
     * 即「套餐开通 promoter.system 即可访问」；未开通返回与 FeatureGate 同款提示页。
     */
    private static function promoterGate(): callable
    {
        return function (): void {
            if (!\App\Tenant\TenantResolver::isTenant() || !\App\Tenant\TenantResolver::tablesReady()) {
                return;
            }
            if (\App\Tenant\FeatureGate::tenantHasFeature('promoter.system')) {
                return;
            }
            \App\Core\Response::html(
                '<h1>功能未开通</h1><p>当前套餐不含此功能：promoter.system</p>',
                200
            );
        };
    }
}
