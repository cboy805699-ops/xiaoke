<?php /** @var array $rows */ use App\Tenant\TenantResolver; ?>
<h1>商品管理</h1>
<p><a href="<?= e(TenantResolver::url('/points/products/create')) ?>">+ 新增商品</a> ｜ <a href="<?= e(TenantResolver::url('/points')) ?>">返回积分管理</a></p>
<?php if ($rows === []): ?>
<p>暂无商品</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>ID</th><th>商品图</th><th>名称</th><th>所需积分</th><th>库存</th><th>状态</th><th>操作</th></tr>
    <?php foreach ($rows as $p): ?>
    <tr>
        <td><?= (int)$p['id'] ?></td>
        <td>
            <?php if ((string)$p['image_path'] !== ''): ?>
                <img src="<?= e($p['image_path']) ?>" alt="" style="max-width:60px;max-height:60px">
            <?php else: ?>-<?php endif; ?>
        </td>
        <td><?= e($p['name']) ?></td>
        <td><?= (int)$p['points'] ?></td>
        <td><?= (int)$p['stock'] ?></td>
        <td><?= (int)$p['status'] === 1 ? '上架' : '下架' ?></td>
        <td>
            <a href="<?= e(TenantResolver::url('/points/products/edit/' . $p['id'])) ?>">编辑</a>
            <form method="post" action="<?= e(TenantResolver::url('/points/products/toggle/' . $p['id'])) ?>" style="display:inline">
                <button type="submit"><?= (int)$p['status'] === 1 ? '下架' : '上架' ?></button>
            </form>
            <form method="post" action="<?= e(TenantResolver::url('/points/products/delete/' . $p['id'])) ?>" style="display:inline"
                  onsubmit="return confirm('删除商品不可恢复，确认？')">
                <button type="submit">删除</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
