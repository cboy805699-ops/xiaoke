<?php
/** @var string $tab @var int $referralTotal @var int $commissionTotal @var int $promoterCommissionTotal @var array $referrals @var array $commissions @var array $promoterCommissions @var int $page @var int $pages */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('推广明细', '教务', '', false);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-chart-simple"></i>推广明细</h1>
</div>
<?php
$tabs = [
    'referrals' => ['推荐关系', $referrals],
    'commissions' => ['用户佣金', $commissions],
    'promoter_commissions' => ['推广人佣金', $promoterCommissions],
];
?>
<div class="xk-card">
    <div class="xk-card-head"><strong>数据概览</strong></div>
    <div class="xk-grid" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr))">
        <div class="xk-stat"><b><?= (int)$referralTotal ?></b><span>推荐记录</span></div>
        <div class="xk-stat"><b><?= (int)$commissionTotal ?></b><span>用户佣金</span></div>
        <div class="xk-stat"><b><?= (int)$promoterCommissionTotal ?></b><span>推广人佣金</span></div>
    </div>
</div>

<div class="xk-form-row" style="margin-top:14px">
    <?php foreach ($tabs as $key => [$label]): ?>
    <a class="xk-btn <?= $tab === $key ? 'xk-btn-primary' : 'xk-btn-ghost' ?>" href="<?= e(TenantResolver::url('/referral/details', ['tab' => $key])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<div class="xk-card xk-card-flush" style="margin-top:14px">
    <?php if (($tabs[$tab][1] ?? []) === []): ?>
    <div class="xk-empty"><span class="xk-empty-icon"><i class="fa-regular fa-list"></i></span><p>暂无记录</p></div>
    <?php elseif ($tab === 'referrals'): ?>
    <table class="xk-table">
        <thead><tr><th>推荐人</th><th>被推荐人</th><th>来源</th><th>被推荐人电话</th><th>缴费金额</th><th>时间</th><th>状态</th></tr></thead>
        <tbody>
        <?php foreach ($referrals as $r): ?>
        <tr>
            <td><?= e($r['referrer_name']) ?>（<?= e($r['referrer_phone']) ?>）</td>
            <td><?= e($r['referee_name']) ?></td>
            <td><?= e($r['source_label']) ?></td>
            <td><?= e($r['referee_phone']) ?></td>
            <td class="xk-num"><?= (float)$r['amount'] > 0 ? '¥' . number_format((float)$r['amount'], 2) : '-' ?></td>
            <td><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
            <td><span class="xk-tag <?= (int)($r['status'] ?? 1) === 2 ? 'xk-tag-success' : 'xk-tag-muted' ?>"><?= (int)($r['status'] ?? 1) === 2 ? '已缴费' : '已注册' ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php elseif ($tab === 'commissions'): ?>
    <table class="xk-table">
        <thead><tr><th>推荐人</th><th>被推荐人</th><th>金额 / 课时</th><th>时间</th><th>状态</th></tr></thead>
        <tbody>
        <?php foreach ($commissions as $c): ?>
        <tr>
            <td><?= e($c['referrer_name']) ?></td>
            <td><?= e($c['referee_name']) ?></td>
            <td class="xk-num"><?php if ((float)$c['amount'] > 0): ?>¥<?= number_format((float)$c['amount'], 2) ?><?php elseif ((int)($c['lessons'] ?? 0) > 0): ?><?= (int)$c['lessons'] ?> 节<?php else: ?>¥0<?php endif; ?></td>
            <td><?= e(substr((string)$c['created_at'], 0, 16)) ?></td>
            <td><span class="xk-tag <?= (int)$c['status'] === 1 ? 'xk-tag-success' : 'xk-tag-warning' ?>"><?= (int)$c['status'] === 1 ? '已结算' : '待结算' ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <table class="xk-table">
        <thead><tr><th>推广人</th><th>被推荐人</th><th>金额</th><th>课时</th><th>时间</th><th>状态</th></tr></thead>
        <tbody>
        <?php foreach ($promoterCommissions as $c): ?>
        <tr>
            <td><?= e($c['promoter_name']) ?></td>
            <td><?= e($c['referee_name']) ?></td>
            <td class="xk-num">¥<?= number_format((float)$c['amount'], 2) ?></td>
            <td><?= (int)$c['lessons'] > 0 ? (int)$c['lessons'] . ' 节' : '-' ?></td>
            <td><?= e(substr((string)$c['created_at'], 0, 16)) ?></td>
            <td><span class="xk-tag <?= (int)$c['status'] === 1 ? 'xk-tag-success' : 'xk-tag-warning' ?>"><?= (int)$c['status'] === 1 ? '已发放' : '待发放' ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php if ($pages > 1): ?>
<div class="xk-pager">
    <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/details', ['tab' => $tab, 'page' => $page - 1])) ?>">上一页</a><?php endif; ?>
    <span class="is-current">第 <?= $page ?> / <?= $pages ?> 页</span>
    <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/details', ['tab' => $tab, 'page' => $page + 1])) ?>">下一页</a><?php endif; ?>
</div>
<?php endif; ?>
<?php admin_layout_footer(); ?>
