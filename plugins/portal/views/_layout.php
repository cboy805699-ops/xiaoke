<?php
/**
 * 学生门户布局（P10a 迁移自旧 modules/functions.php renderHeader/renderFooter
 * + templates/student_header.php / student_footer.php）：
 *  - 小程序 web-view 内 <title> 不拼机构名（同步原生顶栏，避免两层）；
 *  - body.is-mp-webview 标记；csrf-token meta + fetch 注入脚本；
 *  - 顶栏：机构名/校区、消息铃铛（最近 3 条）、头像弹窗（剩余课时/个人中心/退出）、汉堡菜单；
 *  - 底栏：menus 表（role_type=1）驱动，链接经 PortalPlugin::menuUrl 映射；
 *  - 与旧版差异：未登录"登录"按钮直接跳新登录页（旧为弹窗表单提交旧站）；
 *    班级未读通知弹窗（renderFooter 的 noticeModal）随 P10c 消息域一并迁移。
 *
 * 用法：portal_layout_header($title, $bodyClass, $extraCssFile) … portal_layout_footer($activePage)。
 */
use App\Auth\Auth;
use App\Auth\Session;
use App\Core\Csrf;
use App\Tenant\TenantResolver;
use Plugin\mp\MpWebView;
use Plugin\portal\PortalPlugin;
use Plugin\portal\PortalService;

if (!function_exists('portal_layout_header')) {
    function portal_layout_header(string $title = '', string $bodyClass = '', string $extraCssFile = ''): void
    {
        $title = trim($title);
        $site = PortalService::siteName();
        $isMp = MpWebView::isMp();
        // 小程序 web-view 会把 <title> 同步到原生顶栏：勿再拼「页名 - 机构名」
        if ($isMp) {
            $pageTitle = $title !== '' && $title !== $site ? $title : ($site !== '' ? $site : '销课云');
        } elseif ($title === '' || $title === $site) {
            $pageTitle = $site;
        } else {
            $pageTitle = $title . ' - ' . $site;
        }
        $bodyClasses = [];
        if ($isMp) {
            $bodyClasses[] = 'is-mp-webview';
        }
        if ($bodyClass !== '') {
            $bodyClasses[] = $bodyClass;
        }
        $bodyClassAttr = $bodyClasses ? ' class="' . e(implode(' ', $bodyClasses)) . '"' : '';

        $navData = PortalService::navData();
        $user = $navData['user'];
        $unreadCount = $navData['unreadCount'];
        $recentMessages = $navData['recentMessages'];
        $remaining = $navData['remaining'];
        $isLoggedIn = $navData['isLoggedIn'];
        $campusDisplay = $isLoggedIn ? PortalService::campusDisplay() : null;
        $logo = PortalService::siteLogo();
        $csrfToken = Csrf::token();
        $loginUrl = Auth::loginUrl();
        ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="format-detection" content="telephone=no">
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="/assets/portal/css/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/assets/portal/css/style.css?v=20261211s">
    <link rel="stylesheet" href="/assets/portal/css/ui-kit.css?v=20261211w">
    <link rel="stylesheet" href="/assets/portal/css/footer-nav.css?v=20261211ab">
    <?php if (class_exists(\Plugin\skin\Skins::class)) { echo \Plugin\skin\Skins::styleTag(); } ?>
    <?php if ($extraCssFile !== ''): ?>
    <link rel="stylesheet" href="<?= e($extraCssFile) ?>">
    <?php endif; ?>
    <!-- 顶栏交互脚本（汉堡下拉/消息弹窗/头像弹窗）必须与 header 同在：
         管理员访问门户页时 footer 走 admin_layout_footer_nav()，若脚本只在 portal_layout_footer()
         引入则管理员端 app.js 缺失、toggleStudentDropdown 未定义、汉堡菜单点击无反应（2026-12-16）。 -->
    <script>window.xkLoginUrl = <?= json_encode(Auth::loginUrl()) ?>;</script>
    <script src="/assets/portal/js/app.js?v=flash-4"></script>
</head>
<body<?= $bodyClassAttr ?>>
    <div class="header student-header">
        <a href="<?= e(PortalPlugin::menuUrl('index.php?action=home')) ?>" class="logo-box logo-home-link">
            <div class="logo">
                <?php if ($logo !== ''): ?>
                <img src="<?= e($logo) ?>" alt="" class="site-header-logo" width="36" height="36">
                <?php else: ?>
                <i class="fa-solid fa-graduation-cap"></i>
                <?php endif; ?>
            </div>
            <div class="logo-text-wrap">
                <div class="school-name"><?= e($site) ?></div>
                <?php if ($campusDisplay): ?>
                <div class="campus-name-sub<?= !empty($campusDisplay['is_head']) ? ' is-head' : '' ?>">
                    <?= e($campusDisplay['name']) ?>
                </div>
                <?php endif; ?>
            </div>
        </a>
        <div class="header-right">
            <?php if ($isLoggedIn): ?>
            <?php if (in_array((int)Session::get('role'), [2, 3], true)): ?>
            <a href="<?= e(TenantResolver::url('portal/admin-home')) ?>" class="nav-admin-btn" style="text-decoration:none;display:inline-block;padding:6px 12px;border:1px solid #1cc88a;border-radius:16px;color:var(--xk-success,#1cc88a);font-size:13px;margin-right:8px;">管理后台</a>
            <?php endif; ?>
            <div class="msg-popup-wrap">
                <button type="button" class="msg-circle-btn" onclick="toggleMsgPopup()">
                    <i class="fa-solid fa-bell"></i>
                    <span class="msg-badge <?= $unreadCount > 0 ? 'active' : '' ?>"></span>
                </button>
                <div class="msg-popup" id="msgPopup">
                    <div class="msg-popup-header">
                        <span class="msg-popup-title">最新消息</span>
                        <button type="button" class="msg-popup-close" onclick="closeMsgPopup()">×</button>
                    </div>
                    <div class="msg-popup-body">
                        <?php if (empty($recentMessages)): ?>
                        <div class="msg-empty">暂无消息</div>
                        <?php else: ?>
                        <?php foreach ($recentMessages as $msg): ?>
                        <div class="msg-item" onclick="location.href='<?= e(PortalPlugin::menuUrl('index.php?action=message_detail&id=' . (int)$msg['id'])) ?>'">
                            <div class="msg-item-title"><?php if ((int)($msg['is_read'] ?? 1) === 0): ?><span class="msg-item-new"></span><?php endif; ?><?= e($msg['title']) ?></div>
                            <div class="msg-item-time"><?= e(PortalService::formatDate((string)$msg['created_at'])) ?></div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="msg-popup-footer">
                        <a href="<?= e(PortalPlugin::menuUrl('index.php?action=message_list')) ?>">查看全部</a>
                    </div>
                </div>
            </div>
            <button type="button" class="avatar-btn" onclick="toggleUserPopup()">
                <?= PortalService::avatarHtml($user['avatar'] ?? null, (string)($user['real_name'] ?? $user['username'] ?? 'U'), 32) ?>
            </button>
            <div class="user-popup" id="userPopup">
                <div class="user-popup-header">
                    <span class="user-popup-title">我的信息</span>
                    <button type="button" class="user-popup-close" onclick="closeUserPopup()">×</button>
                </div>
                <div class="user-popup-body">
                    <?php if (!empty($navData['isStudent'])): ?>
                    <div class="user-stats-row">
                        <div class="user-stat-box">
                            <div class="user-stat-value"><?= e(PortalService::formatHours((float)$remaining)) ?></div>
                            <div class="user-stat-label">剩余课时</div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <a href="<?= e(PortalPlugin::menuUrl('index.php?action=user_center')) ?>" class="user-popup-btn">
                        <i class="fa-solid fa-user"></i> 个人中心
                    </a>
                    <a href="<?= e(TenantResolver::url('portal/logout')) ?>" class="user-popup-btn logout">
                        <i class="fa-solid fa-sign-out-alt"></i> 退出登录
                    </a>
                </div>
            </div>
            <?php else: ?>
            <a class="nav-login-btn" href="<?= e($loginUrl) ?>" style="text-decoration:none;display:inline-block;">登录</a>
            <?php endif; ?>
            <button type="button" class="menu-circle-btn" onclick="toggleStudentDropdown()">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="student-dropdown-menu" id="studentDropdownMenu">
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=page_content&key=about')) ?>"><i class="fa-solid fa-info-circle"></i> 关于我们</a>
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=course_show')) ?>"><i class="fa-solid fa-book"></i> 课程展示</a>
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=teacher_show')) ?>"><i class="fa-solid fa-users"></i> 师资力量</a>
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=news_list_public')) ?>"><i class="fa-solid fa-newspaper"></i> 新闻中心</a>
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=public_course_list')) ?>"><i class="fa-solid fa-video"></i> 公开课程</a>
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=page_content&key=pricing')) ?>"><i class="fa-solid fa-dollar-sign"></i> 收费标准</a>
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=page_content&key=contact')) ?>"><i class="fa-solid fa-phone"></i> 联系我们</a>
            </div>
        </div>
    </div>
    <main class="content">
    <?php
    }

    function portal_layout_footer(string $activePage = ''): void
    {
        $activePage = PortalPlugin::footerActive($activePage);
        $footerMenus = PortalService::footerMenus();
        $currentAction = PortalPlugin::currentAction();
        $logoutAjax = \App\Tenant\TenantResolver::url('portal/logout', ['ajax' => 1]);
        $logoutPage = \App\Tenant\TenantResolver::url('portal/logout', ['_mp_exit' => 1]);
        // 与 header 分属不同函数作用域：必须重新取 token，否则会把表单里正确的 _csrf 覆盖为空
        $csrfToken = Csrf::token();
        ?>
</main>

<?php if ($footerMenus): ?>
<nav class="xk-footer-nav footer-nav">
    <?php foreach ($footerMenus as $menu): ?>
    <?php
    // active 判定：菜单原始 action 与当前 action 比对（等价旧 strpos(menuUrl,'action='.action)）
    $menuAction = PortalService::footerMenuAction((string)$menu['url']);
    $isActive = $menuAction !== '' && $activePage !== '' && $menuAction === $currentAction;
    ?>
    <a href="<?= e($menu['url']) ?>" class="xk-footer-item footer-item <?= $isActive ? 'is-active active' : '' ?>">
        <i class="<?= e($menu['icon']) ?>"></i>
        <span><?= e($menu['name']) ?></span>
    </a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if (Auth::isUserLoggedIn() && (int)Session::get('role', 0) === 1): ?>
<!-- 班级未读通知弹框（P10c 迁移自旧 renderFooter，独立样式避免与首页通知弹窗冲突） -->
<div id="noticeModal" class="unread-notice-modal" style="display: none;">
    <div class="unread-notice-content">
        <div class="unread-notice-header">
            <h3 id="noticeTitle"></h3>
            <button class="unread-notice-close" onclick="closeNoticeModal()">&times;</button>
        </div>
        <div class="unread-notice-body" id="noticeContent"></div>
        <div class="unread-notice-footer">
            <button class="btn btn-primary btn-block" onclick="confirmNotice()">我已阅读</button>
        </div>
    </div>
</div>
<style>
.unread-notice-modal { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 9999; align-items: center; justify-content: center; padding: 20px; }
.unread-notice-content { background: #fff; border-radius: 12px; width: 100%; max-width: 400px; max-height: 80vh; overflow: hidden; display: flex; flex-direction: column; animation: unreadNoticeSlideUp 0.3s ease; }
@keyframes unreadNoticeSlideUp { from { transform: translateY(50px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
.unread-notice-header { padding: 15px 20px; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; align-items: center; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #fff; }
.unread-notice-header h3 { margin: 0; font-size: 18px; }
.unread-notice-close { background: none; border: none; color: #fff; font-size: 24px; cursor: pointer; padding: 0; line-height: 1; }
.unread-notice-body { padding: 20px; overflow-y: auto; flex: 1; line-height: 1.8; font-size: 14px; color: #333; white-space: pre-wrap; }
.unread-notice-footer { padding: 15px 20px; border-top: 1px solid #eee; }
</style>
<script>
var currentNoticeId = 0;
var noticeIndex = 0;
var notices = [];
var noticePopupUrl = <?= json_encode(\App\Tenant\TenantResolver::url('portal/notice/popup')) ?>;
document.addEventListener('DOMContentLoaded', function () {
    fetch(noticePopupUrl)
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data.has_unread && data.notices && data.notices.length > 0) {
                notices = data.notices;
                noticeIndex = 0;
                showNotice();
            }
        })
        .catch(function () {});
});
function showNotice() {
    if (noticeIndex >= notices.length) {
        document.getElementById('noticeModal').style.display = 'none';
        return;
    }
    var notice = notices[noticeIndex];
    currentNoticeId = notice.id;
    document.getElementById('noticeTitle').textContent = notice.title;
    document.getElementById('noticeContent').textContent = notice.content;
    document.getElementById('noticeModal').style.display = 'flex';
}
function closeNoticeModal() {
    document.getElementById('noticeModal').style.display = 'none';
}
function confirmNotice() {
    if (currentNoticeId > 0) {
        var formData = new FormData();
        formData.append('notice_id', currentNoticeId);
        fetch(noticePopupUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function () { noticeIndex++; showNotice(); })
            .catch(function () { noticeIndex++; showNotice(); });
    }
}
</script>
<?php endif; ?>

<script>
(function () {
  var token = <?= json_encode($csrfToken) ?>;
  function ensureFormToken(form) {
    if (!form || form.getAttribute('data-csrf') === 'off') return;
    var method = (form.getAttribute('method') || 'get').toLowerCase();
    if (method !== 'post') return;
    var existing = form.querySelector('input[name="_csrf"]');
    if (existing) { existing.value = token; return; }
    var input = document.createElement('input');
    input.type = 'hidden'; input.name = '_csrf'; input.value = token;
    form.appendChild(input);
  }
  if (typeof HTMLFormElement !== 'undefined' && HTMLFormElement.prototype) {
    var nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
      ensureFormToken(this);
      return nativeSubmit.call(this);
    };
  }
  window.xkCsrfToken = token;
  document.querySelectorAll('form').forEach(ensureFormToken);
  document.addEventListener('submit', function (e) { ensureFormToken(e.target); }, true);
  var _fetch = window.fetch;
  if (_fetch) {
    window.fetch = function (input, init) {
      init = init || {};
      init.headers = init.headers || {};
      if (init.headers instanceof Headers) {
        if (!init.headers.has('X-CSRF-Token')) init.headers.set('X-CSRF-Token', token);
      } else if (typeof init.headers === 'object' && !init.headers['X-CSRF-Token'] && !init.headers['x-csrf-token']) {
        init.headers['X-CSRF-Token'] = token;
      }
      return _fetch.call(this, input, init);
    };
  }
})();
</script>
<?php if (MpWebView::isMp()): ?>
<script src="https://res.wx.qq.com/open/js/jweixin-1.6.0.js"></script>
<script>
(function () {
  var slug = <?= json_encode(TenantResolver::slug(), JSON_UNESCAPED_UNICODE) ?>;
  var logoutAjax = <?= json_encode($logoutAjax) ?>;
  var logoutPage = <?= json_encode($logoutPage) ?>;
  var homeUrl = '/pages/home/home?logged_out=1' + (slug ? '&tenant=' + encodeURIComponent(slug) : '');
  var busy = false;
  function mpApi() {
    try { if (typeof wx !== 'undefined' && wx.miniProgram) return wx.miniProgram; } catch (e) {}
    return null;
  }
  function jumpNative(done) {
    var api = mpApi();
    if (!api) { location.replace(logoutPage); return; }
    try { api.postMessage({ data: { type: 'logout', tenant: slug } }); } catch (e0) {}
    var finished = false;
    function ok() { finished = true; if (done) done(true); }
    try {
      api.reLaunch({ url: homeUrl, success: ok, fail: function () {
        try { api.redirectTo({ url: homeUrl, success: ok, fail: function () { if (!finished) location.replace(logoutPage); } }); }
        catch (e2) { if (!finished) location.replace(logoutPage); }
      } });
    } catch (e1) { location.replace(logoutPage); }
    setTimeout(function () { if (!finished) location.replace(logoutPage); }, 1200);
  }
  function mpLogout(e) {
    if (e) { e.preventDefault(); e.stopPropagation(); }
    if (busy) return false;
    busy = true;
    function afterClear() { jumpNative(function () { busy = false; }); }
    try {
      fetch(logoutAjax, { method: 'GET', credentials: 'same-origin', cache: 'no-store' })
        .catch(function () {})
        .then(afterClear);
    } catch (err) { afterClear(); }
    return false;
  }
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest
      ? e.target.closest('a[href*="action=logout"], a[href*="_r=portal/logout"], a[href*="_r=portal%2Flogout"], a.logout, a.um-logout, a.profile-action-item.logout')
      : null;
    if (!a) return;
    mpLogout(e);
  }, true);
})();
</script>
<?php endif; ?>
</body>
</html>
    <?php
    }
}
