<?php /** @var array $promoter @var int $totalReferrals @var int $paidReferrals @var array $rows @var int $page @var int $pages */
use App\Tenant\TenantResolver;
?>
<h1>我的佣金</h1>

<div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
    <?php if ((int)$promoter['commission_type'] === 3): ?>
        <div style="font-size:28px;font-weight:700;"><?= (int)$promoter['total_lessons'] ?><span style="font-size:14px;"> 节</span></div>
        <div style="color:#666;">累计课时奖励</div>
    <?php else: ?>
        <div style="font-size:28px;font-weight:700;color:var(--xk-success,#1cc88a);">¥<?= number_format((float)$promoter['total_commission'], 2) ?></div>
        <div style="color:#666;">累计佣金</div>
    <?php endif; ?>
    <p style="margin:10px 0 0;">
        推荐人数 <b><?= (int)$totalReferrals ?></b> ｜ 已缴费 <b><?= (int)$paidReferrals ?></b>
        <?php if ((int)$promoter['commission_type'] !== 3): ?> ｜ 累计课时 <b><?= (int)$promoter['total_lessons'] ?></b><?php endif; ?>
    </p>
</div>

<?php if ($rows === []): ?>
<p>暂无奖励记录</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>推荐奖励</th><th>时间</th><th>金额</th><th>课时</th><th>状态</th></tr>
    <?php foreach ($rows as $c): ?>
    <tr>
        <td>推荐奖励 - <?= e($c['referee_name'] ?? '未知') ?></td>
        <td><?= e(substr((string)$c['created_at'], 0, 16)) ?></td>
        <td><?php if ((float)$c['lessons'] > 0): ?>-<?php else: ?>+¥<?= number_format((float)$c['amount'], 2) ?><?php endif; ?></td>
        <td><?php if ((int)$c['lessons'] > 0): ?>+<?= (int)$c['lessons'] ?> 节<?php else: ?>-<?php endif; ?></td>
        <td><?= (int)$c['status'] === 1 ? '已发放' : '待发放' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($pages > 1): ?>
<p>
    <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/promoter/commissions', ['page' => $page - 1])) ?>">上一页</a><?php endif; ?>
    第 <?= $page ?> / <?= $pages ?> 页
    <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/promoter/commissions', ['page' => $page + 1])) ?>">下一页</a><?php endif; ?>
</p>
<?php endif; ?>
<p><a href="<?= e(TenantResolver::url('/referral/promoter/home')) ?>">返回推广中心</a></p>
