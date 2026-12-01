<?php /** @var array $rows @var int $page @var int $pages */
use App\Tenant\TenantResolver;
?>
<h1>推荐列表</h1>
<?php if ($rows === []): ?>
<p>暂无推荐记录。<a href="<?= e(TenantResolver::url('/referral/code')) ?>">去推荐</a></p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>姓名</th><th>手机号</th><th>注册时间</th><th>缴费金额</th><th>状态</th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
        <td><?= e($r['real_name'] ?? '未知用户') ?></td>
        <td><?= e($r['phone'] ?? '-') ?></td>
        <td><?= e(substr((string)$r['created_at'], 0, 10)) ?></td>
        <td><?= (float)$r['amount'] > 0 ? '¥' . number_format((float)$r['amount'], 2) : '-' ?></td>
        <td><?= (int)$r['status'] === 2 ? '已缴费' : '待缴费' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($pages > 1): ?>
<p>
    <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/list', ['page' => $page - 1])) ?>">上一页</a><?php endif; ?>
    第 <?= $page ?> / <?= $pages ?> 页
    <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/list', ['page' => $page + 1])) ?>">下一页</a><?php endif; ?>
</p>
<?php endif; ?>
<p><a href="<?= e(TenantResolver::url('/referral/code')) ?>">返回分销中心</a></p>
