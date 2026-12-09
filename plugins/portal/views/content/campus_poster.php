<?php

/**
 * 招生海报设计器（P11e，等价旧 campus_poster.php；F3：前端 JS/CSS 从旧站只读复用）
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
admin_layout_header('招生海报', '内容', \App\Tenant\TenantResolver::url('portal/home'));
$e = 'htmlspecialchars';
$content = $design['content'];
$presetId = $design['presetId'];
?>
<link rel="stylesheet" href="/assets/portal/css/poster_editor.css?v=1">
<?php if ($error !== ''): ?>
    <div class="flash error"><?= $e($error) ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
    <div class="flash success"><?= $e($success) ?></div>
<?php endif; ?>

<form method="post" id="posterDesignForm" class="panel" action="<?= $e($formUrl) ?>">
    <h3 style="margin-top:0">海报内容</h3>
    <p class="muted">编辑文案后，可在预览中拖动字段改位置，拖右下角改大小。学生端推广海报会同步文案与版式，仅替换为个人二维码/推荐码。</p>
    <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
    <input type="hidden" name="presetId" id="fieldPresetId" value="<?= $e($presetId) ?>">
    <input type="hidden" name="applyPresetLayout" id="fieldApplyPresetLayout" value="0">
    <input type="hidden" name="layoutJson" id="fieldLayoutJson" value="">
    <input type="hidden" name="logoUrl" id="fieldLogoUrl" value="<?= $e($content['logoUrl']) ?>">

    <div class="row"><label style="min-width:90px">版式预设</label>
        <div>
            <?php foreach ($presets as $pid => $meta): ?>
                <button type="button" class="poster-preset-item<?= $pid === $presetId ? ' active' : '' ?>"
                        data-preset="<?= $e($pid) ?>" data-style="<?= $e($meta['style'] ?? '') ?>"
                        style="margin:0 8px 8px 0;padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;background:#fff;cursor:pointer<?= $pid === $presetId ? ';border-color:var(--xk-link-blue);color:var(--xk-link-blue)' : '' ?>">
                    <strong><?= $e($meta['name']) ?></strong>
                    <span class="muted" style="font-size:12px"> · <?= $e($meta['desc']) ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <p class="muted">切换版式会重置字段默认位置；保存前可再拖拽微调。</p>

    <div class="row"><label style="min-width:90px">机构名称</label>
        <input type="text" name="orgName" id="fieldOrgName" maxlength="80" value="<?= $e($content['orgName']) ?>"></div>
    <div class="row"><label style="min-width:90px">主标题 *</label>
        <input type="text" name="title" id="fieldTitle" maxlength="80" required value="<?= $e($content['title']) ?>"></div>
    <div class="row"><label style="min-width:90px">副标题</label>
        <input type="text" name="subtitle" id="fieldSubtitle" maxlength="120" value="<?= $e($content['subtitle']) ?>"></div>
    <div class="row"><label style="min-width:90px">课程名称</label>
        <div id="courseList">
            <?php foreach ($content['courses'] as $course): ?>
                <div class="poster-course-row" style="margin-bottom:6px">
                    <input type="text" name="courses[]" maxlength="40" value="<?= $e($course) ?>" placeholder="课程名称">
                    <button type="button" class="poster-course-remove gray">删除</button>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="row"><button type="button" class="gray" id="addCourseBtn">+ 增加课程</button></div>
    <div class="row"><label style="min-width:90px">介绍</label>
        <textarea name="intro" id="fieldIntro" maxlength="200" style="min-height:60px"><?= $e($content['intro']) ?></textarea></div>
    <div class="row"><label style="min-width:90px">按钮文案</label>
        <input type="text" name="ctaText" id="fieldCta" maxlength="40" value="<?= $e($content['ctaText']) ?>"></div>
    <div class="row"><label style="min-width:90px">背景图</label>
        <select name="background" id="fieldBackground">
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
        </select></div>
    <div class="row">
        <button type="submit">保存设置</button>
        <button type="button" class="gray" id="posterDownloadBtn">保存海报</button>
        <a href="<?= $e($bgListUrl) ?>">管理背景图</a>
    </div>
</form>

<div class="panel">
    <h3 style="margin-top:0">预览与排版</h3>
    <p class="muted">点选图层可拖动；拖右下角蓝点可缩放。二维码为机构入口码。</p>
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
