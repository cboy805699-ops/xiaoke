<?php

/**
 * 招生海报设计器（P11e，等价旧 campus_poster.php；F3：前端 JS/CSS 从旧站只读复用）。
 * R3-5 视觉还原：对齐旧 pages/campus_poster.php:131-245 —— .poster-editor-page 壳 +
 * .poster-editor-card 双卡 + .poster-field/.poster-preset-grid/.poster-actions 表单结构；
 * 页头沿用 xk-page-head 保 ui_sample 断言（旧 page-title-box 形态由头部按钮等价承载）。
 * 差异备案：旧版版式切换为 JS 本地套用布局（applyPresetToSheets），新版走
 * applyPresetLayout=1 提交由服务端套用（行为契约一致，文案不变）。
 *
 * @var array $design
 * @var array $presets
 * @var array $presetLayouts
 * @var array $posterBackgrounds
 * @var array $campusBgUrlMap
 * @var string $bgStoredSelected
 * @var string $error
 * @var string $success
 * @var string $orgName
 * @var string $bgListUrl
 * @var string $formUrl
 */
require_once __DIR__ . '/../_admin_layout.php';
admin_layout_header('招生海报', '内容', '', false, '/assets/portal/css/poster_editor.css?v=20261211s');
$e = 'htmlspecialchars';
$content = $design['content'];
$presetId = $design['presetId'];
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-scroll"></i>招生海报</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-ghost xk-btn-sm" href="<?= $e($bgListUrl) ?>" title="管理背景图"><i class="fa-solid fa-image"></i></a>
  </div>
</div>

<div class="poster-editor-page">
<?php if ($error !== ''): ?>
    <div class="xk-flash error"><?= $e($error) ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
    <div class="xk-flash success"><?= $e($success) ?></div>
<?php endif; ?>

<form method="post" id="posterDesignForm" class="poster-editor-card" action="<?= $e($formUrl) ?>">
    <h3><i class="fa-solid fa-pen"></i> 海报内容</h3>
    <p class="poster-hint">编辑文案后，可在预览中拖动字段改位置，拖右下角改大小。学生端推广海报会同步文案与版式，仅替换为个人二维码/推荐码。</p>
    <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
    <input type="hidden" name="presetId" id="fieldPresetId" value="<?= $e($presetId) ?>">
    <input type="hidden" name="applyPresetLayout" id="fieldApplyPresetLayout" value="0">
    <input type="hidden" name="layoutJson" id="fieldLayoutJson" value="">
    <input type="hidden" name="logoUrl" id="fieldLogoUrl" value="<?= $e($content['logoUrl']) ?>">

    <div class="poster-field">
        <label>版式预设</label>
        <div class="poster-preset-grid">
            <?php foreach ($presets as $pid => $meta): ?>
                <button type="button" class="poster-preset-item<?= $pid === $presetId ? ' active' : '' ?>"
                        data-preset="<?= $e($pid) ?>" data-style="<?= $e($meta['style'] ?? '') ?>">
                    <strong><?= $e($meta['name']) ?></strong>
                    <span><?= $e($meta['desc']) ?></span>
                </button>
            <?php endforeach; ?>
        </div>
        <p class="poster-hint" style="margin-top:8px;margin-bottom:0;">切换版式会重置字段默认位置；保存前可再拖拽微调。</p>
    </div>

    <div class="poster-field">
        <label>机构名称</label>
        <input type="text" name="orgName" id="fieldOrgName" maxlength="80" value="<?= $e($content['orgName']) ?>">
    </div>
    <div class="poster-field">
        <label>主标题 *</label>
        <input type="text" name="title" id="fieldTitle" maxlength="80" required value="<?= $e($content['title']) ?>">
    </div>
    <div class="poster-field">
        <label>副标题</label>
        <input type="text" name="subtitle" id="fieldSubtitle" maxlength="120" value="<?= $e($content['subtitle']) ?>">
    </div>
    <div class="poster-field">
        <label>课程名称（可增减）</label>
        <div class="poster-courses-edit" id="courseList">
            <?php foreach ($content['courses'] as $course): ?>
                <div class="poster-course-row">
                    <input type="text" name="courses[]" maxlength="40" value="<?= $e($course) ?>" placeholder="课程名称">
                    <button type="button" class="poster-course-remove">删除</button>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="poster-add-course" id="addCourseBtn" style="margin-top:8px;">+ 增加课程</button>
    </div>
    <div class="poster-field">
        <label>介绍</label>
        <textarea name="intro" id="fieldIntro" maxlength="200"><?= $e($content['intro']) ?></textarea>
    </div>
    <div class="poster-field">
        <label>按钮文案</label>
        <input type="text" name="ctaText" id="fieldCta" maxlength="40" value="<?= $e($content['ctaText']) ?>">
    </div>
    <div class="poster-field">
        <label>背景图</label>
        <select name="background" id="fieldBackground" class="campus-bg-select">
            <option value="">版式默认底色（无图）</option>
            <?php foreach ($posterBackgrounds as $bg): ?>
                <?php
                $stored = \Plugin\portal\ContentAdminService::canonicalizeUploadStoredPathForDb((string)$bg['image_path']);
                $url = (string)($campusBgUrlMap[$stored] ?? $bg['image_url'] ?? '');
                $url = preg_replace('#^/+(https?://)#i', '$1', $url) ?: $url;
                ?>
                <option value="<?= $e($stored) ?>" data-url="<?= $e($url) ?>"<?= $stored === $bgStoredSelected ? ' selected' : '' ?>>
                    <?= $e($bg['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="poster-actions">
        <button type="submit" class="btn-primary"><i class="fa-solid fa-save"></i> 保存设置</button>
        <button type="button" class="btn-green" id="posterDownloadBtn"><i class="fa-solid fa-download"></i> 保存海报</button>
        <a href="<?= $e($bgListUrl) ?>" class="btn-outline">管理背景图</a>
    </div>
</form>

<div class="poster-editor-card">
    <h3><i class="fa-solid fa-image"></i> 预览与排版</h3>
    <p class="poster-hint">点选图层可拖动；拖右下角蓝点可缩放。二维码为机构入口码。</p>
    <div class="poster-preview-wrap">
        <div class="poster-preview-scale" id="posterPreviewWrap">
            <?php
            $posterDesign = $design;
            $posterQrUrl = \App\Tenant\TenantResolver::url('system/qr', ['type' => 'mp']);
            $posterReferralCode = '';
            $posterReferrerName = '';
            $posterEditable = true;
            $posterMode = 'campus';
            include __DIR__ . '/_poster_canvas.php';
            ?>
        </div>
    </div>
</div>
</div>

<div id="posterExportStage" class="poster-export-stage" aria-hidden="true">
    <?php
    $posterEditable = false;
    include __DIR__ . '/_poster_canvas.php';
    ?>
</div>

<script src="https://cdn.bootcdn.net/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="/assets/portal/js/poster_editor.js?v=1"></script>
<script>
var POSTER_PRESET_LAYOUTS = <?= json_encode($presetLayouts, JSON_UNESCAPED_UNICODE) ?>;

document.addEventListener('DOMContentLoaded', function () {
    if (window.PosterEditor) {
        PosterEditor.initCampusPosterEditor();
    }
    // 版式切换：写 presetId + applyPresetLayout=1（等价旧 poster_editor 联动）
    document.querySelectorAll('.poster-preset-item').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('.poster-preset-item').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            var pid = btn.getAttribute('data-preset');
            var f = document.getElementById('fieldPresetId');
            var ap = document.getElementById('fieldApplyPresetLayout');
            if (f) f.value = pid || '';
            if (ap) ap.value = '1';
            var form = document.getElementById('posterDesignForm');
            if (form) form.submit();
        });
    });
    // 浏览器端 PNG 导出（html2canvas，等价旧 posterDownloadBtn）
    var dl = document.getElementById('posterDownloadBtn');
    if (dl && window.html2canvas) {
        dl.addEventListener('click', function () {
            var stage = document.getElementById('posterExportStage');
            var sheet = stage && stage.querySelector('.poster-sheet');
            if (!sheet) return;
            if (window.PosterEditor) {
                PosterEditor.writeLayoutHidden();
                PosterEditor.refreshAll();
            }
            html2canvas(sheet, { scale: 2, useCORS: true }).then(function (canvas) {
                var a = document.createElement('a');
                a.download = 'campus-poster.png';
                a.href = canvas.toDataURL('image/png');
                a.click();
            });
        });
    }
});
</script>
<?php admin_layout_footer(); ?>
