<?php /** @var string $tab @var int $referralTotal @var int $commissionTotal @var int $promoterCommissionTotal @var array $referrals @var array $commissions @var array $promoterCommissions @var int $page @var int $pages */
use App\Tenant\TenantResolver;
?>
<h1>推广明细</h1>

<p>
    推荐记录 <b><?= (int)$referralTotal ?></b> ｜
    用户佣金 <b><?= (int)$commissionTotal ?></b> ｜
    推广人佣金 <b><?= (int)$promoterCommissionTotal ?></b>
</p>

<p>
    <a href="<?= e(TenantResolver::url('/referral/details', ['tab' => 'referrals'])) ?>"<?= $tab === 'referrals' ? ' style="font-weight:700;"' : '' ?>>推荐关系</a> ｜
    <a href="<?= e(TenantResolver::url('/referral/details', ['tab' => 'commissions'])) ?>"<?= $tab === 'commissions' ? ' style="font-weight:700;"' : '' ?>>用户佣金</a> ｜
    <a href="<?= e(TenantResolver::url('/referral/details', ['tab' => 'promoter_commissions'])) ?>"<?= $tab === 'promoter_commissions' ? ' style="font-weight:700;"' : '' ?>>推广人佣金</a>
</p>

<?php if ($tab === 'referrals'): ?>
    <?php if ($referrals === []): ?>
    <p>暂无推荐记录</p>
    <?php else: ?>
    <table border="1" cellpadding="6" cellspacing="0">
        <tr><th>推荐人</th><th>被推荐人</th><th>来源</th><th>被推荐人电话</th><th>缴费金额</th><th>时间</th><th>状态</th></tr>
        <?php foreach ($referrals as $r): ?>
        <tr>
            <td><?= e($r['referrer_name']) ?>（<?= e($r['referrer_phone']) ?>）</td>
            <td><?= e($r['referee_name']) ?></td>
            <td><?= e($r['source_label']) ?></td>
            <td><?= e($r['referee_phone']) ?></td>
            <td><?= (float)$r['amount'] > 0 ? '¥' . number_format((float)$r['amount'], 2) : '-' ?></td>
            <td><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
            <td><?= (int)($r['status'] ?? 1) === 2 ? '已缴费' : '已注册' ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>

<?php elseif ($tab === 'commissions'): ?>
    <?php if ($commissions === []): ?>
    <p>暂无用户佣金</p>
    <?php else: ?>
    <table border="1" cellpadding="6" cellspacing="0">
        <tr><th>推荐人</th><th>被推荐人</th><th>金额 / 课时</th><th>时间</th><th>状态</th></tr>
        <?php foreach ($commissions as $c): ?>
        <tr>
            <td><?= e($c['referrer_name']) ?></td>
            <td><?= e($c['referee_name']) ?></td>
            <td>
                <?php if ((float)$c['amount'] > 0): ?>¥<?= number_format((float)$c['amount'], 2) ?>
                <?php elseif ((int)($c['lessons'] ?? 0) > 0): ?><?= (int)$c['lessons'] ?> 节
                <?php else: ?>¥0<?php endif; ?>
            </td>
            <td><?= e(substr((string)$c['created_at'], 0, 16)) ?></td>
            <td><?= (int)$c['status'] === 1 ? '已结算' : '待结算' ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>

<?php else: ?>
    <?php if ($promoterCommissions === []): ?>
    <p>暂无推广人佣金</p>
    <?php else: ?>
    <table border="1" cellpadding="6" cellspacing="0">
        <tr><th>推广人</th><th>被推荐人</th><th>金额</th><th>课时</th><th>时间</th><th>状态</th></tr>
        <?php foreach ($promoterCommissions as $c): ?>
        <tr>
            <td><?= e($c['promoter_name']) ?></td>
            <td><?= e($c['referee_name']) ?></td>
            <td>¥<?= number_format((float)$c['amount'], 2) ?></td>
            <td><?= (int)$c['lessons'] > 0 ? (int)$c['lessons'] . ' 节' : '-' ?></td>
            <td><?= e(substr((string)$c['created_at'], 0, 16)) ?></td>
            <td><?= (int)$c['status'] === 1 ? '已发放' : '待发放' ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
<?php endif; ?>

<?php if ($pages > 1): ?>
<p>
    <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/details', ['tab' => $tab, 'page' => $page - 1])) ?>">上一页</a><?php endif; ?>
    第 <?= $page ?> / <?= $pages ?> 页
    <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/details', ['tab' => $tab, 'page' => $page + 1])) ?>">下一页</a><?php endif; ?>
</p>
<?php endif; ?>
