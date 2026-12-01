<?php /** @var string $code @var string $referralLink @var string $qrUrl @var int $referralCount @var int $paidCount @var int $totalLessons @var float $balance @var bool $isLessonsMode */
use App\Tenant\TenantResolver;
?>
<h1>分销中心</h1>
<div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
    <?php if ($isLessonsMode): ?>
        <div style="font-size:28px;font-weight:700;"><?= (int)$totalLessons ?><span style="font-size:14px;"> 节</span></div>
        <div style="color:#666;">累计课时奖励</div>
    <?php else: ?>
        <div style="font-size:28px;font-weight:700;color:#1cc88a;">¥<?= number_format($balance, 2) ?></div>
        <div style="color:#666;">佣金余额</div>
    <?php endif; ?>
    <p style="margin:12px 0 0;">
        推荐人数 <b><?= (int)$referralCount ?></b> ｜ 已缴费 <b><?= (int)$paidCount ?></b>
        <?php if (!$isLessonsMode): ?> ｜ 累计课时 <b><?= (int)$totalLessons ?></b><?php endif; ?>
    </p>
</div>

<div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
    <h3 style="margin-top:0;">我的推荐码</h3>
    <p style="font-size:24px;font-weight:700;letter-spacing:2px;" id="referral_code"><?= e($code) ?></p>
    <p id="referral_link_text"><?= e($referralLink) ?></p>
    <p>
        <button type="button" onclick="copyText('referral_code','推荐码已复制')">复制推荐码</button>
        <button type="button" onclick="copyText('referral_link_text','推荐链接已复制')">复制链接</button>
    </p>
    <p>推荐二维码（保存图片后分享）：</p>
    <img src="<?= e($qrUrl) ?>" alt="推荐二维码" width="200" height="200">
</div>

<p>
    <a href="<?= e(TenantResolver::url('/referral/commissions')) ?>">查看奖励明细</a> ｜
    <a href="<?= e(TenantResolver::url('/referral/withdraw')) ?>">申请提现</a> ｜
    <a href="<?= e(TenantResolver::url('/referral/list')) ?>">推荐记录</a>
</p>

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
