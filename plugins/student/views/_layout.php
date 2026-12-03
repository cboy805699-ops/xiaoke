<?php
/**
 * 学员管理后台布局（P11b 建立；P11f 决策 G5 起统一委托 portal 的 admin 骨架）。
 * 保留 student_admin_* 三个函数作为兼容别名——P11b/P11c 的 18 个视图无需改动，
 * 同时自动获得 P11f 统一导航与样式。
 */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

if (!function_exists('student_admin_header')) {
    function student_admin_header(string $title, string $backUrl = ''): void
    {
        admin_layout_header($title, '教务', $backUrl);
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
