<?php
declare(strict_types=1);

namespace Plugin\portal\controllers;

use App\Auth\Session;
use App\Core\Response;
use App\Tenant\FeatureGate;
use Plugin\portal\PortalPlugin;

/**
 * 机构管理后台首页：对齐旧 pages/index.php 的「基础功能 / 辅助教学 / 学校风采」宫格。
 * 旧版采用 admin_section + canAccessAction() 过滤；新框架沿用 ACTION_MAP 取新路由、
 * FeatureGate 取套餐功能码，角色门槛由路由守卫承担（本页仅 role 2/3 可见）。
 */
final class AdminHomeController
{
    /** 旧版：仅管理员可见的入口 */
    private const ADMIN_ONLY = [
        'student_wx_guests', 'student_wx_bind', 'copybook_list', 'points_list',
        'point_product_list', 'teacher_list', 'income_stats', 'hour_backup',
        'banner_list', 'news_list', 'public_video_list', 'page_content_manage',
        'menu_list', 'system_settings',
    ];

    /** 旧 pages/index.php 的宫格顺序与图标，逐项对齐 */
    private const GROUPS = [
        '基础功能' => [
            ['student_list', 'fa-users', '学生列表'],
            ['student_wx_guests', 'fa-user-clock', '微信访客'],
            ['student_wx_bind', 'fa-weixin', '微信绑定'],
            ['course_list', 'fa-book', '课程管理'],
            ['class_time_list', 'fa-clock', '上课时间', '可选时段管理'],
            ['course_record_add', 'fa-edit', '消课录入'],
            ['course_recharge', 'fa-coins', '学生充值'],
            ['message_list', 'fa-envelope', '消息中心'],
            ['course_record', 'fa-chart-bar', '消课记录'],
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
                $features = PortalPlugin::ACTION_FEATURES[$action] ?? [];
                if ($features !== [] && !self::hasFeature($features)) {
                    continue;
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
