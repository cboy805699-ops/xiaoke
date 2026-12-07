<?php
/** @var array $summary @var array $records @var int $balance */
use App\Tenant\TenantResolver;

require __DIR__ . '/../../portal/views/_layout.php';
portal_layout_header('我的积分', 'page-points', '/assets/portal/css/points-pages.css?v=20261207');
$typeNames = ['manual' => '手动调整', 'exchange' => '商品兑换', 'homework' => '作业奖励', 'checkin' => '打卡', 'recharge' => '充值'];
$esNames = [0 => '待核销', 1 => '已核销', 2 => '已退回'];
?>
<div class="pts-page">
    <section class="pts-hero">
        <div class="pts-hero-label"><i class="fa-solid fa-star"></i> 当前余额</div>
        <div class="pts-hero-balance"><?= (int)$balance ?><small>分</small></div>
        <a class="pts-hero-link" href="<?= e(TenantResolver::url('/points/shop')) ?>">去商城兑换 <i class="fa-solid fa-chevron-right"></i></a>
    </section>

    <section class="pts-section">
        <h2 class="pts-section-title"><i class="fa-solid fa-chart-simple"></i> 积分来源汇总</h2>
        <?php if ($summary === []): ?>
        <div class="pts-empty"><i class="fa-regular fa-star"></i><p>暂无积分记录</p></div>
        <?php else: ?>
        <div class="pts-summary">
            <?php foreach ($summary as $s): ?>
            <div class="pts-summary-row">
                <span><?= e($typeNames[$s['type']] ?? $s['type']) ?></span>
                <strong class="<?= (int)$s['total'] > 0 ? 'is-plus' : 'is-minus' ?>"><?= (int)$s['total'] > 0 ? '+' : '' ?><?= (int)$s['total'] ?></strong>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <section class="pts-section">
        <h2 class="pts-section-title"><i class="fa-solid fa-clock-rotate-left"></i> 积分流水（最近 100 条）</h2>
        <?php if ($records === []): ?>
        <div class="pts-empty"><i class="fa-regular fa-clock"></i><p>暂无流水</p></div>
        <?php else: ?>
        <div class="pts-records">
            <?php foreach ($records as $r): ?>
            <div class="pts-record">
                <div class="pts-record-main">
                    <div class="pts-record-title"><?= e($r['description'] ?: '-') ?></div>
                    <div class="pts-record-sub">
                        <?= e($typeNames[$r['type']] ?? $r['type']) ?>
                        <?php if ($r['type'] === 'exchange'): ?>
                            · <span class="pts-status status-<?= (int)$r['exchange_status'] ?>"><?= e($esNames[(int)$r['exchange_status']] ?? '-') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="pts-record-side">
                    <strong class="<?= (int)$r['points'] > 0 ? 'is-plus' : 'is-minus' ?>"><?= (int)$r['points'] > 0 ? '+' : '' ?><?= (int)$r['points'] ?></strong>
                    <time><?= e(substr((string)$r['created_at'], 0, 16)) ?></time>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</div>
<?php portal_layout_footer('points_record'); ?>
