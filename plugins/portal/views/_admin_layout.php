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
    return '/assets/portal/css/admin.css?v=20261207b';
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

/** 顶部身份条（对齐旧 admin_header：只展示品牌/用户，不放导航链接） */
function admin_layout_topbar(): void
{
    $user = admin_layout_user();
    echo '<header class="xk-topbar"><span class="xk-topbar-brand">'
        . '<span class="xk-topbar-logo">销</span>销课云</span>';
    if ($user !== '') {
        echo '<span class="xk-topbar-user"><i class="fa-regular fa-circle-user"></i>'
            . htmlspecialchars($user, ENT_QUOTES, 'UTF-8') . '</span>';
    }
    echo '</header>';
}

/** 管理端底部导航（对齐旧 templates/admin_footer.php：menus.role_type=2） */
function admin_layout_footer_nav(): void
{
    $menus = \Plugin\portal\PortalService::adminFooterMenus();
    if ($menus === []) {
        return;
    }
    $activeKey = \Plugin\portal\PortalPlugin::adminFooterActive();
    $unread = 0;
    foreach ($menus as $m) {
        if (($m['key'] ?? '') === 'messages') {
            $unread = \Plugin\portal\PortalService::unreadMessageCount();
            break;
        }
    }
    echo '<nav class="xk-footer-nav">';
    foreach ($menus as $m) {
        $key = (string)($m['key'] ?? '');
        $isActive = $key !== '' && $key === $activeKey;
        echo '<a href="' . htmlspecialchars((string)$m['url'], ENT_QUOTES, 'UTF-8') . '"'
            . ' class="xk-footer-item' . ($isActive ? ' is-active' : '') . '">';
        if ($key === 'messages' && $unread > 0) {
            echo '<span class="xk-footer-dot"></span>';
        }
        echo '<i class="' . htmlspecialchars((string)$m['icon'], ENT_QUOTES, 'UTF-8') . '"></i>'
            . '<span>' . htmlspecialchars((string)$m['name'], ENT_QUOTES, 'UTF-8') . '</span></a>';
    }
    echo '</nav>';
}

/** 旧简版页在 body 内调用：注入样式、身份条与底部导航 */
function admin_layout_nav(string $group = '教务'): void
{
    echo '<link rel="stylesheet" href="' . admin_layout_css() . '">'
        . '<link rel="stylesheet" href="' . admin_layout_icon_css() . '">';
    admin_layout_topbar();
    admin_layout_footer_nav();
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
        admin_layout_topbar();
        echo '<div class="xk-wrap">';
        if ($showHead) {
            echo '<div class="xk-page-head"><h1>' . $e($title) . ' <span class="xk-tag">' . $e($group) . '</span>'
                . ($backUrl !== '' ? '<a class="xk-link-btn" href="' . $e($backUrl) . '">← 返回</a>' : '')
                . '</h1></div>';
        }
    }

    function admin_layout_footer(): void
    {
        admin_layout_footer_nav();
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
