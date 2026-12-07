<?php
/** @var float $balance @var float $totalAmount @var int $totalLessons @var int $referralCount @var int $paidCount @var bool $isLessonsMode @var array $recentReferrals @var array $rows @var int $page @var int $pages */
use App\Tenant\TenantResolver;

require __DIR__ . '/../../portal/views/_layout.php';
portal_layout_header('奖励明细', 'page-referral', '/assets/portal/css/referral-pages.css?v=20261207');
?>
<div class="rf-page">
    <section class="rf-hero">
        <div class="rf-hero-label"><i class="fa-solid fa-coins"></i> 推广收益</div>
        <div class="rf-hero-value"><?php if ($isLessonsMode): ?><?= (int)$totalLessons ?><small>节</small><?php else: ?>¥<?= number_format($balance, 2) ?><?php endif; ?></div>
        <div class="rf-hero-sub"><?= $isLessonsMode ? '累计课时奖励' : '佣金余额' ?></div>
        <?php if (!$isLessonsMode): ?>
        <div class="rf-hero-stats">
            <span>累计佣金 <b>¥<?= number_format($totalAmount, 2) ?></b></span>
            <span>推荐人数 <b><?= (int)$referralCount ?></b></span>
            <span>已缴费 <b><?= (int)$paidCount ?></b></span>
        </div>
        <div class="rf-actions">
            <a class="rf-btn" href="<?= e(TenantResolver::url('/referral/withdraw')) ?>">申请提现</a>
            <a class="rf-btn rf-btn-ghost" href="<?= e(TenantResolver::url('/referral/withdraw-list')) ?>">提现记录</a>
        </div>
        <?php endif; ?>
    </section>

    <?php if ($recentReferrals !== []): ?>
    <section class="rf-section">
        <h2 class="rf-section-title"><i class="fa-solid fa-users"></i> 推荐列表（最近 10 条）</h2>
        <div class="rf-card rf-flush">
            <div class="rf-row rf-row-head"><span>姓名</span><span>手机号</span><span>状态</span></div>
            <?php foreach ($recentReferrals as $r): ?>
            <div class="rf-row">
                <span><?= e($r['real_name'] ?? '?') ?></span>
                <span><?= e($r['phone'] ?? '') ?></span>
                <span class="rf-tag <?= (int)$r['status'] === 2 ? 'is-ok' : '' ?>"><?= (int)$r['status'] === 2 ? '已缴费' : '已注册' ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <a class="rf-more" href="<?= e(TenantResolver::url('/referral/list')) ?>">查看全部 <i class="fa-solid fa-chevron-right"></i></a>
    </section>
    <?php endif; ?>

    <section class="rf-section">
        <h2 class="rf-section-title"><i class="fa-solid fa-list"></i> 奖励记录</h2>
        <?php if ($rows === []): ?>
        <div class="rf-empty"><i class="fa-regular fa-gift"></i><p>暂无佣金记录</p><a href="<?= e(TenantResolver::url('/referral/code')) ?>">去推荐</a></div>
        <?php else: ?>
        <div class="rf-card rf-flush">
            <div class="rf-row rf-row-head"><span>推荐奖励</span><span>金额 / 课时</span><span>状态</span></div>
            <?php foreach ($rows as $c): ?>
            <div class="rf-row">
                <span class="rf-row-main">
                    <b>推荐奖励 - <?= e($c['referee_name'] ?? '未知用户') ?></b>
                    <small><?= e(substr((string)$c['created_at'], 0, 16)) ?></small>
                </span>
                <span class="rf-amount"><?php if ((float)$c['lessons'] > 0): ?><?= (int)$c['lessons'] ?> 节<?php else: ?>¥<?= number_format((float)$c['amount'], 2) ?><?php endif; ?></span>
                <span class="rf-tag <?= (int)$c['status'] === 1 ? 'is-ok' : '' ?>"><?= (int)$c['status'] === 1 ? '已结算' : '待结算' ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ($pages > 1): ?>
        <div class="rf-pager">
            <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/commissions', ['page' => $page - 1])) ?>">上一页</a><?php endif; ?>
            <span>第 <?= $page ?> / <?= $pages ?> 页</span>
            <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/commissions', ['page' => $page + 1])) ?>">下一页</a><?php endif; ?>
        </div>
        <?php endif; ?>
        <a class="rf-more" href="<?= e(TenantResolver::url('/referral/code')) ?>">返回分销中心 <i class="fa-solid fa-chevron-right"></i></a>
    </section>
</div>
<?php portal_layout_footer('referral'); ?>
