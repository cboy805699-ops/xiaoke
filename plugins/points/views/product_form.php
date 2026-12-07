<?php
/** @var array|null $item @var array $errors @var array $values @var string $action */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header($item === null ? '新增商品' : '编辑商品', '教务', TenantResolver::url('/points/products'));
?>
<div class="xk-card">
    <?php if ($errors !== []): ?>
    <div class="xk-flash error">
        <?php foreach ($errors as $msg): ?><div><?= e($msg) ?></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
    <form method="post" action="<?= e($action) ?>">
        <input type="hidden" name="_r" value="points">
        <div class="xk-form-row">
            <label class="xk-form-label" for="ptsName">商品名称</label>
            <input class="xk-input" id="ptsName" type="text" name="name" value="<?= e($values['name']) ?>" required maxlength="100" style="flex:1;min-width:220px">
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <label class="xk-form-label" for="ptsImage">商品图片地址</label>
            <input class="xk-input" id="ptsImage" type="text" name="image_path" value="<?= e($values['image_path']) ?>" placeholder="/uploads/xx.jpg（可留空）" style="flex:1;min-width:220px">
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <label class="xk-form-label" for="ptsPoints">所需积分</label>
            <input class="xk-input" id="ptsPoints" type="number" name="points" value="<?= (int)$values['points'] ?>" min="1" required>
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <label class="xk-form-label" for="ptsStock">库存</label>
            <input class="xk-input" id="ptsStock" type="number" name="stock" value="<?= (int)$values['stock'] ?>" min="0" required>
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <span class="xk-form-label">状态</span>
            <label><input type="radio" name="status" value="1" <?= (int)$values['status'] === 1 ? 'checked' : '' ?>> 上架</label>
            <label><input type="radio" name="status" value="0" <?= (int)$values['status'] === 0 ? 'checked' : '' ?>> 下架</label>
        </div>
        <div class="xk-form-row" style="margin-top:18px">
            <button class="xk-btn xk-btn-primary" type="submit">保存</button>
            <a class="xk-btn xk-btn-ghost" href="<?= e(TenantResolver::url('/points/products')) ?>">取消</a>
        </div>
    </form>
</div>
<?php admin_layout_footer(); ?>
