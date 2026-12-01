<?php /** @var array|null $item @var array $errors @var array $values @var string $action */ use App\Tenant\TenantResolver; ?>
<h1><?= $item === null ? '新增商品' : '编辑商品' ?></h1>
<p><a href="<?= e(TenantResolver::url('/points/products')) ?>">返回商品列表</a></p>
<?php if ($errors !== []): ?>
<ul style="color:red">
    <?php foreach ($errors as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>
<form method="post" action="<?= e($action) ?>">
    <input type="hidden" name="_r" value="points">
    <p>商品名称：<input type="text" name="name" value="<?= e($values['name']) ?>" required maxlength="100"></p>
    <p>商品图片地址：<input type="text" name="image_path" value="<?= e($values['image_path']) ?>" size="60" placeholder="/uploads/xx.jpg（可留空）"></p>
    <p>所需积分：<input type="number" name="points" value="<?= (int)$values['points'] ?>" min="1" required></p>
    <p>库存：<input type="number" name="stock" value="<?= (int)$values['stock'] ?>" min="0" required></p>
    <p>
        状态：
        <label><input type="radio" name="status" value="1" <?= (int)$values['status'] === 1 ? 'checked' : '' ?>> 上架</label>
        <label><input type="radio" name="status" value="0" <?= (int)$values['status'] === 0 ? 'checked' : '' ?>> 下架</label>
    </p>
    <p><button type="submit">保存</button></p>
</form>
