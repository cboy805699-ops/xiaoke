<?php

/**
 * 海报背景编辑（P11e，等价旧 poster_bg_edit.php:64-115）。
 * R3-5 视觉还原：form-card/form-item 表单卡 + 页头保存按钮（form="posterBgForm"）
 * + upload-area 点击触发隐藏文件域；页级 CSS 拷贝至 assets/portal/css/pages/。
 *
 * @var int $bgId
 * @var array|null $background
 * @var string $error
 * @var string $imageUrl
 * @var string $listUrl
 * @var string $formUrl
 */
require_once __DIR__ . '/../_admin_layout.php';
admin_layout_header($bgId > 0 ? '编辑海报背景' : '上传海报背景', '内容', '', false, '/assets/portal/css/pages/poster_bg_edit.css?v=pages-1');
$e = 'htmlspecialchars';
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-upload"></i><?= $e($bgId > 0 ? '编辑海报背景' : '上传海报背景') ?></h1>
  <div class="xk-page-actions">
    <button type="submit" form="posterBgForm" class="xk-btn xk-btn-primary xk-btn-sm"><i class="fa-solid fa-save"></i> 保存</button>
  </div>
</div>

<?php if ($error !== ''): ?>
<div class="xk-flash error"><?= $e($error) ?></div>
<?php endif; ?>

<div class="form-card">
    <div class="form-title">背景图信息</div>
    <p class="form-tip">建议上传 A4 竖版图片（约 794×1123 或同比例），会员可在分销中心选择作为推荐海报背景。</p>
    <form method="post" enctype="multipart/form-data" id="posterBgForm" action="<?= $e($formUrl) ?>">
        <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
        <div class="form-item">
            <label class="form-label">名称 *</label>
            <input type="text" class="form-input" name="title" value="<?= $e($background['title'] ?? '') ?>" placeholder="如：春季练字主题" required>
        </div>

        <div class="form-item">
            <label class="form-label">背景图片 *</label>
            <?php if (!empty($background['image_path'])): ?>
            <div class="current-image">
                <img src="<?= $e($imageUrl) ?>" alt="" class="preview-image">
            </div>
            <?php endif; ?>
            <div class="upload-area" onclick="document.getElementById('posterBgImage').click()">
                <i class="fa-solid fa-image upload-icon"></i>
                <div class="upload-text">点击上传海报背景图</div>
            </div>
            <input type="file" id="posterBgImage" name="image" accept="image/*" style="display:none;"<?= $bgId > 0 ? '' : ' required' ?>>
        </div>

        <div class="form-item">
            <label class="form-label">排序</label>
            <input type="number" class="form-input" name="sort_order" value="<?= (int)($background['sort_order'] ?? 0) ?>" min="0">
        </div>

        <div class="form-item">
            <label class="form-label">状态</label>
            <select class="form-select" name="status">
                <option value="1" <?= (int)($background['status'] ?? 1) === 1 ? 'selected' : '' ?>>显示</option>
                <option value="0" <?= (int)($background['status'] ?? 1) === 0 ? 'selected' : '' ?>>隐藏</option>
            </select>
        </div>
    </form>
</div>
<?php admin_layout_footer(); ?>
