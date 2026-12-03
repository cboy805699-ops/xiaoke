<?php /** @var array $rows @var string $q @var int $page @var int $pages */ use App\Tenant\TenantResolver; ?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<h1>积分管理</h1>
<p><a href="<?= e(TenantResolver::url('/points/products')) ?>">商品管理</a></p>
<form method="get" action="<?= e(TenantResolver::url('/points')) ?>">
    <input type="hidden" name="_r" value="points">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="按姓名/用户名/手机号搜索">
    <button type="submit">搜索</button>
</form>
<?php if ($rows === []): ?>
<p>暂无学员</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>ID</th><th>姓名</th><th>用户名</th><th>手机号</th><th>当前积分</th><th>操作</th></tr>
    <?php foreach ($rows as $s): ?>
    <tr>
        <td><?= (int)$s['id'] ?></td>
        <td><?= e($s['real_name']) ?></td>
        <td><?= e($s['username']) ?></td>
        <td><?= e($s['phone'] ?: '-') ?></td>
        <td><b><?= (int)$s['balance'] ?></b></td>
        <td><a href="<?= e(TenantResolver::url('/points/manage/' . $s['id'])) ?>">积分明细 / 调整</a></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($pages > 1): ?>
<p>
    <?php for ($i = 1; $i <= $pages; $i++): ?>
        <?php if ($i === $page): ?><b><?= $i ?></b><?php else: ?><a href="<?= e(TenantResolver::url('/points?page=' . $i . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
</p>
<?php endif; ?>
