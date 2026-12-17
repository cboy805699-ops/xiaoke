<?php
declare(strict_types=1);

namespace Plugin\portal\controllers;

use App\Auth\Session;
use App\Core\Response;
use App\Tenant\FeatureGate;
use App\Tenant\TenantResolver;
use Plugin\portal\PortalPlugin;
use Plugin\referral\services\WithdrawService;

/**
 * 机构管理后台首页：对齐旧 pages/index.php 的「基础功能 / 辅助教学 / 学校风采」宫格。
 * 旧版采用 admin_section + canAccessAction() 过滤；新框架沿用 ACTION_MAP 取新路由、
 * FeatureGate 取套餐功能码，角色门槛由路由守卫承担（本页仅 role 2/3 可见）。
 */
final class AdminHomeController
{
    /** 旧版：仅管理员可见的入口 */
    private const ADMIN_ONLY = [
        'copybook_list', 'points_list',
        'point_product_list', 'teacher_list', 'income_stats', 'hour_backup',
        'banner_list', 'news_list', 'public_video_list', 'page_content_manage',
        'menu_list', 'system_settings',
        // R1-D7：旧版「运营推广」整卡在 isAdmin() 包裹内（pages/index.php:1151-1188），
        // 五项对 role=2 隐藏 → 全部加入 ADMIN_ONLY 等价复刻
        'notice_list', 'promoter_list', 'commission_settings',
        'commission_withdraw_review', 'campus_poster',
        // QA-R1 R1-D7 节（2026-12-08 qa 建议采纳）：旧版「学校风采」卡整卡 isAdmin 包裹
        // 且 user 级 hasAnyFeature 过滤（pages/index.php:1142-1146），teacher 不应见「校区管理」
        'campus_list',
    ];

    /** 旧 pages/index.php 的宫格顺序与图标，逐项对齐 */
    private const GROUPS = [
        '基础功能' => [
            ['daily_brief', 'fa-gauge-high', '经营概览', '日报/周报一屏'],
            ['student_list', 'fa-users', '学生列表'],
            ['course_list', 'fa-book', '课程管理'],
            ['class_time_list', 'fa-clock', '上课时间', '可选时段管理'],
            ['course_record_add', 'fa-edit', '消课录入'],
            ['course_recharge', 'fa-coins', '学生充值'],
            ['message_list', 'fa-envelope', '消息中心'],
            ['course_record', 'fa-chart-bar', '消课记录'],
            ['renew_alert', 'fa-bell', '续费预警', '低余额/快耗尽'],
            // 2026-12-17 运营报表 P1
            ['teacher_efficiency', 'fa-chart-simple', '老师人效', '课耗/成本/人效'],
            ['lead_funnel', 'fa-filter', '招生漏斗', '登记→报课→消课'],
        ],
        '辅助教学' => [
            ['checkin_task_list', 'fa-calendar-check', '打卡任务'],
            ['mc_list', 'fa-clipboard-list', '打卡辅助'],
            ['homework_manage', 'fa-tasks', '作业管理'],
            ['copybook_list', 'fa-pen-fancy', '字帖生成'],
            ['points_list', 'fa-star', '积分管理'],
            ['point_product_list', 'fa-gift', '商品管理'],
            ['teacher_list', 'fa-user-tie', '老师管理'],
            ['income_stats', 'fa-chart-line', '收入统计'],
            ['hour_backup', 'fa-database', '课时备份'],
        ],
        '学校风采' => [
            ['banner_list', 'fa-images', '轮播图'],
            ['news_list', 'fa-newspaper', '新闻管理'],
            ['public_video_list', 'fa-video', '公开课程'],
            ['page_content_manage', 'fa-file-lines', '单页管理'],
            ['menu_list', 'fa-list', '菜单管理'],
            ['system_settings', 'fa-gear', '系统设置'],
            // R1-D7：旧版「校区管理」项（pages/index.php:1142-1146，
            // CampusService::tablesReady() && canAccessAction 双包裹 → index() 内特判）
            ['campus_list', 'fa-location-dot', '校区管理'],
        ],
        // R1-D7：旧版「运营推广」整卡（pages/index.php:1151-1188，isAdmin 包裹），
        // 项序/图标同旧版；卡头红色 fa-bullhorn 由 admin_home.php 视图 tone=red 呈现
        '运营推广' => [
            ['notice_list', 'fa-bell', '班级通知'],
            ['promoter_list', 'fa-user-plus', '推广人管理'],
            ['commission_settings', 'fa-money-bill', '佣金设置'],
            ['commission_withdraw_review', 'fa-clipboard-check', '提现审核'],
            ['campus_poster', 'fa-scroll', '招生海报'],
        ],
    ];

    public function index(): never
    {
        $role = (int)Session::get('role', 0);
        $groups = [];
        foreach (self::GROUPS as $name => $items) {
            $visible = [];
            foreach ($items as $item) {
                [$action, $icon, $label] = $item;
                if ($role !== 3 && in_array($action, self::ADMIN_ONLY, true)) {
                    continue;
                }
                // R1-D7：校区管理双包裹之 tablesReady 语义（旧 pages/index.php:1142，
                // tenant_campuses 表未就绪则隐藏该项）
                if ($action === 'campus_list' && !TenantResolver::tablesReady()) {
                    continue;
                }
                $features = PortalPlugin::ACTION_FEATURES[$action] ?? [];
                if ($features !== [] && !self::hasFeature($features)) {
                    continue;
                }
                // R1-D7：提现审核角标（旧 pages/index.php:1179 countPendingWithdrawals，
                // status IN (0,1) 计数；N>0 时 label 追加「 (N)」，GROUPS 常量不动）
                if ($action === 'commission_withdraw_review' && (int)TenantResolver::id() > 0) {
                    $pending = WithdrawService::pendingReviewCount((int)TenantResolver::id());
                    if ($pending > 0) {
                        $label .= ' (' . $pending . ')';
                    }
                }
                $visible[] = [
                    'href' => PortalPlugin::menuUrl('index.php?action=' . rawurlencode($action)),
                    'icon' => $icon,
                    'label' => $label,
                    'sub' => $item[3] ?? '',
                ];
            }
            if ($visible !== []) {
                $groups[$name] = $visible;
            }
        }
        Response::html(view('portal::admin_home', ['groups' => $groups]));
    }

    /** 任一功能码开通即可见（同旧 canAccessAction 的任一命中语义） */
    private static function hasFeature(array $codes): bool
    {
        foreach ($codes as $code) {
            if (FeatureGate::tenantHasFeature((string)$code)) {
                return true;
            }
        }
        return false;
    }
}
