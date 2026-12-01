<?php /** @var array $rows @var int $page @var int $pages */
use App\Tenant\TenantResolver;
?>
<h1>我的推荐</h1>
<?php if ($rows === []): ?>
<p>暂无推荐记录</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>姓名</th><th>手机号</th><th>时间</th><th>缴费金额</th><th>状态</th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
        <td><?= e($r['real_name'] ?? '未知') ?></td>
        <td><?= e($r['phone'] ?? '-') ?></td>
        <td><?= e(substr((string)$r['created_at'], 0, 10)) ?></td>
        <td><?php if ((float)$r['amount'] > 0): ?>¥<?= number_format((float)$r['amount'], 2) ?><?php else: ?>暂无充值<?php endif; ?></td>
        <td><?= (int)$r['status'] === 2 ? '已缴费' : '待缴费' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($pages > 1): ?>
<p>
    <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/promoter/referrals', ['page' => $page - 1])) ?>">上一页</a><?php endif; ?>
    第 <?= $page ?> / <?= $pages ?> 页
    <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/promoter/referrals', ['page' => $page + 1])) ?>">下一页</a><?php endif; ?>
</p>
<?php endif; ?>
<p><a href="<?= e(TenantResolver::url('/referral/promoter/home')) ?>">返回推广中心</a></p>
