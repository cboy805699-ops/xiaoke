<?php /** @var array $products @var int $balance */ use App\Tenant\TenantResolver; ?>
<h1>积分商城</h1>
<p>当前积分余额：<b><?= (int)$balance ?></b> 分 ｜ <a href="<?= e(TenantResolver::url('/points/mine')) ?>">我的积分明细</a></p>
<?php if ($products === []): ?>
<p>暂无可兑换商品</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>商品图</th><th>名称</th><th>所需积分</th><th>库存</th><th>操作</th></tr>
    <?php foreach ($products as $p): ?>
    <tr>
        <td>
            <?php if ((string)$p['image_path'] !== ''): ?>
                <img src="<?= e($p['image_path']) ?>" alt="" style="max-width:80px;max-height:80px">
            <?php else: ?>-<?php endif; ?>
        </td>
        <td><?= e($p['name']) ?></td>
        <td><b><?= (int)$p['points'] ?></b> 分</td>
        <td><?= (int)$p['stock'] > 0 ? (int)$p['stock'] : '无货' ?></td>
        <td>
            <?php if ((int)$p['stock'] > 0 && (int)$balance >= (int)$p['points']): ?>
            <form method="post" action="<?= e(TenantResolver::url('/points/shop/exchange/' . $p['id'])) ?>"
                  onsubmit="return confirm('确认用 <?= (int)$p['points'] ?> 积分兑换「<?= e($p['name']) ?>」？')">
                <button type="submit">兑换</button>
            </form>
            <?php elseif ((int)$p['stock'] <= 0): ?>
                <span>暂无库存</span>
            <?php else: ?>
                <span>积分不足（差 <?= (int)$p['points'] - (int)$balance ?> 分）</span>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
