<?php

/**
 * 海报背景编辑（P11e，等价旧 poster_bg_edit.php）
 * @var int $bgId
 * @var array|null $background
 * @var string $error
 * @var string $imageUrl
 * @var string $listUrl
 * @var string $formUrl
 */
require_once __DIR__ . '/../_admin_layout.php';
admin_layout_header($bgId > 0 ? '编辑海报背景' : '上传海报背景', '内容', $listUrl);
$e = 'htmlspecialchars';
?>
<?php if ($error !== ''): ?>
    <div class="flash error"><?= $e($error) ?></div>
<?php endif; ?>
<div class="panel">
    <p class="muted">建议上传 A4 竖版图片（约 794×1123 或同比例），会员可在分销中心选择作为推荐海报背景。</p>
    <form method="post" enctype="multipart/form-data" action="<?= $e($formUrl) ?>">
        <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
        <div class="row"><label style="min-width:90px">名称 *</label>
            <input type="text" name="title" value="<?= $e($background['title'] ?? '') ?>" placeholder="如：春季练字主题" required style="flex:1;min-width:240px"></div>
        <div class="row"><label style="min-width:90px">背景图片 *</label>
            <input type="file" name="image" accept="image/*"<?= $bgId > 0 ? '' : ' required' ?>></div>
        <?php if (!empty($background['image_path'])): ?>
            <div class="row"><label style="min-width:90px">当前图片</label>
                <img src="<?= $e($imageUrl) ?>" alt="" style="max-height:120px;border-radius:4px"></div>
        <?php endif; ?>
        <div class="row"><label style="min-width:90px">排序</label>
            <input type="number" name="sort_order" value="<?= (int)($background['sort_order'] ?? 0) ?>" min="0"></div>
        <div class="row"><label style="min-width:90px">状态</label>
            <select name="status">
                <option value="1" <?= (int)($background['status'] ?? 1) === 1 ? 'selected' : '' ?>>显示</option>
                <option value="0" <?= (int)($background['status'] ?? 1) === 0 ? 'selected' : '' ?>>隐藏</option>
            </select></div>
        <div class="row"><button type="submit">保存</button></div>
    </form>
</div>
<?php admin_layout_footer(); ?>
