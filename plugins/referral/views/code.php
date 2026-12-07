<?php
/** @var string $code @var string $referralLink @var string $qrUrl @var int $referralCount @var int $paidCount @var int $totalLessons @var float $balance @var bool $isLessonsMode */
use App\Tenant\TenantResolver;

require __DIR__ . '/../../portal/views/_layout.php';
portal_layout_header('分销中心', 'page-referral', '/assets/portal/css/referral-pages.css?v=20261207');
?>
<div class="rf-page">
    <section class="rf-hero">
        <div class="rf-hero-label"><i class="fa-solid fa-bullhorn"></i> 推广收益</div>
        <div class="rf-hero-value"><?php if ($isLessonsMode): ?><?= (int)$totalLessons ?><small>节</small><?php else: ?>¥<?= number_format($balance, 2) ?><?php endif; ?></div>
        <div class="rf-hero-sub"><?= $isLessonsMode ? '累计课时奖励' : '佣金余额' ?></div>
        <div class="rf-hero-stats">
            <span>推荐人数 <b><?= (int)$referralCount ?></b></span>
            <span>已缴费 <b><?= (int)$paidCount ?></b></span>
            <?php if (!$isLessonsMode): ?><span>累计课时 <b><?= (int)$totalLessons ?></b></span><?php endif; ?>
        </div>
    </section>

    <section class="rf-section">
        <h2 class="rf-section-title"><i class="fa-solid fa-ticket"></i> 我的推荐码</h2>
        <div class="rf-card rf-code-card">
            <div class="rf-code" id="referral_code"><?= e($code) ?></div>
            <div class="rf-link" id="referral_link_text"><?= e($referralLink) ?></div>
            <div class="rf-actions">
                <button class="rf-btn" type="button" onclick="copyText('referral_code','推荐码已复制')">复制推荐码</button>
                <button class="rf-btn rf-btn-ghost" type="button" onclick="copyText('referral_link_text','推荐链接已复制')">复制链接</button>
            </div>
            <div class="rf-qr-label">推荐二维码（保存图片后分享）：</div>
            <img class="rf-qr" src="<?= e($qrUrl) ?>" alt="推荐二维码" width="200" height="200">
        </div>
    </section>

    <nav class="rf-links">
        <a href="<?= e(TenantResolver::url('/referral/commissions')) ?>">查看奖励明细 <i class="fa-solid fa-chevron-right"></i></a>
        <a href="<?= e(TenantResolver::url('/referral/withdraw')) ?>">申请提现 <i class="fa-solid fa-chevron-right"></i></a>
        <a href="<?= e(TenantResolver::url('/referral/list')) ?>">推荐记录 <i class="fa-solid fa-chevron-right"></i></a>
    </nav>
</div>

<script>
function copyText(id, tip) {
    var text = document.getElementById(id).innerText;
    var ta = document.createElement('textarea');
    ta.value = text;
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
    alert(tip);
}
</script>
<?php portal_layout_footer('referral'); ?>
