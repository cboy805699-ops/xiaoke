<?php /** @var float $balance @var float $totalAmount @var int $totalLessons @var int $referralCount @var int $paidCount @var bool $isLessonsMode @var array $recentReferrals @var array $rows @var int $page @var int $pages */
use App\Tenant\TenantResolver;
?>
<h1>佣金列表（奖励明细）</h1>

<div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
    <?php if ($isLessonsMode): ?>
        <div style="font-size:28px;font-weight:700;"><?= (int)$totalLessons ?><span style="font-size:14px;"> 节</span></div>
        <div style="color:#666;">累计课时奖励</div>
    <?php else: ?>
        <div style="font-size:28px;font-weight:700;color:#1cc88a;">¥<?= number_format($balance, 2) ?></div>
        <div style="color:#666;">佣金余额</div>
        <p style="margin:10px 0 0;">
            <a href="<?= e(TenantResolver::url('/referral/withdraw')) ?>">申请提现</a> ｜
            <a href="<?= e(TenantResolver::url('/referral/withdraw-list')) ?>">提现记录</a>
        </p>
        <p style="margin:10px 0 0;">
            累计佣金 <b>¥<?= number_format($totalAmount, 2) ?></b> ｜
            推荐人数 <b><?= (int)$referralCount ?></b> ｜
            已缴费 <b><?= (int)$paidCount ?></b>
        </p>
    <?php endif; ?>
</div>

<?php if ($recentReferrals !== []): ?>
<h3>推荐列表（最近 10 条）</h3>
<table border="1" cellpadding="6" cellspacing="0" style="margin-bottom:16px;">
    <tr><th>姓名</th><th>手机号</th><th>状态</th></tr>
    <?php foreach ($recentReferrals as $r): ?>
    <tr>
        <td><?= e($r['real_name'] ?? '?') ?></td>
        <td><?= e($r['phone'] ?? '') ?></td>
        <td><?= (int)$r['status'] === 2 ? '已缴费' : '已注册' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<p><a href="<?= e(TenantResolver::url('/referral/list')) ?>">查看全部</a></p>
<?php endif; ?>

<h3>奖励记录</h3>
<?php if ($rows === []): ?>
<p>暂无佣金记录。<a href="<?= e(TenantResolver::url('/referral/code')) ?>">去推荐</a></p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>推荐奖励</th><th>时间</th><th>金额 / 课时</th><th>状态</th></tr>
    <?php foreach ($rows as $c): ?>
    <tr>
        <td>推荐奖励 - <?= e($c['referee_name'] ?? '未知用户') ?></td>
        <td><?= e(substr((string)$c['created_at'], 0, 16)) ?></td>
        <td><?php if ((float)$c['lessons'] > 0): ?><?= (int)$c['lessons'] ?> 节<?php else: ?>¥<?= number_format((float)$c['amount'], 2) ?><?php endif; ?></td>
        <td><?= (int)$c['status'] === 1 ? '已结算' : '待结算' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($pages > 1): ?>
<p>
    <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/commissions', ['page' => $page - 1])) ?>">上一页</a><?php endif; ?>
    第 <?= $page ?> / <?= $pages ?> 页
    <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/commissions', ['page' => $page + 1])) ?>">下一页</a><?php endif; ?>
</p>
<?php endif; ?>
<p><a href="<?= e(TenantResolver::url('/referral/code')) ?>">返回分销中心</a></p>
