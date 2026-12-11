<?php
/**
 * 个人中心（P10d，迁移自旧 pages/user_center.php）。
 * 微信访客/绑定提示、订阅提醒按钮与订阅 JS 按决策移除；管理端常用入口编辑保留。
 */
use Plugin\portal\PortalPlugin;

require __DIR__ . '/_layout.php';
// 旧 renderFooter（modules/functions.php:3321）同页双角色：管理员/老师挂管理底栏、学员挂学员底栏。
// 管理端底栏「我的」指向本页，写死学员底栏会让管理端入口错配（同 message_list，2026-12-11）。
require_once __DIR__ . '/_admin_layout.php';
$isAdminCtx = in_array((int)\App\Auth\Session::get('role', 0), [2, 3], true);

$name = trim((string)($userInfo['real_name'] ?? ''));
if ($name === '') {
    $name = trim((string)($userInfo['username'] ?? ''));
}
if ($name === '') {
    $name = 'U';
}

portal_layout_header('个人中心', 'page-mine', '/assets/portal/css/mine.css?v=20261210b');
?>

<div class="um-page">
    <section class="um-hero">
        <div class="um-hero-row">
            <div class="um-avatar"><?= $avatarHtml($userInfo['avatar'] ?? null, $name, 64, 'um-main-avatar') ?></div>
            <div class="um-meta">
                <?php if ($showPersonalName): ?>
                <h1 class="um-name"><?= e($name) ?></h1>
                <?php endif; ?>
                <span class="um-role"><?= e($roleLabel) ?></span>
            </div>
        </div>
    </section>

    <div class="um-body">
        <?php if ($isStudent): ?>
            <section class="um-dock">
                <div class="um-dock-hd">
                    <div class="um-dock-title">我的数据</div>
                    <div class="um-dock-hint">课时概览</div>
                </div>
                <div class="um-stats">
                    <div class="um-stat">
                        <div class="um-stat-v"><?= e($formatHours($stats['remaining'] ?? 0)) ?></div>
                        <div class="um-stat-l">剩余课时</div>
                    </div>
                    <div class="um-stat">
                        <div class="um-stat-v"><?= e($formatHours($stats['purchased'] ?? 0)) ?></div>
                        <div class="um-stat-l">购买课时</div>
                    </div>
                    <div class="um-stat">
                        <div class="um-stat-v"><?= e($formatHours($stats['gift'] ?? 0)) ?></div>
                        <div class="um-stat-l">赠送课时</div>
                    </div>
                </div>
            </section>

            <section class="um-dock">
                <div class="um-acts um-acts-6">
                    <?php if (PortalPlugin::canAccessAction('course_list')): ?>
                    <a class="um-act" href="<?= e($menuUrl('index.php?action=course_list')) ?>"><span class="um-act-ico a1"><i class="fa-solid fa-bag-shopping"></i></span><span>购买课程</span></a>
                    <?php endif; ?>
                    <a class="um-act" href="<?= e($menuUrl('index.php?action=my_courses')) ?>"><span class="um-act-ico a2"><i class="fa-solid fa-book-open"></i></span><span>我的课程</span></a>
                    <?php if (PortalPlugin::canAccessAction('homework_list')): ?>
                    <a class="um-act" href="<?= e($menuUrl('index.php?action=homework_list')) ?>"><span class="um-act-ico a5"><i class="fa-solid fa-pen-to-square"></i></span><span>我的作业</span></a>
                    <?php endif; ?>
                    <?php if (PortalPlugin::canAccessAction('checkin_task_student')): ?>
                    <a class="um-act" href="<?= e($menuUrl('index.php?action=checkin_task_student')) ?>"><span class="um-act-ico a4"><i class="fa-solid fa-calendar-check"></i></span><span>打卡任务</span></a>
                    <?php endif; ?>
                    <?php if (PortalPlugin::canAccessAction('referral_code')): ?>
                    <a class="um-act" href="<?= e($menuUrl('index.php?action=referral_code')) ?>"><span class="um-act-ico a3"><i class="fa-solid fa-bullhorn"></i></span><span>推广</span></a>
                    <?php endif; ?>
                    <?php if (PortalPlugin::canAccessAction('points_shop')): ?>
                    <a class="um-act" href="<?= e($menuUrl('index.php?action=points_shop')) ?>"><span class="um-act-ico a8"><i class="fa-solid fa-star"></i></span><span>积分商城</span></a>
                    <?php endif; ?>
                </div>
            </section>

            <div class="um-list">
                <?php if (PortalPlugin::canAccessAction('copybook_print_list')): ?>
                <a class="um-list-item" href="<?= e($menuUrl('index.php?action=copybook_print_list')) ?>">
                    <span class="um-list-ico"><i class="fa-solid fa-print"></i></span>
                    <span class="um-list-txt">字帖打印</span>
                    <i class="fa-solid fa-chevron-right um-list-arrow"></i>
                </a>
                <?php endif; ?>
                <a class="um-list-item" href="<?= e($menuUrl('index.php?action=profile')) ?>">
                    <span class="um-list-ico"><i class="fa-solid fa-user-pen"></i></span>
                    <span class="um-list-txt">修改资料</span>
                    <i class="fa-solid fa-chevron-right um-list-arrow"></i>
                </a>
            </div>

        <?php else: ?>
            <section class="um-dock" id="umDock">
                <div class="um-dock-hd">
                    <div class="um-dock-title">常用管理</div>
                    <div class="um-dock-hd-right">
                        <?php if ($isAdmin): ?>
                        <button type="button" class="um-dock-edit" id="umDockEditBtn">编辑</button>
                        <?php else: ?>
                        <div class="um-dock-hint">快捷入口</div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="um-acts um-acts-6" id="umDockActs">
                    <?php foreach ($adminActs as $act): ?>
                    <a class="um-act" href="<?= e($act['url']) ?>" data-key="<?= e($act['key']) ?>">
                        <span class="um-act-ico <?= e($act['ico']) ?>"><i class="<?= e($act['icon']) ?>"></i></span>
                        <span><?= e($act['name']) ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </section>

            <?php if ($isAdmin && !empty($dockCatalog)): ?>
            <div class="um-dock-sheet" id="umDockSheet" aria-hidden="true">
                <div class="um-dock-sheet-mask" id="umDockSheetMask"></div>
                <div class="um-dock-sheet-panel" role="dialog" aria-modal="true" aria-labelledby="umDockSheetTitle">
                    <div class="um-dock-sheet-hd">
                        <div>
                            <h3 id="umDockSheetTitle">编辑常用入口</h3>
                            <p class="um-dock-sheet-sub">从管理功能中选择，最多 6 个</p>
                        </div>
                        <div class="um-dock-sheet-hd-actions">
                            <button type="button" class="um-dock-sheet-save is-top" id="umDockSaveBtnTop">完成</button>
                            <button type="button" class="um-dock-sheet-close" id="umDockSheetClose" aria-label="关闭"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                    </div>
                    <div class="um-dock-pick-grid" id="umDockPickGrid">
                        <?php foreach ($dockCatalog as $idx => $item):
                            $tone = ['a2','a1','a3','a4','a5','a8','a7','a6'][$idx % 8];
                            $on = in_array($item['key'], $dockSelectedKeys, true);
                        ?>
                        <button type="button"
                            class="um-dock-pick<?= $on ? ' is-on' : '' ?>"
                            data-key="<?= e($item['key']) ?>"
                            data-name="<?= e($item['name']) ?>"
                            data-icon="<?= e($item['icon']) ?>"
                            data-url="<?= e($item['url']) ?>"
                            data-ico="<?= e($tone) ?>"
                            aria-pressed="<?= $on ? 'true' : 'false' ?>">
                            <span class="um-act-ico <?= e($tone) ?>"><i class="<?= e($item['icon']) ?>"></i></span>
                            <span class="um-dock-pick-name"><?= e($item['name']) ?></span>
                            <i class="fa-solid fa-check um-dock-pick-check" aria-hidden="true"></i>
                        </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="um-dock-sheet-ft">
                        <span class="um-dock-sheet-count" id="umDockCount">已选 <?= count($dockSelectedKeys) ?>/6</span>
                        <button type="button" class="um-dock-sheet-save" id="umDockSaveBtn">保存</button>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="um-list">
                <?php foreach ($adminMore as $item): ?>
                <a class="um-list-item" href="<?= e($item['url']) ?>">
                    <span class="um-list-ico"><i class="<?= e($item['icon']) ?>"></i></span>
                    <span class="um-list-txt"><?= e($item['name']) ?></span>
                    <i class="fa-solid fa-chevron-right um-list-arrow"></i>
                </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <a href="<?= e($logoutUrl) ?>" class="um-logout">
            <i class="fa-solid fa-right-from-bracket"></i> 退出登录
        </a>
    </div>
</div>

<?php if (!$isStudent && $isAdmin): ?>
<script>
(function () {
    var sheet = document.getElementById('umDockSheet');
    var editBtn = document.getElementById('umDockEditBtn');
    var closeBtn = document.getElementById('umDockSheetClose');
    var mask = document.getElementById('umDockSheetMask');
    var grid = document.getElementById('umDockPickGrid');
    var saveBtn = document.getElementById('umDockSaveBtn');
    var saveBtnTop = document.getElementById('umDockSaveBtnTop');
    var countEl = document.getElementById('umDockCount');
    var actsEl = document.getElementById('umDockActs');
    var csrf = <?= json_encode($csrfToken, JSON_UNESCAPED_UNICODE) ?>;
    var saveUrl = <?= json_encode($dockSaveUrl, JSON_UNESCAPED_UNICODE) ?>;
    var maxPick = 6;

    var selectedOrder = <?= json_encode(array_values($dockSelectedKeys), JSON_UNESCAPED_UNICODE) ?> || [];

    function selectedKeys() {
        return selectedOrder.slice();
    }
    function syncPickUi() {
        if (!grid) return;
        grid.querySelectorAll('.um-dock-pick').forEach(function (el) {
            var on = selectedOrder.indexOf(el.getAttribute('data-key')) >= 0;
            el.classList.toggle('is-on', on);
            el.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        updateCount();
    }
    function updateCount() {
        if (countEl) countEl.textContent = '已选 ' + selectedOrder.length + '/' + maxPick;
    }
    function openSheet() {
        if (!sheet) return;
        if (sheet.parentNode !== document.body) {
            document.body.appendChild(sheet);
        }
        selectedOrder = Array.prototype.map.call(
            (actsEl && actsEl.querySelectorAll('[data-key]')) || [],
            function (el) { return el.getAttribute('data-key'); }
        ).filter(Boolean);
        if (!selectedOrder.length) {
            selectedOrder = <?= json_encode(array_values($dockSelectedKeys), JSON_UNESCAPED_UNICODE) ?> || [];
        }
        syncPickUi();
        sheet.classList.add('is-open');
        sheet.setAttribute('aria-hidden', 'false');
        document.body.classList.add('is-um-dock-open');
    }
    function closeSheet() {
        if (!sheet) return;
        sheet.classList.remove('is-open');
        sheet.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('is-um-dock-open');
    }
    function renderDock(keys) {
        if (!actsEl || !grid) return;
        var tones = ['a2','a1','a3','a4','a5','a8'];
        var html = '';
        keys.forEach(function (key, idx) {
            var btn = grid.querySelector('.um-dock-pick[data-key="' + key + '"]');
            if (!btn) return;
            var name = btn.getAttribute('data-name') || '';
            var icon = btn.getAttribute('data-icon') || '';
            var url = btn.getAttribute('data-url') || '#';
            var ico = tones[idx % tones.length];
            html += '<a class="um-act" href="' + url.replace(/"/g, '&quot;') + '" data-key="' + key + '">';
            html += '<span class="um-act-ico ' + ico + '"><i class="' + icon + '"></i></span>';
            html += '<span>' + name.replace(/</g, '&lt;') + '</span></a>';
        });
        actsEl.innerHTML = html;
        syncPickUi();
    }
    function setSaving(on) {
        [saveBtn, saveBtnTop].forEach(function (b) {
            if (!b) return;
            b.disabled = !!on;
            if (b === saveBtnTop) b.textContent = on ? '保存中…' : '完成';
            else b.textContent = on ? '保存中…' : '保存';
        });
    }
    function saveDock() {
        var keys = selectedKeys();
        if (!keys.length) {
            alert('请至少选择 1 个入口');
            return;
        }
        setSaving(true);
        var body = new URLSearchParams();
        body.set('ajax_save_admin_dock', '1');
        body.set('keys', JSON.stringify(keys));
        if (csrf) body.set('_csrf', csrf);
        fetch(saveUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' },
            body: body.toString()
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    alert((data && data.message) ? data.message : '保存失败');
                    return;
                }
                selectedOrder = (data.keys || keys).slice();
                renderDock(selectedOrder);
                closeSheet();
            })
            .catch(function () { alert('保存失败，请稍后重试'); })
            .finally(function () { setSaving(false); });
    }

    if (editBtn) editBtn.addEventListener('click', openSheet);
    if (closeBtn) closeBtn.addEventListener('click', closeSheet);
    if (mask) mask.addEventListener('click', closeSheet);
    if (grid) {
        grid.addEventListener('click', function (e) {
            var btn = e.target.closest('.um-dock-pick');
            if (!btn) return;
            var key = btn.getAttribute('data-key');
            var idx = selectedOrder.indexOf(key);
            if (idx >= 0) {
                selectedOrder.splice(idx, 1);
            } else {
                if (selectedOrder.length >= maxPick) {
                    alert('最多选择 ' + maxPick + ' 个入口');
                    return;
                }
                selectedOrder.push(key);
            }
            syncPickUi();
        });
    }
    if (saveBtn) saveBtn.addEventListener('click', saveDock);
    if (saveBtnTop) saveBtnTop.addEventListener('click', saveDock);
})();
</script>
<?php endif; ?>

<?php if ($isAdminCtx) { admin_layout_footer_nav(); } else { portal_layout_footer('user_center'); } ?>
