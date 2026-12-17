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
    return '/assets/portal/css/admin.css?v=20261216d';
}

/** 皮肤注入（skin 插件）：当前租户 ui_skin 非 default 时返回 <style id="xk-skin">，
 *  须紧跟 admin.css 之后输出（:root 覆盖官方 token，天然全局生效含 body.admin-backend） */
function admin_layout_skin(): string
{
    return class_exists(\Plugin\skin\Skins::class) ? \Plugin\skin\Skins::styleTag() : '';
}

/** 图标字体（管理宫格与新版列表均使用 fa-solid 图标） */
function admin_layout_icon_css(): string
{
    return '/assets/portal/css/fontawesome/css/all.min.css';
}

/** 两端共用的底部导航样式（管理端 / 学员端唯一视觉源） */
function admin_layout_footer_css(): string
{
    return '/assets/portal/css/footer-nav.css?v=20261211ab';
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
    // 阶段1 多校区隔离：切换器按权限渲染。总校长=全部校区+所有校区；分校校长=仅本校（无全部校区项）
    $switchList = ($role === 3) ? \Plugin\system\SystemService::switchableCampuses() : [];
    $mayViewAll = ($role === 3) && \Plugin\system\SystemService::adminMayViewAll($uid);
    // 只有 1 个校区时无需切换（保持单校区现状：顶栏显示静态校区名）；多校区才出现切换菜单
    $switchable = ($role === 3) && count($switchList) > 1;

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
        echo '<div class="campus-switcher-menu campus-switcher-menu--under-title" id="campusSwitcherMenu">';
        // 总校长才有「全部校区」项；分校校长列表只含本校
        if ($mayViewAll) {
            echo '<a href="' . $switchUrl(0) . '" class="campus-switcher-item'
                . ($campusId === 0 ? ' is-active' : '') . '"><i class="fa-solid fa-building-columns"></i> 全部校区</a>';
        }
        foreach ($switchList as $cc) {
            $active = ($campusId === (int)$cc['id']);
            echo '<a href="' . $switchUrl((int)$cc['id']) . '" class="campus-switcher-item'
                . ($active ? ' is-active' : '') . '"><i class="fa-solid fa-'
                . ((int)$cc['is_head'] === 1 ? 'star' : 'map-pin') . '"></i> '
                . $e((string)$cc['name'], ENT_QUOTES, 'UTF-8') . '</a>';
        }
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
    if ($role === 3) { // 界面皮肤仅管理员（skin/manage 由 SkinController requireRole(3) 守卫）
        $menuItems[] = ['index.php?action=skin_manage', 'fa-palette', '界面皮肤'];
    }
    foreach ($menuItems as [$href, $icon, $label]) {
        echo '<a href="' . $e(\Plugin\portal\PortalPlugin::menuUrl($href), ENT_QUOTES, 'UTF-8') . '" class="user-popup-menu-item">'
            . '<i class="fa-solid ' . $icon . '"></i><span>' . $e($label, ENT_QUOTES, 'UTF-8') . '</span></a>';
    }
    echo '<div class="user-popup-divider"></div>'
        . '<a href="' . $e(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=logout'), ENT_QUOTES, 'UTF-8') . '" class="user-popup-menu-item logout">'
        . '<i class="fa-solid fa-right-from-bracket"></i><span>退出</span></a>'
        . '</div></div></div></div>'
        // 闭合顶栏 .header（旧 templates/admin_header.php:152 对齐；缺失时 <div class="xk-wrap">
        // 与整页内容会嵌进 display:flex + sticky 的渐变顶栏，致 logo/铃铛/设置错位重叠）
        . '</div>';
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

/** 学员端顶栏（F3 · 旧 templates/student_header.php 逐值移植）：左 logo-box 链接回学员首页
 *  + 36px logo/机构名/校区名副行；右（登录学员）铃铛消息弹窗（最近 3 条）+ 32px 头像 +
 *  「我的信息」弹窗（剩余课时/个人中心/退出登录）。数据全部走新框架
 *  PortalService / MessageService / PortalPlugin::ACTION_MAP，不调用旧函数。
 *  与管理端 admin_layout_topbar() 同页互斥渲染，class 为 header student-header（无 admin-header）。 */
function admin_layout_student_topbar(): void
{
    $e = 'htmlspecialchars';
    $uid = (int)\App\Auth\Session::get('user_id', 0);
    $isLoggedIn = $uid > 0 && \App\Auth\Auth::isUserLoggedIn();
    $siteName = \Plugin\portal\PortalService::siteName();
    $logoImg = \Plugin\portal\PortalService::siteLogo();
    $campus = $isLoggedIn ? \Plugin\portal\PortalService::campusDisplay() : null;

    echo '<div class="header student-header">';
    // 左区：logo-box 整体可点，回学员首页（旧 index.php?action=home）
    echo '<a href="' . $e(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=home'), ENT_QUOTES, 'UTF-8') . '" class="logo-box logo-home-link"><div class="logo">';
    if ($logoImg !== '') {
        echo '<img src="' . $e($logoImg, ENT_QUOTES, 'UTF-8') . '" alt="" class="site-header-logo" width="36" height="36">';
    } else {
        echo '<i class="fa-solid fa-graduation-cap"></i>';
    }
    echo '</div><div class="logo-text-wrap"><div class="school-name">' . $e($siteName, ENT_QUOTES, 'UTF-8') . '</div>';
    if ($campus !== null) {
        echo '<div class="campus-name-sub' . (!empty($campus['is_head']) ? ' is-head' : '') . '">'
            . $e((string)($campus['name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</div>';
    }
    echo '</div></a>';
    // 右区：消息铃铛 + 头像（仅登录学员）
    echo '<div class="header-right">';
    if ($isLoggedIn) {
        $unread = \Plugin\portal\PortalService::unreadMessageCount();
        echo '<div class="msg-popup-wrap">'
            . '<button type="button" class="msg-circle-btn" onclick="toggleMsgPopup()">'
            . '<i class="fa-solid fa-bell"></i>'
            . '<span class="msg-badge' . ($unread > 0 ? ' active' : '') . '"></span></button>'
            . '<div class="msg-popup" id="msgPopup"><div class="msg-popup-header">'
            . '<span class="msg-popup-title">最新消息</span>'
            . '<button type="button" class="msg-popup-close" onclick="closeMsgPopup()">×</button></div>'
            . '<div class="msg-popup-body">';
        // 最近 3 条（旧 getStudentNavData recentMessages 口径）
        $recent = [];
        try {
            $recent = \Plugin\portal\MessageService::list($uid, 0, 1, 3)['rows'] ?? [];
        } catch (\Throwable $e2) {
            $recent = [];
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
        // 头像按钮（32px，PortalService::avatarHtml 等价旧 renderUserAvatar）
        $name = (string)(\App\Auth\Session::get('real_name', '') ?: \App\Auth\Session::get('username', ''));
        echo '<button type="button" class="avatar-btn" onclick="toggleUserPopup()">'
            . \Plugin\portal\PortalService::avatarHtml(\App\Auth\Session::get('avatar'), $name, 32)
            . '</button>';
        // 我的信息弹窗：剩余课时（course_records 购买-扣除汇总）+ 个人中心 + 退出登录
        $remaining = 0.0;
        try {
            $remaining = \Plugin\portal\PortalService::remainingHours($uid);
        } catch (\Throwable $e2) {
            $remaining = 0.0;
        }
        echo '<div class="user-popup" id="userPopup"><div class="user-popup-header">'
            . '<span class="user-popup-title">我的信息</span>'
            . '<button type="button" class="user-popup-close" onclick="closeUserPopup()">×</button></div>'
            . '<div class="user-popup-body"><div class="user-stats-row"><div class="user-stat-box">'
            . '<div class="user-stat-value">' . $e(\Plugin\portal\PortalService::formatHours($remaining), ENT_QUOTES, 'UTF-8') . '</div>'
            . '<div class="user-stat-label">剩余课时</div></div></div>'
            . '<a href="' . $e(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=user_center'), ENT_QUOTES, 'UTF-8') . '" class="user-popup-btn">'
            . '<i class="fa-solid fa-user"></i> 个人中心</a>'
            . '<a href="' . $e(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=logout'), ENT_QUOTES, 'UTF-8') . '" class="user-popup-btn logout">'
            . '<i class="fa-solid fa-sign-out-alt"></i> 退出登录</a>'
            . '</div></div>';
    }
    echo '</div></div>';
    // 顶栏 JS（student_header.php 成对移植：消息弹窗 / 我的信息弹窗开合 + document.click 外闭互斥。
    //  函数名 toggleMsgPopup/closeMsgPopup/toggleUserPopup/closeUserPopup 与管理端
    //  toggleMsgPopup/closeMsgPopup/toggleCampusMenu/toggleUserPopupAdmin 隔离：
    //  两类顶栏同页只渲染其一，学员页内仅本脚本定义这些全局名，行为各自正确）
    $js = <<<'JS'
(function () {
    function msgPopupEl() { return document.getElementById('msgPopup'); }
    function userPopupEl() { return document.getElementById('userPopup'); }
    window.closeMsgPopup = function () {
        var p = msgPopupEl();
        if (p) p.classList.remove('active');
    };
    window.toggleMsgPopup = function () {
        var p = msgPopupEl();
        if (!p) return;
        var u = userPopupEl();
        if (u) u.classList.remove('active');
        p.classList.toggle('active', !p.classList.contains('active'));
    };
    window.closeUserPopup = function () {
        var u = userPopupEl();
        if (u) u.classList.remove('active');
    };
    window.toggleUserPopup = function () {
        var u = userPopupEl();
        if (!u) return;
        var p = msgPopupEl();
        if (p) p.classList.remove('active');
        u.classList.toggle('active', !u.classList.contains('active'));
    };
    document.addEventListener('click', function (e) {
        var msgWrap = document.querySelector('.header.student-header:not(.admin-header) .msg-popup-wrap');
        var p = msgPopupEl();
        if (p && p.classList.contains('active') && msgWrap && !msgWrap.contains(e.target)) {
            window.closeMsgPopup();
        }
        var avatarBtn = document.querySelector('.header.student-header:not(.admin-header) .avatar-btn');
        var u = userPopupEl();
        if (u && u.classList.contains('active') && avatarBtn
            && !avatarBtn.contains(e.target) && !u.contains(e.target)) {
            window.closeUserPopup();
        }
    });
})();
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
    $activePage = \Plugin\portal\PortalPlugin::adminFooterActive();
    // 消息红点（旧 isAdminFooterMessageMenu，modules/functions.php:2240-2247）：
    // key==='messages' 或 URL 指向 message_list 均视为消息项——menus 表无 key 列时
    // 旧版按 menuUrl strpos('action=message_list') 判定，此处以 footerMenuAction 等价
    $unread = 0;
    foreach ($menus as $m) {
        if (($m['key'] ?? '') === 'messages'
            || \Plugin\portal\PortalService::footerMenuAction((string)$m['url']) === 'message_list') {
            $unread = \Plugin\portal\PortalService::unreadMessageCount();
            break;
        }
    }
    echo '<nav class="xk-footer-nav footer-nav admin-footer-nav">';
    foreach ($menus as $m) {
        $key = (string)($m['key'] ?? '');
        $action = \Plugin\portal\PortalService::footerMenuAction((string)$m['url']);
        // E1 修复（QA-R1 E0-b / PARITY-R1 NOTE-3）：menus 表无 key 列，旧版仅「首页」被特判
        // key='home'（getAdminFooterMenus），其余项按 activePage+menuUrl strpos 命中。
        // 此前仅 key===activeKey 匹配，真实 DB 菜单源下 key 恒为空 → 恒不高亮。
        // 以下逐行对齐旧 admin_footer.php:18-47。
        $isActive = false;
        if ($key !== '') {
            $isActive = ($activePage === $key)
                || ($activePage === 'profile' && in_array($key, ['profile', 'user_center'], true))
                || ($activePage === 'user_center' && in_array($key, ['profile', 'user_center'], true));
        } else {
            if ($activePage === 'home' && in_array($action, ['index', 'home'], true)) {
                $isActive = true;
            }
            if ($activePage === 'students' && $action === 'student_list') {
                $isActive = true;
            }
            if ($activePage === 'courses' && $action === 'course_list') {
                $isActive = true;
            }
            if ($activePage === 'teaching' && $action === 'homework_manage') {
                $isActive = true;
            }
            if ($activePage === 'profile' && in_array($action, ['profile', 'user_center'], true)) {
                $isActive = true;
            }
            if ($activePage === 'settings' && $action === 'menu_list') {
                $isActive = true;
            }
            if ($activePage === 'messages' && $action === 'message_list') {
                $isActive = true;
            }
        }
        echo '<a href="' . htmlspecialchars((string)$m['url'], ENT_QUOTES, 'UTF-8') . '"'
            . ' class="xk-footer-item footer-item' . ($isActive ? ' is-active active' : '') . '">';
        if ((($key === 'messages') || $action === 'message_list') && $unread > 0) {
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
    echo '<link rel="stylesheet" href="' . admin_layout_css() . '">' . admin_layout_skin()
        . '<link rel="stylesheet" href="' . admin_layout_icon_css() . '">'
        . '<link rel="stylesheet" href="' . admin_layout_footer_css() . '">'
        // 简版页 body 已生成：补挂 admin-backend 作用域，使顶栏/宫格规则生效
        . '<script>document.body.classList.add(\'admin-backend\');</script>';
        // 顶栏分流（F3）：学员简版骨架（studentNav=true）同样渲染学员顶栏
        if ($studentNav) {
            admin_layout_student_topbar();
        } else {
            admin_layout_topbar();
        }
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
            // CSRF meta：页内 AJAX（如积分档位保存）读取 X-CSRF-Token 用（与学员端 _layout.php:62 同源）
            . '<meta name="csrf-token" content="' . $e(\App\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') . '">'
            . '<title>' . $e($title) . ' - ' . $e(\Plugin\portal\PortalService::siteName(), ENT_QUOTES, 'UTF-8') . '</title>'
            . '<link rel="stylesheet" href="' . admin_layout_css() . '">' . admin_layout_skin()
            . '<link rel="stylesheet" href="' . admin_layout_icon_css() . '">'
            . '<link rel="stylesheet" href="' . admin_layout_footer_css() . '">'
            . ($extraCss !== '' ? '<link rel="stylesheet" href="' . $e($extraCss, ENT_QUOTES, 'UTF-8') . '">' : '')
            . '</head><body class="admin-backend">';
        // 顶栏分流（F3）：学员页（第 2 参 '学员'）渲染学员顶栏，其余仍管理端顶栏
        if ($group === '学员') {
            admin_layout_student_topbar();
        } else {
            admin_layout_topbar();
        }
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
        // 手机端记录表单行精简（2026-12-16 全站裁定方案；日期缩短/mhide 列隐藏/紧凑规则）
        echo '<script src="/assets/portal/js/xk-mobile-table.js?v=20261216a"></script>';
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
