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
    return '/assets/portal/css/admin.css?v=20261208r3';
}

/** 图标字体（管理宫格与新版列表均使用 fa-solid 图标） */
function admin_layout_icon_css(): string
{
    return '/assets/portal/css/fontawesome/css/all.min.css';
}

/** 两端共用的底部导航样式（管理端 / 学员端唯一视觉源） */
function admin_layout_footer_css(): string
{
    return '/assets/portal/css/footer-nav.css?v=20261207';
}

/** 当前登录用户展示名（导航右侧；未登录返回空串） */
function admin_layout_user(): string
{
    $u = \App\Auth\Auth::user();
    return $u !== null ? (string)($u['real_name'] ?: $u['username'] ?? '') : '';
}

/** 顶部导航（R3-0A 还原旧 templates/admin_header.php:29-152：蓝紫渐变 + 36px 圆形 logo +
 *  机构/校区名（可点切换）+ 消息铃铛弹窗 + 管理设置下拉；数据全部走新框架
 *  PortalService / MessageService / PortalPlugin::ACTION_MAP，禁止 include 旧模板） */
function admin_layout_topbar(): void
{
    $e = 'htmlspecialchars';
    $user = admin_layout_user();
    $uid = (int)\App\Auth\Session::get('user_id', 0);
    $role = (int)\App\Auth\Session::get('role', 0);
    $unread = \Plugin\portal\PortalService::unreadMessageCount();
    $campus = \Plugin\portal\PortalService::campusDisplay();
    $siteName = \Plugin\portal\PortalService::siteName();
    $campusId = (int)($campus['id'] ?? -1);
    $campusName = (string)($campus['name'] ?? '');
    // 无 getSwitchableCampuses 等价数据：仅当前校区 id>0 时提供下拉（全部校区 + 当前校区 + 校区管理）
    $switchable = $campus !== null && $campusId > 0;

    echo '<div class="header admin-header student-header">';
    // 左区：36px 圆形头像 + 机构名/校区名
    echo '<div class="logo-box user-identity-box"><div class="logo user-identity-avatar">';
    $logoImg = \Plugin\portal\PortalService::siteLogo();
    if ($logoImg !== '') {
        echo '<img src="' . $e($logoImg, ENT_QUOTES, 'UTF-8') . '" alt="">';
    } else {
        echo $e($user !== '' ? mb_substr($user, 0, 1) : '销', ENT_QUOTES, 'UTF-8');
    }
    echo '</div><div class="logo-text-wrap logo-text-wrap--inline user-identity-text">';
    if ($campus !== null) {
        if ($switchable) {
            echo '<div class="school-title-row">'
                . '<button type="button" class="school-name user-identity-campus-title campus-name-trigger"'
                . ' onclick="event.stopPropagation(); toggleCampusMenu();" aria-haspopup="true"'
                . ' aria-label="切换校区：' . $e($campusName, ENT_QUOTES, 'UTF-8') . '"'
                . ' title="' . $e($campusName, ENT_QUOTES, 'UTF-8') . '">'
                . '<i class="fa-solid fa-location-dot"></i>'
                . '<span class="campus-name-text">' . $e($campusName, ENT_QUOTES, 'UTF-8') . '</span>'
                . '</button></div>';
        } else {
            echo '<div class="school-title-row"><div class="school-name user-identity-campus-title"'
                . ' title="' . $e($campusName, ENT_QUOTES, 'UTF-8') . '">'
                . '<i class="fa-solid fa-location-dot"></i>'
                . '<span class="campus-name-text">' . $e($campusName, ENT_QUOTES, 'UTF-8') . '</span></div></div>';
        }
    } else {
        // 无校区数据时退回机构名（保证左区文本非空）
        echo '<div class="school-title-row"><div class="school-name user-identity-campus-title"'
            . ' title="' . $e($siteName, ENT_QUOTES, 'UTF-8') . '">'
            . '<i class="fa-solid fa-location-dot"></i>'
            . '<span class="campus-name-text">' . $e($siteName, ENT_QUOTES, 'UTF-8') . '</span></div></div>';
    }
    if ($switchable) {
        $switchUrl = static function (int $id) use ($e): string {
            return $e(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=campus_switch&id=' . $id . '&return=index'), ENT_QUOTES, 'UTF-8');
        };
        echo '<div class="campus-switcher-menu campus-switcher-menu--under-title" id="campusSwitcherMenu">'
            . '<a href="' . $switchUrl(0) . '" class="campus-switcher-item"><i class="fa-solid fa-building-columns"></i> 全部校区</a>'
            . '<a href="' . $switchUrl($campusId) . '" class="campus-switcher-item is-active">'
            . '<i class="fa-solid fa-' . ((int)$campus['is_head'] === 1 ? 'star' : 'map-pin') . '"></i> '
            . $e($campusName, ENT_QUOTES, 'UTF-8') . '</a>';
        if (\Plugin\portal\PortalPlugin::canAccessAction('campus_list')) {
            echo '<div class="campus-switcher-divider"></div>'
                . '<a href="' . $e(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=campus_list'), ENT_QUOTES, 'UTF-8') . '"'
                . ' class="campus-switcher-item campus-switcher-manage"><i class="fa-solid fa-gear"></i> 校区管理</a>';
        }
        echo '</div>';
    }
    echo '</div></div>';
    // 右区：消息铃铛 + 弹窗
    echo '<div class="header-right"><div class="msg-popup-wrap admin-msg-popup-wrap">'
        . '<button type="button" class="header-icon-btn admin-msg-btn msg-circle-btn" title="消息" aria-label="消息" onclick="toggleMsgPopup()">'
        . '<i class="fa-solid fa-bell"></i>'
        . '<span class="msg-badge' . ($unread > 0 ? ' active' : '') . '"></span></button>'
        . '<div class="msg-popup" id="msgPopup"><div class="msg-popup-header">'
        . '<span class="msg-popup-title">最新消息</span>'
        . '<button type="button" class="msg-popup-close" onclick="closeMsgPopup()">×</button></div>'
        . '<div class="msg-popup-body">';
    $recent = [];
    if ($uid > 0) {
        try {
            $recent = \Plugin\portal\MessageService::list($uid, 0, 1, 5)['rows'] ?? [];
        } catch (\Throwable $e2) {
            $recent = [];
        }
    }
    if ($recent === []) {
        echo '<div class="msg-empty">暂无消息</div>';
    } else {
        foreach ($recent as $msg) {
            $detail = \Plugin\portal\PortalPlugin::menuUrl('index.php?action=message_detail&id=' . (int)$msg['id']);
            echo '<div class="msg-item" onclick="location.href=\'' . $e($detail, ENT_QUOTES, 'UTF-8') . '\'">'
                . '<div class="msg-item-title">'
                . ((int)($msg['is_read'] ?? 1) === 0 ? '<span class="msg-item-new"></span>' : '')
                . $e((string)$msg['title'], ENT_QUOTES, 'UTF-8') . '</div>'
                . '<div class="msg-item-time">'
                . $e(\Plugin\portal\PortalService::formatDate((string)($msg['created_at'] ?? '')), ENT_QUOTES, 'UTF-8')
                . '</div></div>';
        }
    }
    echo '</div><div class="msg-popup-footer"><a href="'
        . $e(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=message_list'), ENT_QUOTES, 'UTF-8')
        . '">查看全部</a></div></div></div>';
    // 右区：管理设置下拉（5 项，经 ACTION_MAP 映射）
    $roleName = [3 => '管理员', 2 => '老师', 1 => '学员'][$role] ?? '用户';
    echo '<div class="admin-manage-wrap">'
        . '<button type="button" class="header-icon-btn admin-menu-btn" id="adminMenuBtn" title="管理" aria-label="管理"'
        . ' aria-haspopup="true" aria-expanded="false"><i class="fa-solid fa-sliders"></i></button>'
        . '<div class="user-popup admin-user-popup" id="userPopupAdmin"><div class="user-popup-header"><div class="user-popup-user">'
        . '<div class="user-popup-name">' . $e($user !== '' ? $user : '用户', ENT_QUOTES, 'UTF-8') . '</div>'
        . '<div class="user-popup-role">' . $e($roleName, ENT_QUOTES, 'UTF-8') . '</div>';
    if ($campus !== null) {
        echo '<div class="user-popup-campus"><i class="fa-solid fa-location-dot"></i>当前查看：'
            . $e($campusName, ENT_QUOTES, 'UTF-8') . '</div>';
    }
    echo '</div><button type="button" class="user-popup-close" onclick="closeUserPopupAdmin()" aria-label="关闭">×</button></div>'
        . '<div class="user-popup-body">';
    $menuItems = [
        ['index.php?action=index', 'fa-sliders', '管理设置'],
        ['index.php?action=message_list', 'fa-bell', '消息中心' . ($unread > 0 ? '（' . $unread . '）' : '')],
        ['index.php?action=user_center', 'fa-user', '个人中心'],
        ['index.php?action=profile#change-password', 'fa-key', '修改密码'],
    ];
    foreach ($menuItems as [$href, $icon, $label]) {
        echo '<a href="' . $e(\Plugin\portal\PortalPlugin::menuUrl($href), ENT_QUOTES, 'UTF-8') . '" class="user-popup-menu-item">'
            . '<i class="fa-solid ' . $icon . '"></i><span>' . $e($label, ENT_QUOTES, 'UTF-8') . '</span></a>';
    }
    echo '<div class="user-popup-divider"></div>'
        . '<a href="' . $e(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=logout'), ENT_QUOTES, 'UTF-8') . '" class="user-popup-menu-item logout">'
        . '<i class="fa-solid fa-right-from-bracket"></i><span>退出</span></a>'
        . '</div></div></div></div>';
    // 顶栏 JS（admin_header.php:363-409 成对移植 + 消息弹窗开合；document.click 互斥）
    $js = <<<'JS'
(function () {
    var btn = document.getElementById('adminMenuBtn');
    var popup = document.getElementById('userPopupAdmin');
    if (btn && popup) {
        function setOpen(open) {
            popup.classList.toggle('active', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (typeof closeMsgPopup === 'function') closeMsgPopup();
            setOpen(!popup.classList.contains('active'));
        });
        document.addEventListener('click', function (e) {
            if (!popup.classList.contains('active')) return;
            if (btn.contains(e.target) || popup.contains(e.target)) return;
            setOpen(false);
        });
        window.toggleUserPopupAdmin = function () {
            setOpen(!popup.classList.contains('active'));
        };
        window.closeUserPopupAdmin = function () {
            setOpen(false);
        };
    }
})();
function closeMsgPopup() {
    var popup = document.getElementById('msgPopup');
    if (popup) popup.classList.remove('active');
}
function toggleMsgPopup() {
    var popup = document.getElementById('msgPopup');
    if (!popup) return;
    var adminPopup = document.getElementById('userPopupAdmin');
    if (adminPopup) adminPopup.classList.remove('active');
    closeCampusMenu();
    popup.classList.toggle('active', !popup.classList.contains('active'));
}
function closeCampusMenu() {
    var menu = document.getElementById('campusSwitcherMenu');
    var wrap = document.querySelector('.admin-header .logo-text-wrap');
    if (menu) menu.classList.remove('is-open');
    if (wrap) wrap.classList.remove('is-campus-open');
}
function toggleCampusMenu() {
    var menu = document.getElementById('campusSwitcherMenu');
    var wrap = document.querySelector('.admin-header .logo-text-wrap');
    if (!menu) return;
    if (typeof closeMsgPopup === 'function') closeMsgPopup();
    var adminPopup = document.getElementById('userPopupAdmin');
    if (adminPopup) adminPopup.classList.remove('active');
    menu.classList.toggle('is-open');
    if (wrap) wrap.classList.toggle('is-campus-open', menu.classList.contains('is-open'));
}
document.addEventListener('click', function (e) {
    var wrap = document.querySelector('.admin-header .logo-text-wrap');
    var menu = document.getElementById('campusSwitcherMenu');
    if (wrap && menu && menu.classList.contains('is-open') && !wrap.contains(e.target)) {
        closeCampusMenu();
    }
    var msgWrap = document.querySelector('.admin-msg-popup-wrap');
    var msgPopup = document.getElementById('msgPopup');
    if (msgPopup && msgPopup.classList.contains('active') && msgWrap && !msgWrap.contains(e.target)) {
        closeMsgPopup();
    }
});
JS;
    echo '<script>' . $js . '</script>';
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
    echo '<nav class="xk-footer-nav footer-nav admin-footer-nav">';
    foreach ($menus as $m) {
        $key = (string)($m['key'] ?? '');
        $isActive = $key !== '' && $key === $activeKey;
        echo '<a href="' . htmlspecialchars((string)$m['url'], ENT_QUOTES, 'UTF-8') . '"'
            . ' class="xk-footer-item footer-item' . ($isActive ? ' is-active active' : '') . '">';
        if ($key === 'messages' && $unread > 0) {
            echo '<span class="xk-footer-dot footer-msg-dot"></span>';
        }
        echo '<i class="' . htmlspecialchars((string)$m['icon'], ENT_QUOTES, 'UTF-8') . '"></i>'
            . '<span>' . htmlspecialchars((string)$m['name'], ENT_QUOTES, 'UTF-8') . '</span></a>';
    }
    echo '</nav>';
}

/**
 * 学员端菜单底栏（旧 useStudentNav 分支）：与学员门户共用菜单数据和高亮规则，
 * 供仍是简版骨架的学员页（我的作业 / 打卡等）使用，避免误显管理端 5 宫格。
 * 视觉由 footer-nav.css 统一，与管理端底栏完全一致。
 */
function admin_layout_student_footer_nav(): void
{
    $menus = \Plugin\portal\PortalService::footerMenus();
    if ($menus === []) {
        return;
    }
    $currentAction = \Plugin\portal\PortalPlugin::currentAction();
    echo '<nav class="xk-footer-nav footer-nav">';
    foreach ($menus as $m) {
        $action = \Plugin\portal\PortalService::footerMenuAction((string)$m['url']);
        $isActive = $action !== '' && $action === $currentAction;
        echo '<a href="' . htmlspecialchars((string)$m['url'], ENT_QUOTES, 'UTF-8') . '"'
            . ' class="xk-footer-item footer-item' . ($isActive ? ' is-active active' : '') . '">'
            . '<i class="' . htmlspecialchars((string)$m['icon'], ENT_QUOTES, 'UTF-8') . '"></i>'
            . '<span>' . htmlspecialchars((string)$m['name'], ENT_QUOTES, 'UTF-8') . '</span></a>';
    }
    echo '</nav>';
}

/** 旧简版页在 body 内调用：注入样式、身份条与底部导航 */
function admin_layout_nav(string $group = '教务', bool $studentNav = false): void
{
    echo '<link rel="stylesheet" href="' . admin_layout_css() . '">'
        . '<link rel="stylesheet" href="' . admin_layout_icon_css() . '">'
        . '<link rel="stylesheet" href="' . admin_layout_footer_css() . '">'
        // 简版页 body 已生成：补挂 admin-backend 作用域，使顶栏/宫格规则生效
        . '<script>document.body.classList.add(\'admin-backend\');</script>';
    admin_layout_topbar();
    if ($studentNav) {
        admin_layout_student_footer_nav();
    } else {
        admin_layout_footer_nav();
    }
}

if (!function_exists('admin_layout_header')) {
    /**
     * @param bool $showHead 新版页面自带操作区页头时传 false，避免双重标题；
     *                       历史页面保持默认 true。
     * @param string $extraCss 可选页面专属样式地址（留空时不输出，既有调用零影响）
     */
    function admin_layout_header(string $title, string $group = '教务', string $backUrl = '', bool $showHead = true, string $extraCss = ''): void
    {
        $e = 'htmlspecialchars';
        echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $e($title) . ' - ' . $e(\Plugin\portal\PortalService::siteName(), ENT_QUOTES, 'UTF-8') . '</title>'
            . '<link rel="stylesheet" href="' . admin_layout_css() . '">'
            . '<link rel="stylesheet" href="' . admin_layout_icon_css() . '">'
            . '<link rel="stylesheet" href="' . admin_layout_footer_css() . '">'
            . ($extraCss !== '' ? '<link rel="stylesheet" href="' . $e($extraCss, ENT_QUOTES, 'UTF-8') . '">' : '')
            . '</head><body class="admin-backend">';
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
