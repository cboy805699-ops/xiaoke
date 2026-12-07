<?php
/**
 * 教务后台统一布局骨架（P11f · 决策 G5；UI 重设计 2026-12 接入设计系统）。
 * 新页直接调用 admin_layout_header/footer/flash；旧 P3–P6 简版页通过
 * student_admin_* 兼容别名（见 plugins/student/views/_layout.php）平滑接入。
 * 仅统一视觉与导航，页面行为契约不变；旧 class（.panel/.flash/.tag 等）
 * 在 admin.css 中保留同名规则，历史视图零改动即获新视觉。
 */

/** 设计系统样式表地址（带时间戳防缓存） */
function admin_layout_css(): string
{
    return '/assets/portal/css/admin.css?v=20261207';
}

/** 图标字体（管理宫格与新版列表均使用 fa-solid 图标） */
function admin_layout_icon_css(): string
{
    return '/assets/portal/css/fontawesome/css/all.min.css';
}

/** 当前登录用户展示名（导航右侧；未登录返回空串） */
function admin_layout_user(): string
{
    $u = \App\Auth\Auth::user();
    return $u !== null ? (string)($u['real_name'] ?: $u['username'] ?? '') : '';
}

/** 后台导航数据（单一来源，header 与 nav 共用） */
function admin_layout_nav_data(): array
{
    return [
        '教务' => [
            ['学生管理', \App\Tenant\TenantResolver::url('student')],
            ['课程管理', \App\Tenant\TenantResolver::url('course')],
            ['消课记录', \App\Tenant\TenantResolver::url('course/records')],
            ['上课时间', \App\Tenant\TenantResolver::url('course/class-times')],
        ],
        '系统' => [
            ['系统设置', \App\Tenant\TenantResolver::url('system/settings')],
            ['菜单管理', \App\Tenant\TenantResolver::url('system/menus')],
            ['老师管理', \App\Tenant\TenantResolver::url('system/teachers')],
            ['收入统计', \App\Tenant\TenantResolver::url('system/income')],
            ['订阅消息', \App\Tenant\TenantResolver::url('system/subscribe')],
            ['校区管理', \App\Tenant\TenantResolver::url('system/campus')],
        ],
        '内容' => [
            ['轮播管理', \App\Tenant\TenantResolver::url('banner')],
            ['新闻管理', \App\Tenant\TenantResolver::url('news')],
            ['海报背景', \App\Tenant\TenantResolver::url('portal/poster-bg')],
            ['招生海报', \App\Tenant\TenantResolver::url('portal/campus-poster')],
            ['班级通知', \App\Tenant\TenantResolver::url('portal/notices')],
            ['单页管理', \App\Tenant\TenantResolver::url('portal/pages')],
            ['公开课程', \App\Tenant\TenantResolver::url('portal/videos')],
        ],
    ];
}

/** 渲染导航条（旧简版页在 body 内调用；自动注入设计系统样式表） */
function admin_layout_nav(string $group = '教务'): void
{
    $e = 'htmlspecialchars';
    echo '<link rel="stylesheet" href="' . admin_layout_css() . '">'
        . '<link rel="stylesheet" href="' . admin_layout_icon_css() . '">';
    echo '<header class="xk-nav"><span class="xk-nav-brand"><span class="xk-nav-logo">销</span>销课云</span>';
    foreach (admin_layout_nav_data() as $g => $items) {
        echo '<span class="xk-nav-group">' . $e($g) . '</span>';
        foreach ($items as $item) {
            echo '<a class="xk-nav-link" href="' . $e($item[1]) . '">' . $e($item[0]) . '</a>';
        }
    }
    $user = admin_layout_user();
    if ($user !== '') {
        echo '<span class="xk-nav-right"><span class="xk-nav-user">' . $e($user) . '</span></span>';
    }
    echo '</header>';
}

if (!function_exists('admin_layout_header')) {
    /**
     * @param bool $showHead 新版页面自带操作区页头时传 false，避免双重标题；
     *                       历史页面保持默认 true。
     */
    function admin_layout_header(string $title, string $group = '教务', string $backUrl = '', bool $showHead = true): void
    {
        $e = 'htmlspecialchars';
        echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $e($title) . ' · 销课云 v2</title>'
            . '<link rel="stylesheet" href="' . admin_layout_css() . '">'
            . '<link rel="stylesheet" href="' . admin_layout_icon_css() . '">'
            . '</head><body>';
        echo '<header class="xk-nav"><span class="xk-nav-brand"><span class="xk-nav-logo">销</span>销课云</span>';
        foreach (admin_layout_nav_data() as $g => $items) {
            echo '<span class="xk-nav-group">' . $e($g) . '</span>';
            foreach ($items as $item) {
                echo '<a class="xk-nav-link" href="' . $e($item[1]) . '">' . $e($item[0]) . '</a>';
            }
        }
        $user = admin_layout_user();
        if ($user !== '') {
            echo '<span class="xk-nav-right"><span class="xk-nav-user">' . $e($user) . '</span></span>';
        }
        echo '</header><div class="xk-wrap">';
        if ($showHead) {
            echo '<div class="xk-page-head"><h1>' . $e($title) . ' <span class="xk-tag">' . $e($group) . '</span>'
                . ($backUrl !== '' ? '<a class="xk-link-btn" href="' . $e($backUrl) . '">← 返回</a>' : '')
                . '</h1></div>';
        }
    }

    function admin_layout_footer(): void
    {
        echo '</div></body></html>';
    }

    /** 渲染 flash（与旧 setFlashMessage/getFlashMessage 同 session 键） */
    function admin_layout_flash(?array $flash): void
    {
        if ($flash === null) {
            return;
        }
        $cls = ($flash['type'] ?? '') === 'success' ? 'success' : 'error';
        echo '<div class="xk-flash ' . $cls . '">'
            . htmlspecialchars((string)($flash['message'] ?? ''), ENT_QUOTES, 'UTF-8') . '</div>';
    }
}
