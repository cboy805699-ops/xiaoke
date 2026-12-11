<?php
declare(strict_types=1);

namespace Plugin\portal;

use App\Auth\Auth;
use App\Core\Csrf;
use App\Core\PluginInterface;
use App\Core\Router;
use App\Tenant\FeatureGate;
use App\Tenant\TenantResolver;

/**
 * 学生端 H5 门户插件（P10 分批迁移自旧 pages/ 学生页）：
 *   P10a：mp 基座（环境标记复用 Plugin\mp\MpWebView）+ 门户首页 + 登出桥；
 *   P10b：我的课程域；P10c：消息域；P10d：个人中心 + 视频/公开页；
 *   P10e：作业对话/字帖预览（补进对应插件）；P10f：bridge 落点切换与切流收尾。
 *
 * 迁移期链接策略：ACTION_MAP 只登记已迁移的旧 action；未迁移的 action 菜单/入口
 * 保持旧站 URL（同域共用会话，跳过去登录态直接生效），随批次推进逐个登记。
 */
class PortalPlugin implements PluginInterface
{
    /** 旧 action → 新框架路由（{id} 占位符用 query 同名参数填充） */
    public const ACTION_MAP = [
        'home'                => 'portal/home',
        'index'               => 'portal/admin-home', // 旧 index.php?action=index=管理宫格（pages/index.php）；home 才是学员首页（旧 pages/home.php）
        'logout'              => 'portal/logout',
        'my_courses'          => 'course/mine',
        'my_course_detail'    => 'course/mine/{id}',
        'course_list'         => 'course/list',
        'select_course_time'  => 'course/time/select',
        'edit_class_time'     => 'course/time/edit/{id}',
        'homework_list'       => 'homework/mine',
        'homework_submit'     => 'homework/submit',
        'checkin_task_student' => 'checkin/mine',
        // ---- P10e：作业对话/修改 + 字帖预览/下载 ----
        'homework_chat'       => 'homework/chat/{submission_id}',
        'homework_edit'       => 'homework/edit/{id}',
        'copybook_print_list' => 'copybook/print',
        'copybook_list'       => 'copybook',
        'copybook_preview'    => 'copybook/preview/{id}',
        'copybook_view'       => 'copybook/view/{id}',
        'copybook_download'   => 'copybook/download/{id}',
        // ---- P10d：个人中心 / 视频 / 公开页 ----
        'user_center'         => 'portal/user/center',
        'profile'             => 'portal/user/profile',
        'video_list'          => 'portal/video/list',
        'video_play'          => 'portal/video/play/{id}',
        'public_course_list'  => 'portal/public/course-list',
        'course_show'         => 'portal/public/course-show',
        'teacher_show'        => 'portal/public/teacher-show',
        'page_content'        => 'portal/public/page/{key}',
        'public_video_play'   => 'portal/public/video-play/{id}',
        'message_list'        => 'portal/message/list',
        'message_detail'      => 'portal/message/detail/{id}',
        'notice_student'      => 'portal/notice/student',
        'notice_popup'        => 'portal/notice/popup',
        'news_list_public'    => 'news/portal',
        'news_detail'         => 'news/view/{id}',
        'points_shop'         => 'points/shop',
        'points_record'       => 'points/mine',
        'points_list'         => 'points',
        'point_product_list'  => 'points/products',
        'referral_code'       => 'referral/code',
        // ---- R1 批次 A：真实界面缺口补登（R1-D4 复核改判：旧版实挂 referral.system，
        //      两 action 已补进 ACTION_FEATURES，见下方「R1-D6 守卫对齐微批」段） ----
        'commission_settings' => 'referral/settings',
        'commission_withdraw_review' => 'referral/withdraw-review',
        // ---- R1 批次 B：积分域补登（student_points_manage / point_product_edit 页对照；
        //      points_presets_save 为 AJAX JSON 端点，仅 POST 使用） ----
        'student_points_manage' => 'points/manage/{id}',
        'point_product_edit'    => 'points/products/edit/{id}',
        'points_presets_save'   => 'points/presets/save',
        // ---- R1 批次 C：字帖域补登（copybook_edit 兼容旧「创建」入口无 id：
        //      落 /copybook/edit/{id} 时 id 缺省由控制器按创建处理，同旧 copybook_edit?id=0） ----
        'copybook_edit'         => 'copybook/edit/{id}',
        'copybook_char_library' => 'copybook/categories',
        'copybook_upload'       => 'copybook/upload',
        // ---- P11b/P11c 教务侧已迁入口（本批 G6 总核对补齐） ----
        'student_list'        => 'student',
        'student_detail'      => 'student/detail/{id}',
        'student_edit'        => 'student/edit/{id}',
        'student_delete'      => 'student/delete/{id}',
        'student_trash'       => 'student/trash',
        'student_select_course' => 'student/select-course',
        'student_edit_schedule' => 'student/edit-schedule',
        'student_course_time' => 'student/course-time',
        'student_set_validity' => 'student/set-validity',
        'student_send_reminder' => 'student/send-reminder',
        'student_gift_hours'  => 'student/gift-hours',
        'student_refund'      => 'student/refund',
        'student_wx_bind'     => 'student/wx-bind',
        'student_wx_guests'   => 'student/wx-guests',
        'assign_teachers'     => 'student/assign-teachers',
        'class_time_list'     => 'course/class-times',
        'course_record'       => 'course/records',
        'course_record_add'   => 'course/record-add',
        'course_recharge'     => 'course/recharge',
        'renewal_package_edit' => 'course/renewal/edit',
        'renewal_package_delete' => 'course/renewal/delete/{id}',
        'hour_backup'         => 'course/hour-backup',
        // ---- P11f 系统设置与上传端点（G 域 14 action） ----
        'system_settings'     => 'system/settings',
        'tenant_qr'           => 'system/qr',
        'menu_list'           => 'system/menus',
        'teacher_list'        => 'system/teachers',
        'teacher_edit'        => 'system/teachers/edit',
        'income_stats'        => 'system/income',
        'subscribe_manage'    => 'system/subscribe',
        'subscribe_manage_batch_ajax' => 'system/subscribe/batch',
        'kindeditor_upload'   => 'system/upload/kindeditor',
        'upload_file'         => 'system/upload/file',
        'upload_ticket'       => 'system/upload/ticket',
        'campus_list'         => 'system/campus',
        'campus_edit'         => 'system/campus/edit',
        'campus_switch'       => 'system/campus/switch',
        // ---- P11d 签到核销与作业教务（D+E 域） ----
        'checkin_student_records' => 'checkin/student-records/{student_id}',
        'checkin_task_list'   => 'checkin',
        'checkin_task_add'    => 'checkin/create',
        'checkin_task_detail' => 'checkin/detail/{id}',
        'checkin_record'      => 'checkin/task-student',
        'homework_manage'     => 'homework',
        'homework_grade'      => 'homework', // D5：旧页自述废弃纯跳转，只登记入口
        'mc_list'             => 'mc',
        'mc_edit'             => 'mc/edit',
        'mc_view'             => 'mc/view/{id}',
        // ---- P11e 内容运营域（F 域） ----
        'poster_bg_list'      => 'portal/poster-bg',
        'poster_bg_edit'      => 'portal/poster-bg/edit',
        'campus_poster'       => 'portal/campus-poster',
        'news_comment_ajax'   => 'news/comment-ajax',
        'public_video_list'   => 'portal/videos',
        'public_video_edit'   => 'portal/videos/edit',
        'banner_list'         => 'banner',
        'banner_edit'         => 'banner/edit/{id}',
        'news_list'           => 'news',
        'news_edit'           => 'news/edit/{id}',
        'notice_list'         => 'portal/notices',
        'page_content_manage' => 'portal/pages',
        // ---- R1-D7：管理宫格「运营推广」卡「推广人管理」（ReferralPlugin.php:80 路由已存在） ----
        'promoter_list'       => 'referral/promoters',
        // ---- R1 批次 D：预约域三 action（旧 saas/routes.php:69-71 挂 booking.system，
        //      ACTION_FEATURES 已预登记；booking_form_edit 兼容旧「创建」入口无 id：
        //      落 /booking/fields/edit/{id} 时 id 缺省由控制器按创建处理，同批次 C copybook_edit 先例） ----
        'booking_form_list'   => 'booking',
        'booking_form_edit'   => 'booking/fields/edit/{id}',
        'booking_record_list' => 'booking/records',
        // ---- DIFF 批次 A：ACTION_MAP 补登（DF-001/002 兜底半，pm 裁定 2026-12-09）。
        //      新路由均已在对应插件注册（StudentPlugin:41-42 / CoursePlugin:26-30 /
        //      ReferralPlugin:51-55,68,73-76 / PlatformPlugin:92-93）；
        //      course_edit 兼容旧「创建」入口无 id：落 /course/edit/{id} 时字面 {id}/0
        //      走控制器（同 copybook_edit 先例，CourseController 侧 id=0 兼容随 DF-005 批次 C）。
        //      注意 commission_withdraw_list 须先于 commission_withdraw 登记，
        //      避免 currentAction() 前缀匹配吞并 withdraw-list。 ----
        'student_restore' => 'student/restore/{id}',   // POST+CSRF（StudentPlugin:41）
        'student_destroy' => 'student/destroy/{id}',   // POST+CSRF（StudentPlugin:42）
        'course_edit'     => 'course/edit/{id}',       // 旧无 id 创建语义见上注
        'course_delete'   => 'course/delete/{id}',
        'referral_list'   => 'referral/list',
        'commission_list' => 'referral/commissions',
        'commission_withdraw_list' => 'referral/withdraw-list',
        'commission_withdraw' => 'referral/withdraw',
        'promotion_details' => 'referral/details',
        'promoter_home'        => 'referral/promoter/home',
        'promoter_referrals'   => 'referral/promoter/referrals',
        'promoter_commissions' => 'referral/promoter/commissions',
        'promoter_logout'      => 'referral/promoter/logout', // 旧登出名即 promoter_logout（旧 index.php:216）
        'upload_settings'      => 'system/upload-settings', // DF-006：租户端指路存根（旧 pages/upload_settings.php:1-30）；平台配置页仍在 platform/upload-settings
        'skin_manage'          => 'skin/manage', // 界面皮肤切换页（plugins/skin）；顶栏「管理」下拉入口，SkinController 自带 requireRole(3)
    ];
    /**
     * 同页双角色 action 的管理端规范路由覆盖。
     *
     * 旧 index.php?action=course_list 由 pages/course_list.php 同时服务管理员/老师与学员：
     * 旧 renderHeader/renderFooter 按角色切管理端或学员端壳。新框架把两个壳拆成
     * course（管理端课程管理，_admin_layout）与 course/list（学员选课，_layout），
     * 故菜单链接必须按当前角色选规范路由，否则管理端底栏会挂学员菜单。
     */
    public const ADMIN_ACTION_MAP = [
        // 管理端语境 action=home 统一指管理宫格（学员端仍 portal/home），与底栏裁定同源
        'home'        => 'portal/admin-home',
        'course_list' => 'course',
    ];

    /** 学生相关 action → 功能码（任一即可）；与旧 saas/routes.php 学生子集一致 */
    public const ACTION_FEATURES = [
        'course_list'          => ['course.manage'],
        'referral_code'        => ['referral.system'],
        'referral_list'        => ['referral.system'],
        'commission_list'      => ['referral.system'],
        'commission_withdraw'  => ['referral.system'],
        'commission_withdraw_list' => ['referral.system'],
        'homework_list'        => ['homework.student', 'homework.manage'],
        'homework_submit'      => ['homework.student'],
        'homework_chat'        => ['homework.student', 'homework.manage'],
        'homework_edit'        => ['homework.student'],
        'checkin_task_student' => ['checkin.student'],
        'checkin_record'       => ['checkin.student'],
        'points_shop'          => ['points.shop'],
        'points_record'        => ['points.shop'],
        // ---- R1-D5（批次 B）：积分管理域守卫补登（旧版 saas routes.php:20/46/47/50/51 挂 points.manage；
        //      三者非宫格项，不影响 AdminHomeController） ----
        'student_points_manage' => ['points.manage'],
        'point_product_edit'    => ['points.manage'],
        'points_presets_save'   => ['points.manage'],
        'message_list'         => ['message.system'],
        'message_detail'       => ['message.system'],
        'notice_student'       => ['notice.system'],
        'video_list'           => ['video.course'],
        'video_play'           => ['video.course'],
        'copybook_print_list'  => ['copybook.system'],
        'copybook_preview'     => ['copybook.system'],
        'copybook_view'        => ['copybook.system'],
        'copybook_download'    => ['copybook.system'],
        // ---- R1 批次 C：字帖域三 action（旧 saas/routes.php:64/65/68 挂 copybook.system） ----
        'copybook_edit'         => ['copybook.system'],
        'copybook_char_library' => ['copybook.system'],
        'copybook_upload'       => ['copybook.system'],
        // ---- P11e 内容运营域（F4：旧功能码映射，供 canAccessAction/dock 过滤） ----
        'poster_bg_list'       => ['cms.banner'],
        'poster_bg_edit'       => ['cms.banner'],
        'campus_poster'        => ['cms.banner'],
        'public_video_list'    => ['cms.video'],
        'public_video_edit'    => ['cms.video'],
        'notice_list'          => ['notice.system'],
        'page_content_manage'  => ['cms.page'],
        // ---- R1-D6 守卫对齐微批（2026-12-07）：功能码补登（以旧 saas/routes.php 为准；
        //      宫格+菜单两层同源生效，映射表见 docs/PARITY-R1.md §6.1 建议补登 diff） ----
        // b1 宫格项（18 项）
        'student_list' => ['student.manage'],
        'student_wx_guests' => ['student.manage'],
        'student_wx_bind' => ['student.manage'],
        'class_time_list' => ['course.manage'],
        'course_record' => ['course.record'],
        'course_record_add' => ['course.record'],
        'course_recharge' => ['course.recharge'],
        'checkin_task_list' => ['checkin.manage'],
        'homework_manage' => ['homework.manage'],
        'copybook_list' => ['copybook.system'],
        'points_list' => ['points.manage'],
        'point_product_list' => ['points.manage'],
        'teacher_list' => ['teacher.manage'],
        'income_stats' => ['stats.income'],
        'banner_list' => ['cms.banner'],
        'news_list' => ['cms.news'],
        'menu_list' => ['system.settings'],
        'system_settings' => ['system.settings'],
        // b2 非宫格项
        'student_detail' => ['student.manage'],
        'student_edit' => ['student.manage'],
        'student_delete' => ['student.manage'],
        'student_trash' => ['student.manage'],
        'student_restore' => ['student.manage'],
        'student_destroy' => ['student.manage'],
        'student_select_course' => ['student.manage'],
        'student_edit_schedule' => ['student.manage'],
        'student_course_time' => ['student.manage'],
        'student_set_validity' => ['student.manage'],
        'student_send_reminder' => ['student.manage'],
        'student_gift_hours' => ['student.finance'],
        'student_refund' => ['student.finance'],
        'assign_teachers' => ['student.manage'],
        'teacher_edit' => ['teacher.manage'],
        'tenant_qr' => ['system.settings'],
        'course_edit' => ['course.manage'],
        'course_delete' => ['course.manage'],
        'renewal_package_edit' => ['course.manage'],
        'renewal_package_delete' => ['course.manage'],
        'checkin_task_add' => ['checkin.manage'],
        'checkin_task_detail' => ['checkin.manage'],
        'checkin_student_records' => ['checkin.manage'],
        'homework_grade' => ['homework.manage'],
        'banner_edit' => ['cms.banner'],
        'news_edit' => ['cms.news'],
        'kindeditor_upload' => ['cms.news'],
        'campus_list' => ['campus.manage'],
        'campus_edit' => ['campus.manage'],
        'commission_settings' => ['referral.system'],        // R1-D4 复核定案：旧版实挂（routes.php:58）
        'commission_withdraw_review' => ['referral.system'], // 同上（routes.php:57）
        // 预登记（§6.1 b2：对应域未迁移，登记不生效无害，随批次 D 激活）
        'booking_form_list' => ['booking.system'],
        'booking_form_edit' => ['booking.system'],
        'booking_record_list' => ['booking.system'],
        'promoter_list' => ['promoter.system'],
        'promoter_home' => ['promoter.system'],
        'promoter_referrals' => ['promoter.system'],
        'promoter_commissions' => ['promoter.system'],
        // ---- DIFF 批次 A 补登（以旧 saas/routes.php 为准，不收紧不放宽）：
        //      upload_settings 旧挂 system.settings（routes.php:93）；
        //      promotion_details / promoter_logout 旧 routes.php 未列出 → 旧版即无码，
        //      保持不登记（canAccessAction 无码放行，同旧 requireActionFeature 语义） ----
        'upload_settings' => ['system.settings'],
        // 注：copybook_edit / copybook_char_library / copybook_upload 已由 R1 批次 C 登记于上方，去重不重登
    ];

    /** 套餐开通即可浏览（登录即可，无角色限制）——同旧 tenantBrowseActions */
    public const BROWSE_ACTIONS = ['course_list', 'referral_code', 'referral_list', 'commission_list', 'commission_withdraw', 'commission_withdraw_list'];

    public function name(): string
    {
        return 'portal';
    }

    public function register(Router $router): void
    {
        // 门户首页：公开（未登录可见首页壳，四宫格按登录态/套餐展示）
        $router->get('', [controllers\PortalController::class, 'home']);
        $router->get('/home', [controllers\PortalController::class, 'home']);
        // 登出：机构用户清 user 身份；mp web-view 内渲染 reLaunch 桥接页
        $router->get('/logout', [controllers\PortalController::class, 'logout']);
        // 管理后台首页（旧 pages/index.php 宫格）：老师/管理员可见
        $staff = Auth::requireRole(2, 3);
        $router->get('/admin-home', [controllers\AdminHomeController::class, 'index'], [$staff]);

        // ---- P10c 消息域（迁移自旧 pages/message_*.php + notice_*.php） ----
        $user = [static function (\App\Core\Request $req): void { Auth::requireUser($req); }];
        $student = [Auth::requireRole(1)];
        $msg = controllers\MessageController::class;
        $router->get('/message/list', [$msg, 'list'], $user);
        $router->post('/message/list', [$msg, 'list'], [...$user, Csrf::middleware()]);
        $router->get('/message/detail/{id}', [$msg, 'detail'], $user);
        $router->post('/message/detail/{id}', [$msg, 'detail'], [...$user, Csrf::middleware()]);
        $router->get('/notice/student', [$msg, 'noticeStudent'], $student);
        $router->get('/notice/popup', [$msg, 'noticePopup'], $student);
        $router->post('/notice/popup', [$msg, 'noticePopup'], [...$student, Csrf::middleware()]);

        // ---- P10d 个人中心（迁移自旧 pages/user_center.php + profile.php）----
        $uc = controllers\UserCenterController::class;
        $router->get('/user/center', [$uc, 'center'], $user);
        $router->post('/user/center', [$uc, 'center'], [...$user, Csrf::middleware()]);
        $router->get('/user/profile', [$uc, 'profile'], $user);
        $router->post('/user/profile', [$uc, 'profile'], [...$user, Csrf::middleware()]);

        // ---- P10d 课程视频（旧 video_list.php / video_play.php）----
        $vid = controllers\VideoController::class;
        $router->get('/video/list', [$vid, 'list'], $user);
        $router->get('/video/play/{id}', [$vid, 'play'], $student);
        $router->post('/video/play/{id}', [$vid, 'play'], [...$student, Csrf::middleware()]);

        // ---- P10d 公开页（旧 public_course_list / course_show / teacher_show / page_content / public_video_play）----
        // 公开访问：与 P10a news/portal 一致，不挂登录守卫 / FeatureGate；控制器内显式 tenant_id 过滤
        $pub = controllers\PublicPageController::class;
        $router->get('/public/course-list', [$pub, 'publicCourses']);
        $router->get('/public/course-show', [$pub, 'courseShow']);
        $router->get('/public/teacher-show', [$pub, 'teacherShow']);
        $router->get('/public/page/{key}', [$pub, 'pageContent']);
        $router->get('/public/video-play/{id}', [$pub, 'publicVideoPlay']);

        // ---- P11e 内容运营域（迁移自旧 poster_bg_* / campus_poster / notice_list /
        //      page_content_manage / public_video_*；F4：旧功能码 FeatureGate + requireRole(3)）----
        $cms = controllers\ContentAdminController::class;
        $bg = [Auth::requireRole(3), FeatureGate::middleware('cms.banner')];
        $videoGate = [Auth::requireRole(3), FeatureGate::middleware('cms.video')];
        $router->get('/poster-bg', [$cms, 'posterBgList'], $bg);
        $router->post('/poster-bg', [$cms, 'posterBgList'], [...$bg, Csrf::middleware()]);
        $router->get('/poster-bg/edit', [$cms, 'posterBgEdit'], $bg);
        $router->post('/poster-bg/edit', [$cms, 'posterBgEdit'], [...$bg, Csrf::middleware()]);
        $router->get('/poster-bg/edit/{id}', [$cms, 'posterBgEdit'], $bg);
        $router->post('/poster-bg/edit/{id}', [$cms, 'posterBgEdit'], [...$bg, Csrf::middleware()]);
        $router->get('/campus-poster', [$cms, 'campusPoster'], $bg);
        $router->post('/campus-poster', [$cms, 'campusPoster'], [...$bg, Csrf::middleware()]);
        $router->get('/videos', [$cms, 'videoList'], $videoGate);
        $router->post('/videos', [$cms, 'videoList'], [...$videoGate, Csrf::middleware()]);
        $router->get('/videos/edit', [$cms, 'videoEdit'], $videoGate);
        $router->post('/videos/edit', [$cms, 'videoEdit'], [...$videoGate, Csrf::middleware()]);
        $router->get('/videos/edit/{id}', [$cms, 'videoEdit'], $videoGate);
        $router->post('/videos/edit/{id}', [$cms, 'videoEdit'], [...$videoGate, Csrf::middleware()]);
        $noticeGate = [Auth::requireRole(3), FeatureGate::middleware("notice.system")];
        $router->get('/notices', [$cms, 'noticeList'], $noticeGate);
        $router->post('/notices', [$cms, 'noticeList'], [...$noticeGate, Csrf::middleware()]);
        $pageGate = [Auth::requireRole(3), FeatureGate::middleware("cms.page")];
        $router->get('/pages', [$cms, 'pageContentManage'], $pageGate);
        $router->post('/pages', [$cms, 'pageContentManage'], [...$pageGate, Csrf::middleware()]);
    }

    public function menu(): array
    {
        return []; // 学生门户不进后台导航
    }

    public function install(): void
    {
        // banners/news/public_videos/class_notices/messages/student_points/menus 等均为既有表
    }

    /** 当前链接生成上下文是否为机构管理端（管理员/老师），用于双角色 action 分流。 */
    private static function isStaffMenuContext(): bool
    {
        return Auth::hasRole(2) || Auth::hasRole(3);
    }

    /**
     * 旧 index.php?action=xxx 链接 → 新框架路由；未登记的 action 保持旧站 URL。
     * （等价旧 tenantMenuUrl；{id} 占位符由同名 query 参数填充）
     *
     * @param int|null $role 显式指定菜单所属角色（1 学员 / 2 老师 / 3 管理员）；
     *                       null 时取当前会话角色。菜单管理页需要按 tab 预览两端链接，
     *                       不能依赖当前登录者角色。
     */
    public static function menuUrl(string $href, ?int $role = null): string
    {
        if ($href === '' || preg_match('~^(https?:|mailto:|tel:|javascript:|#)~i', $href)) {
            return $href;
        }
        if (str_contains($href, '_r=') || str_contains($href, 'app=platform')) {
            return $href;
        }
        $hash = '';
        if (($hashPos = strpos($href, '#')) !== false) {
            $hash = substr($href, $hashPos);
            $href = substr($href, 0, $hashPos);
        }
        if (!str_starts_with($href, 'index.php?')) {
            return $href . $hash;
        }
        parse_str(substr($href, strlen('index.php?')), $params);
        $action = (string)($params['action'] ?? '');
        if ($action === '') {
            return $href . $hash;
        }
        if (!isset(self::ACTION_MAP[$action])) {
            // 未迁移：生成旧站链接（带 tenant 参数，会话互通），随批次推进逐个登记
            return TenantResolver::legacyUrl($action, $params) . $hash;
        }
        unset($params['action'], $params['app'], $params['tenant']);
        $path = self::ACTION_MAP[$action];
        // 管理端链接按角色落到规范路由（课程管理 → course），学员仍落选课页 course/list。
        // 与旧版同页双角色渲染一致，避免管理端底栏/宫格入口命中学员布局。
        $isStaff = $role !== null ? in_array($role, [2, 3], true) : self::isStaffMenuContext();
        if ($isStaff && isset(self::ADMIN_ACTION_MAP[$action])) {
            $path = self::ADMIN_ACTION_MAP[$action];
        }
        if (str_contains($path, '{')) {
            foreach ($params as $k => $v) {
                $path = str_replace('{' . $k . '}', (string)$v, $path);
                unset($params[$k]);
            }
        }
        return TenantResolver::url($path, $params) . $hash;
    }

    /** 当前请求对应的旧 action（供底栏 active 判定；等价旧 $_GET['action']） */
    public static function currentAction(): string
    {
        $r = (string)($_GET['_r'] ?? '');
        if ($r === '') {
            return 'index';
        }
        // 管理宫格（portal/admin-home）归并 home：管理端底栏「首页」已指向宫格（用户裁定
        // 内部统一，不随旧版进学员门户），宫格页须高亮「首页」（旧 index 归并弃用）
        if ($r === 'portal/admin-home') {
            return 'home';
        }
        // E1 修复：CoursePlugin 根路由（/，CourseController::index 渲染 course::list 管理页）
        // 即旧 action=course_list 的管理端页面，归并之（其余插件根路由已由 ACTION_MAP 精确覆盖）
        if ($r === 'course') {
            return 'course_list';
        }
        // E1 修复：先精确匹配（无占位符路由），再按占位符路由的「{ 前缀」最长匹配。
        // 旧纯前缀匹配会把 course/mine/5（my_course_detail）吞并为 my_courses 等，
        // 与旧版 strpos(menuUrl,'action='.raw action) 的详情页不高亮行为不一致。
        foreach (self::ACTION_MAP as $action => $path) {
            if (!str_contains((string)$path, '{') && rtrim((string)$path, '/') === $r) {
                return $action;
            }
        }
        $best = '';
        $bestLen = -1;
        foreach (self::ACTION_MAP as $action => $path) {
            if (!str_contains((string)$path, '{')) {
                continue;
            }
            $prefix = substr((string)$path, 0, (int)strpos((string)$path, '{'));
            if ($prefix !== '' && str_starts_with($r, $prefix) && strlen($prefix) > $bestLen) {
                $best = $action;
                $bestLen = strlen($prefix);
            }
        }
        if ($best !== '') {
            return $best;
        }
        foreach (self::ACTION_MAP as $action => $path) {
            $path = preg_replace('/\{[^}]+\}/', '', (string)$path);
            $path = rtrim((string)$path, '/');
            if ($path !== '' && str_starts_with($r, $path)) {
                return $action;
            }
        }
        return '';
    }

    /** 底栏 active（等价旧 resolveFooterActive：详情页归并到列表页 key） */
    public static function footerActive(string $activePage = ''): string
    {
        if ($activePage !== '') {
            return $activePage;
        }
        $map = [
            'index' => 'home', 'home' => 'home',
            'my_courses' => 'my_courses', 'my_course_detail' => 'my_courses',
            'homework_list' => 'homework', 'homework_submit' => 'homework',
            'homework_chat' => 'homework', 'homework_edit' => 'homework',
            'checkin_task_student' => 'checkin', 'checkin_task_detail' => 'checkin', 'checkin_record' => 'checkin',
            'user_center' => 'user_center', 'profile' => 'user_center',
            'copybook_print_list' => 'user_center', 'copybook_preview' => 'user_center',
        ];
        return $map[self::currentAction()] ?? '';
    }

    /** 管理端底栏 active（旧 resolveAdminFooterActive 逐行移植：modules/functions.php:3160-3240） */
    public static function adminFooterActive(string $activePage = ''): string
    {
        $aliases = [
            'user_center' => 'profile',
            'profile' => 'profile',
            'course' => 'courses',
            'courses' => 'courses',
        ];
        if ($activePage !== '') {
            return $aliases[$activePage] ?? $activePage;
        }

        $action = self::currentAction();
        // E1 修复：旧版映射表逐行移植（此前为近似启发式，缺 course_edit / banner_list /
        // news_list / teacher_list→home 等归并，且 menu_list/system_settings 误归 settings）。
        // 注意：'index' 旧版即不在表内（管理设置页不高亮底栏，pages/index.php:1193-1194 显式置空）。
        $map = [
            'home' => 'home',
            'menu_list' => 'profile',
            'system_settings' => 'profile',
            'upload_settings' => 'profile',
            'student_list' => 'students',
            'student_detail' => 'students',
            'student_edit' => 'students',
            'student_trash' => 'students',
            'student_course_time' => 'students',
            'student_select_course' => 'students',
            'student_edit_schedule' => 'students',
            'student_set_validity' => 'students',
            'student_send_reminder' => 'students',
            'student_gift_hours' => 'students',
            'student_refund' => 'students',
            'student_points_manage' => 'students',
            'student_wx_bind' => 'students',
            'student_wx_guests' => 'students',
            'assign_teachers' => 'students',
            'course_list' => 'courses',
            'course_edit' => 'courses',
            'course_record' => 'courses',
            'course_record_add' => 'courses',
            'course_recharge' => 'courses',
            'class_time_list' => 'courses',
            'edit_class_time' => 'courses',
            'select_course_time' => 'courses',
            'homework_manage' => 'teaching',
            'homework_grade' => 'teaching',
            'homework_edit' => 'teaching',
            'homework_chat' => 'teaching',
            'checkin_task_list' => 'teaching',
            'checkin_task_add' => 'teaching',
            'checkin_task_detail' => 'teaching',
            'checkin_record' => 'teaching',
            'checkin_student_records' => 'teaching',
            'message_list' => 'messages',
            'message_detail' => 'messages',
            'notice_list' => 'teaching',
            'banner_list' => 'home',
            'banner_edit' => 'home',
            'poster_bg_list' => 'home',
            'poster_bg_edit' => 'home',
            'campus_poster' => 'home',
            'news_list' => 'home',
            'news_edit' => 'home',
            'public_video_list' => 'home',
            'public_video_edit' => 'home',
            'page_content_manage' => 'home',
            'kindeditor_upload' => 'home',
            'teacher_list' => 'home',
            'teacher_edit' => 'home',
            'points_list' => 'home',
            'point_product_list' => 'home',
            'point_product_edit' => 'home',
            'income_stats' => 'home',
            'promoter_list' => 'home',
            'commission_settings' => 'home',
            'copybook_list' => 'home',
            'copybook_edit' => 'home',
            'copybook_char_library' => 'home',
            'copybook_preview' => 'home',
            'profile' => 'profile',
            'user_center' => 'profile',
        ];

        return $map[$action] ?? '';
    }

    /** action 门控（等价旧 FeatureGate::canAccessAction：无码放行；browse 类登录+套餐即可） */
    public static function canAccessAction(string $action): bool
    {
        $codes = self::ACTION_FEATURES[$action] ?? null;
        if (!$codes) {
            return true;
        }
        if (in_array($action, self::BROWSE_ACTIONS, true)
            && \App\Auth\Auth::isUserLoggedIn()
            && FeatureGate::tenantHasFeature($codes[0])) {
            return true;
        }
        foreach ($codes as $code) {
            if ($code !== '' && FeatureGate::hasFeature($code)) {
                return true;
            }
        }
        return false;
    }
}
