<?php
/**
 * 学员管理后台布局（P11b 建立；P11f 决策 G5 起统一委托 portal 的 admin 骨架）。
 * 保留 student_admin_* 三个函数作为兼容别名——P11b/P11c 的 18 个视图无需改动，
 * 同时自动获得 P11f 统一导航与样式。
 */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

if (!function_exists('student_admin_header')) {
    /** R3-3 起第 3 参支持页级 CSS（旧 css/pages/*.css 拷贝至 assets/portal/css/pages/）；
     *  传 CSS 的页头改由视图自渲染旧版 page-title-box（showHead=false，对齐 R3-1 list.php 先例）；
     *  未传 CSS 的旧调用方（course/class_times、course/renewal_edit）保持原 xk-page-head 行为不变。 */
    function student_admin_header(string $title, string $backUrl = '', string $extraCss = ''): void
    {
        admin_layout_header($title, '教务', $backUrl, $extraCss === '', $extraCss);
    }

    function student_admin_footer(): void
    {
        admin_layout_footer();
    }

    /** 渲染 flash 消息（旧 setFlashMessage 语义） */
    function student_admin_flash(?array $flash): void
    {
        admin_layout_flash($flash);
    }
}
