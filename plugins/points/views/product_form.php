<?php
/**
 * 商品添加/编辑（旧 pages/point_product_edit.php 逐项复刻 · PARITY-R1 §4.2 批次 B）。
 * 结构对齐旧版：页头（右上返回）→ 商品信息卡：名称* / 商品图片（现有图预览 +
 * 「点击上传商品图片」accept=image/*，multipart 走旧 uploadFile('products') 语义）/
 * 所需积分* min1 / 库存数量* min0 / 状态下拉（上架/下架）→ 取消 + 「保存修改/立即添加」。
 * 校验文案（请输入商品名称 / 积分必须大于0 / 上传失败报错）在控制器与旧版一致。
 *
 * @var array|null $item @var array $errors @var array $values @var string $action
 */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$isEdit = $item !== null;
$pageTitleText = $isEdit ? '编辑商品' : '添加商品';
$listUrl = TenantResolver::url('/points/products');

$flash = \App\Auth\Session::get('flash');
if ($flash !== null) {
    \App\Auth\Session::forget('flash');
}

admin_layout_header($pageTitleText, '教务', '', false);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-gift" style="color:var(--xk-primary,#2563eb)"></i><?= e($pageTitleText) ?></h1>
  <div class="xk-page-actions">
    <a class="xk-link-btn" href="<?= e($listUrl) ?>"><i class="fa-solid fa-arrow-left"></i> 返回</a>
  </div>
</div>

<?php admin_layout_flash($flash); ?>
<?php if ($errors !== []): ?>
<div class="xk-flash error">
  <?php foreach ($errors as $msg): ?><div><?= e($msg) ?></div><?php endforeach; ?>
</div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="xk-card" id="productForm" style="margin-top:14px">
  <input type="hidden" name="_r" value="points">
  <div class="xk-card-head"><strong>商品信息</strong></div>
  <div style="padding:0 16px 16px">
    <div class="xk-form-row" style="margin-top:12px">
      <label class="xk-form-label" for="ppe_name">商品名称 *</label>
      <input class="xk-input" id="ppe_name" type="text" name="name" value="<?= e($values['name']) ?>" placeholder="请输入商品名称" required style="flex:1;min-width:220px">
    </div>

    <div class="xk-form-row" style="margin-top:12px">
      <span class="xk-form-label">商品图片</span>
      <span style="flex:1;min-width:220px">
        <?php if ((string)$values['image_path'] !== ''): ?>
        <div style="margin-bottom:8px"><img src="<?= e($values['image_path']) ?>" alt="" style="max-width:120px;max-height:120px;border-radius:8px;border:1px solid var(--xk-border,#e5e7eb)"></div>
        <?php endif; ?>
        <label class="xk-btn xk-btn-ghost xk-btn-sm" for="ppe_image" style="cursor:pointer">
          <i class="fa-solid fa-image"></i> 点击上传商品图片
        </label>
        <input type="file" id="ppe_image" name="image" accept="image/*" hidden>
      </span>
    </div>

    <div class="xk-form-row" style="margin-top:12px">
      <span style="flex:1;min-width:160px">
        <label class="xk-form-label" for="ppe_points">所需积分 *</label>
        <input class="xk-input" id="ppe_points" type="number" name="points" min="1" value="<?= (int)$values['points'] ?>" placeholder="所需积分" required style="width:100%">
      </span>
      <span style="flex:1;min-width:160px">
        <label class="xk-form-label" for="ppe_stock">库存数量 *</label>
        <input class="xk-input" id="ppe_stock" type="number" name="stock" min="0" value="<?= (int)$values['stock'] ?>" placeholder="库存" required style="width:100%">
      </span>
    </div>

    <div class="xk-form-row" style="margin-top:12px">
      <label class="xk-form-label" for="ppe_status">状态</label>
      <select class="xk-select" id="ppe_status" name="status">
        <option value="1" <?= (int)$values['status'] === 1 ? 'selected' : '' ?>>上架</option>
        <option value="0" <?= (int)$values['status'] === 0 ? 'selected' : '' ?>>下架</option>
      </select>
    </div>

    <div class="xk-form-row" style="margin-top:18px">
      <a class="xk-btn xk-btn-ghost" href="<?= e($listUrl) ?>">取消</a>
      <button type="submit" class="xk-btn xk-btn-primary"><?= $isEdit ? '保存修改' : '立即添加' ?></button>
    </div>
  </div>
</form>
<?php admin_layout_footer(); ?>
