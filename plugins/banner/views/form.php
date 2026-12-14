<?php /** @var array|null $item @var array $errors @var array $values @var string $action */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 pages/banner_edit.php form-card 表单
   视觉回退；字段契约不变（image_path URL + image 文件双通道、sort_order、status）。 */
admin_layout_header($item === null ? '添加轮播图' : '编辑轮播图', '教务', TenantResolver::url('/banner'), false, '/assets/portal/css/pages/banner_edit.css?v=pages-1');
$e = 'htmlspecialchars';
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-edit"></i><?= $item === null ? '添加轮播图' : '编辑轮播图' ?></div>
        <div class="page-title-actions">
            <a href="<?= $e(TenantResolver::url('/banner')) ?>" class="xk-link-btn"><i class="fa-solid fa-arrow-left"></i> 返回</a>
        </div>
    </div>
</div>

<?php foreach ($errors as $msg): ?>
<div class="flash error"><?= $e($msg) ?></div>
<?php endforeach; ?>

<div class="form-card">
    <div class="form-title">轮播图信息</div>
    <form method="post" action="<?= $e($action) ?>" enctype="multipart/form-data" id="bannerForm">
        <?= \App\Core\Csrf::field() ?>
        <div class="form-item">
            <label class="form-label">标题 *</label>
            <input type="text" class="form-input" name="title" value="<?= $e($values['title']) ?>" placeholder="请输入标题" required>
        </div>
        <div class="form-item">
            <label class="form-label">描述</label>
            <input type="text" class="form-input" name="description" value="<?= $e($values['description']) ?>" placeholder="显示在轮播图上的副标题（可选）" maxlength="255">
        </div>
        <div class="form-item">
            <label class="form-label">图片 URL *</label>
            <input type="text" class="form-input" name="image_path" id="imagePath" value="<?= $e($values['image_path']) ?>" placeholder="https://... 或 /uploads/...">
        </div>
        <div class="form-item">
            <label class="form-label">或上传图片（优先于 URL）</label>
            <div class="current-image" id="bannerPreviewWrap" style="<?= $values['image_path'] === '' ? 'display:none;' : '' ?>">
                <img src="<?= $e($values['image_path']) ?>" alt="" class="preview-image" id="bannerPreview">
            </div>
            <div class="upload-area" onclick="document.getElementById('image').click()">
                <i class="fa-solid fa-image upload-icon"></i>
                <div class="upload-text">点击上传轮播图图片</div>
            </div>
            <input type="file" id="image" name="image" accept="image/*" style="display:none;">
        </div>
        <div class="form-item">
            <label class="form-label">跳转链接</label>
            <input type="text" class="form-input" name="link_url" value="<?= $e($values['link_url']) ?>" placeholder="请输入跳转链接（可选）">
        </div>
        <div class="form-item">
            <label class="form-label">排序值</label>
            <input type="number" class="form-input" name="sort_order" value="<?= (int)$values['sort_order'] ?>" min="0" placeholder="数字越小越靠前">
        </div>
        <div class="form-item">
            <label class="form-label">状态</label>
            <select class="form-select" name="status">
                <option value="1" <?= $values['status'] === 1 ? 'selected' : '' ?>>显示</option>
                <option value="0" <?= $values['status'] === 0 ? 'selected' : '' ?>>隐藏</option>
            </select>
        </div>
        <div class="banner-form-actions">
            <a href="<?= $e(TenantResolver::url('/banner')) ?>" class="banner-btn-back">取消</a>
            <button type="submit" class="banner-btn-save"><i class="fa-solid fa-save"></i> 保存</button>
        </div>
    </form>
</div>

<script>
(function () {
  var input = document.getElementById('image');
  if (!input) return;
  input.addEventListener('change', function () {
    var file = input.files && input.files[0];
    if (!file) return;
    var wrap = document.getElementById('bannerPreviewWrap');
    var img = document.getElementById('bannerPreview');
    if (!wrap || !img) return;
    if (!/^image\//.test(file.type) && !/\.(jpe?g|png|gif|webp|heic|heif)$/i.test(file.name)) {
      alert('Please choose JPG/PNG/WEBP image');
      input.value = '';
      return;
    }
    var url = URL.createObjectURL(file);
    img.onload = function () { URL.revokeObjectURL(url); };
    img.src = url;
    wrap.style.display = '';
    var tip = document.querySelector('.upload-text');
    if (tip) tip.textContent = 'Selected: ' + file.name;
  });
})();
</script>
<?php admin_layout_footer(); ?>
