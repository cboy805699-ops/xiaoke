<?php /** @var array $promoter @var int $totalReferrals @var int $paidReferrals @var array $recentReferrals @var array $recentCommissions @var string $referralLink */
use App\Tenant\TenantResolver;
use Plugin\referral\services\ReferralService;
?>
<h1>推广人中心</h1>
<p><a href="<?= e(TenantResolver::url('/referral/promoter/logout')) ?>">退出</a></p>

<div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
    <div style="font-size:18px;font-weight:700;"><?= e(mb_substr((string)$promoter['name'], 0, 1)) ?> <?= e($promoter['name']) ?></div>
    <div style="color:#666;">推荐码：<b id="promoter_code"><?= e($promoter['code']) ?></b></div>
    <p style="margin:12px 0 0;">
        总推荐数 <b><?= (int)$totalReferrals ?></b> ｜
        累计佣金 <b>¥<?= number_format((float)$promoter['total_commission'], 2) ?></b> ｜
        已缴费 <b><?= (int)$paidReferrals ?></b>
        <?php if ((int)$promoter['total_lessons'] > 0): ?> ｜ 累计课时 <b><?= (int)$promoter['total_lessons'] ?></b><?php endif; ?>
    </p>
</div>

<div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
    <h3 style="margin-top:0;">快捷操作</h3>
    <p>
        <button type="button" onclick="copyLink()">分享推荐链接</button>
        <a href="<?= e(TenantResolver::url('/referral/promoter/referrals')) ?>">我的推荐</a>
        <a href="<?= e(TenantResolver::url('/referral/promoter/commissions')) ?>">佣金记录</a>
        <a href="<?= e(ReferralService::qrUrl($referralLink, 300)) ?>" target="_blank" rel="noopener">保存二维码</a>
    </p>
    <p style="word-break:break-all;" id="referral_link_text"><?= e($referralLink) ?></p>
</div>

<h3>最近推荐</h3>
<?php if ($recentReferrals === []): ?>
<p>暂无推荐记录</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0" style="margin-bottom:16px;">
    <tr><th>姓名</th><th>时间</th><th>状态</th></tr>
    <?php foreach ($recentReferrals as $r): ?>
    <tr>
        <td><?= e($r['real_name'] ?? '?') ?></td>
        <td><?= e(substr((string)$r['created_at'], 0, 10)) ?></td>
        <td><?= (int)$r['status'] === 2 ? '已缴费' : '已注册' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<p><a href="<?= e(TenantResolver::url('/referral/promoter/referrals')) ?>">查看全部</a></p>
<?php endif; ?>

<h3>最近佣金</h3>
<?php if ($recentCommissions === []): ?>
<p>暂无佣金记录</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>被推荐人</th><th>金额</th><th>课时</th><th>时间</th></tr>
    <?php foreach ($recentCommissions as $c): ?>
    <tr>
        <td><?= e($c['referee_name'] ?? '未知') ?></td>
        <td>+¥<?= number_format((float)$c['amount'], 2) ?></td>
        <td><?= (int)$c['lessons'] > 0 ? '+' . (int)$c['lessons'] . ' 节' : '-' ?></td>
        <td><?= e(substr((string)$c['created_at'], 0, 16)) ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

<script>
function copyLink() {    var link = document.getElementById('referral_link_text').innerText;
    var ta = document.createElement('textarea');
    ta.value = link;
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); alert('推荐链接已复制：' + link); }
    catch (err) { prompt('请手动复制链接:', link); }
    document.body.removeChild(ta);
}
</script>
