<?php
/**
 * 修改资料（P10d，迁移自旧 pages/profile.php）。
 * 微信登录整段与 mpBindWechatBtn JS 按决策移除；头像选择器复用 P10dService 预设。
 */
use App\Core\Csrf;
use Plugin\portal\PortalPlugin;

require __DIR__ . '/_layout.php';
// 与 user_center 同源：旧 renderFooter 同页双角色，管理员/老师挂管理底栏
require_once __DIR__ . '/_admin_layout.php';
$isAdminCtx = in_array((int)\App\Auth\Session::get('role', 0), [2, 3], true);

$name = trim((string)($userInfo['real_name'] ?? ''));
if ($name === '') {
    $name = trim((string)($userInfo['username'] ?? ''));
}
if ($name === '') {
    $name = 'U';
}

$presetUrls = [];
foreach ($avatarPresets as $pid => $preset) {
    $presetUrls[$pid] = $presetAvatarUrl($pid);
}

portal_layout_header('修改资料', 'page-mine page-profile', '/assets/portal/css/mine.css?v=20261211s');
?>

<div class="um-page">
    <section class="um-hero um-hero-bar">
        <div class="um-hero-bar-inner">
            <div class="um-hero-bar-left">
                <h1 class="um-hero-bar-title">修改资料</h1>
                <a class="um-hero-bar-sub" href="<?= e($userCenterUrl) ?>">个人中心</a>
            </div>
            <a class="um-hero-bar-action" href="<?= e($userCenterUrl) ?>" aria-label="返回个人中心">
                <i class="fa-solid fa-arrow-left"></i>
                <span>返回</span>
            </a>
        </div>
    </section>

    <div class="um-body">
        <?php if ($error !== ''): ?>
        <div class="um-alert is-error"><i class="fa-solid fa-circle-exclamation"></i> <?= e($error) ?></div>
        <?php endif; ?>
        <?php if ($success !== ''): ?>
        <div class="um-alert is-ok"><i class="fa-solid fa-circle-check"></i> <?= e($success) ?></div>
        <?php endif; ?>

        <form method="POST" id="profileForm">
            <?= Csrf::field() ?>
            <section class="um-dock">
                <div class="um-dock-hd">
                    <div class="um-dock-title">基本信息</div>
                </div>

                <div class="pf-field">
                    <label class="pf-label">头像</label>
                    <button type="button" class="pf-avatar-btn" id="avatarPickToggle">
                        <span class="pf-avatar-preview" id="profileAvatarPreview"><?= $avatarHtml($userInfo['avatar'] ?? null, $name, 36, 'um-main-avatar') ?></span>
                        <span>选择卡通头像</span>
                        <i class="fa-solid fa-chevron-right pf-avatar-arrow"></i>
                    </button>
                    <div class="avatar-pick-modal" id="avatarPickModal" aria-hidden="true">
                        <div class="avatar-pick-modal-backdrop" id="avatarPickBackdrop"></div>
                        <div class="avatar-pick-modal-box">
                            <div class="avatar-pick-modal-head">
                                <h4><i class="fa-solid fa-face-smile"></i> 选择卡通头像</h4>
                                <button type="button" class="avatar-pick-modal-close" id="avatarPickClose" aria-label="关闭">&times;</button>
                            </div>
                            <div class="avatar-pick-modal-body">
                                <p class="avatar-pick-modal-hint">点击头像预览，点「保存」后正式生效</p>
                                <div class="avatar-pick-grid">
                                    <?php foreach ($avatarPresets as $id => $preset): ?>
                                    <?= $avatarPresetOption($id, $preset, $currentPresetId === $id) ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pf-field">
                    <label class="pf-label">用户名</label>
                    <input class="pf-input" type="text" value="<?= e($userInfo['username'] ?? '') ?>" disabled>
                </div>

                <div class="pf-field">
                    <label class="pf-label">真实姓名</label>
                    <input class="pf-input" type="text" name="real_name" value="<?= e($userInfo['real_name'] ?? '') ?>" placeholder="请输入真实姓名" required>
                </div>

                <div class="pf-field">
                    <label class="pf-label">手机号码</label>
                    <input class="pf-input" type="tel" name="phone" value="<?= e($userInfo['phone'] ?? '') ?>" placeholder="请输入手机号码">
                </div>

                <div class="pf-field" id="change-password">
                    <label class="pf-label">新密码（留空不修改）</label>
                    <input class="pf-input" type="password" name="new_password" placeholder="输入新密码" autocomplete="new-password">
                </div>

                <div class="pf-field pf-field-last">
                    <label class="pf-label">确认密码</label>
                    <input class="pf-input" type="password" name="confirm_password" placeholder="再次输入新密码" autocomplete="new-password">
                </div>
            </section>

            <?php if (($isStudent || $isTeacher) && PortalPlugin::canAccessAction('referral_code')): ?>
            <section class="um-dock">
                <div class="um-dock-hd">
                    <div class="um-dock-title">推荐奖励</div>
                    <div class="um-dock-hint">推广收益</div>
                </div>
                <div class="um-stats" style="grid-template-columns: 1fr; margin-bottom: 12px;">
                    <?php if ($isLessonsMode): ?>
                    <div class="um-stat">
                        <div class="um-stat-v"><?= (int)$totalLessons ?>节</div>
                        <div class="um-stat-l">累计课时奖励</div>
                    </div>
                    <?php else: ?>
                    <div class="um-stat">
                        <div class="um-stat-v">¥<?= e($formatMoney($commissionBalance)) ?></div>
                        <div class="um-stat-l">佣金余额</div>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="pf-actions-row">
                    <a href="<?= e($referralUrl) ?>" class="pf-btn-primary"><i class="fa-solid fa-qrcode"></i> 我的推荐码</a>
                    <a href="<?= e($commissionUrl) ?>" class="pf-btn-ghost"><i class="fa-solid fa-list"></i> 奖励明细</a>
                </div>
            </section>
            <?php endif; ?>

            <div class="pf-footer-row">
                <a href="<?= e($userCenterUrl) ?>" class="pf-back">
                    <i class="fa-solid fa-arrow-left"></i> 返回
                </a>
                <button type="submit" class="pf-save">
                    <i class="fa-solid fa-floppy-disk"></i> 保存
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var toggle = document.getElementById('avatarPickToggle');
    var modal = document.getElementById('avatarPickModal');
    var backdrop = document.getElementById('avatarPickBackdrop');
    var closeBtn = document.getElementById('avatarPickClose');
    var preview = document.getElementById('profileAvatarPreview');
    var presetUrls = <?= json_encode($presetUrls, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    function openModal() {
        if (!modal) return;
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
    }
    function closeModal() {
        if (!modal) return;
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
    }
    if (toggle) toggle.addEventListener('click', openModal);
    if (backdrop) backdrop.addEventListener('click', closeModal);
    if (closeBtn) closeBtn.addEventListener('click', closeModal);

    document.querySelectorAll('.avatar-pick-item input[type=radio]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('.avatar-pick-item').forEach(function (el) {
                el.classList.remove('is-selected');
            });
            if (radio.checked) {
                radio.closest('.avatar-pick-item').classList.add('is-selected');
                var url = presetUrls[radio.value];
                if (url && preview) {
                    preview.innerHTML = '<span class="user-avatar user-avatar-img um-main-avatar" style="width:36px;height:36px;">'
                        + '<img src="' + url.replace(/"/g, '&quot;') + '" alt=""></span>';
                }
                closeModal();
            }
        });
    });
})();
</script>

<?php if ($isAdminCtx) { admin_layout_footer_nav(); } else { portal_layout_footer('user_center'); } ?>
