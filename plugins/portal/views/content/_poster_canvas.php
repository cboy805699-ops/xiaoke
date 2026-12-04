<?php
/**
 * 字段化海报画布（A4）
 * 变量:
 *   $posterDesign (array) — normalize 后的设计
 *   $posterQrUrl (string)
 *   $posterReferralCode (string, optional)
 *   $posterReferrerName (string, optional)
 *   $posterEditable (bool) — 管理端拖拽
 *   $posterMode (string) — campus|referral
 */
$posterDesign = $posterDesign ?? getDefaultPosterDesign();
$posterDesign = normalizePosterDesign($posterDesign);
$posterQrUrl = $posterQrUrl ?? '';
$posterReferralCode = $posterReferralCode ?? '';
$posterReferrerName = $posterReferrerName ?? '';
$posterEditable = !empty($posterEditable);
$posterMode = $posterMode ?? 'campus';

$presetId = $posterDesign['presetId'];
$content = $posterDesign['content'];
$items = $posterDesign['layout']['items'];
$bgUrl = trim((string)($posterDesign['backgroundUrl'] ?? ''));
$presetMeta = getPosterPresetDefinitions()[$presetId] ?? getPosterPresetDefinitions()['tutoring-spring'];
$styleClass = 'poster-style-' . ($presetMeta['style'] ?? 'spring');

if ($posterMode === 'referral') {
    $items['referralCode']['visible'] = true;
}

$editClass = $posterEditable ? ' is-editable' : '';

$itemStyle = static function (array $it): string {
    $vis = !empty($it['visible']) ? 'visible' : 'hidden';
    return sprintf(
        'left:%dpx;top:%dpx;width:%dpx;height:%dpx;font-size:%dpx;visibility:%s;',
        (int)$it['x'],
        (int)$it['y'],
        (int)$it['w'],
        (int)$it['h'],
        (int)$it['fontSize'],
        $vis
    );
};
?>
<div class="poster-sheet <?= escape($styleClass) ?><?= $bgUrl !== '' ? ' has-bg' : '' ?><?= $editClass ?>"
     data-preset="<?= escape($presetId) ?>"
     style="width:<?= (int)POSTER_CANVAS_W ?>px;height:<?= (int)POSTER_CANVAS_H ?>px;">
    <div class="poster-bg">
        <?php if ($bgUrl !== ''): ?>
        <img class="poster-bg-img" src="<?= escape($bgUrl) ?>" alt="" referrerpolicy="no-referrer" crossorigin="anonymous">
        <?php endif; ?>
        <div class="poster-bg-wash"></div>
        <div class="poster-deco" aria-hidden="true"></div>
    </div>

    <div class="poster-layer poster-layer-logo" data-key="logo" style="<?= $itemStyle($items['logo']) ?>">
        <?php if (!empty($content['logoUrl'])): ?>
        <img src="<?= escape($content['logoUrl']) ?>" alt="" class="poster-logo-img" crossorigin="anonymous" referrerpolicy="no-referrer">
        <?php else: ?>
        <div class="poster-logo-fallback"><i class="fa-solid fa-graduation-cap"></i></div>
        <?php endif; ?>
    </div>

    <div class="poster-layer poster-layer-org" data-key="orgName" data-field="orgName"
         style="<?= $itemStyle($items['orgName']) ?>"><?= escape($content['orgName']) ?></div>

    <div class="poster-layer poster-layer-title" data-key="title" data-field="title"
         style="<?= $itemStyle($items['title']) ?>"><?= escape($content['title']) ?></div>

    <div class="poster-layer poster-layer-subtitle" data-key="subtitle" data-field="subtitle"
         style="<?= $itemStyle($items['subtitle']) ?>"><?= escape($content['subtitle']) ?></div>

    <div class="poster-layer poster-layer-courses" data-key="courses" style="<?= $itemStyle($items['courses']) ?>">
        <div class="poster-courses-inner">
            <?php foreach ($content['courses'] as $course): ?>
            <span class="poster-course-chip"><?= escape($course) ?></span>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="poster-layer poster-layer-intro" data-key="intro" data-field="intro"
         style="<?= $itemStyle($items['intro']) ?>"><?= escape($content['intro']) ?></div>

    <div class="poster-layer poster-layer-cta" data-key="cta" data-field="ctaText"
         style="<?= $itemStyle($items['cta']) ?>">
        <span class="poster-cta-btn"><?= escape($content['ctaText']) ?></span>
    </div>

    <div class="poster-layer poster-layer-qr" data-key="qr" style="<?= $itemStyle($items['qr']) ?>">
        <?php if ($posterQrUrl !== ''): ?>
        <img class="poster-qr-img" src="<?= escape($posterQrUrl) ?>" alt="二维码" crossorigin="anonymous">
        <?php else: ?>
        <div class="poster-qr-placeholder">二维码</div>
        <?php endif; ?>
        <div class="poster-qr-tip"><?= $posterMode === 'referral' ? '长按识别 · 立即注册' : '扫码了解 · 预约体验' ?></div>
    </div>

    <div class="poster-layer poster-layer-code" data-key="referralCode" style="<?= $itemStyle($items['referralCode']) ?>">
        <?php if ($posterReferralCode !== ''): ?>
        <span class="poster-code-label">推荐码</span>
        <strong class="poster-code-value"><?= escape($posterReferralCode) ?></strong>
        <?php if ($posterReferrerName !== ''): ?>
        <span class="poster-code-ref">推荐人：<?= escape($posterReferrerName) ?></span>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
