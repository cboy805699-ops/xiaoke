<?php /** @var array $promoter @var array $referrals @var array $commissions */
use App\Tenant\TenantResolver;

$types = [1 => '固定金额', 2 => '按比例', 3 => '课时奖励'];
$commissionLabel = $types[(int)$promoter['commission_type']] ?? '未知';
if ((int)$promoter['commission_type'] === 3) {
    $commissionValueText = (int)$promoter['commission_lessons'] . ' 课时';
} elseif ((int)$promoter['commission_type'] === 2) {
    $commissionValueText = (float)$promoter['commission_value'] . '%';
} else {
    $commissionValueText = '¥' . number_format((float)$promoter['commission_value'], 2);
}
?>
<h1>推广人详情</h1>
<p>
    <a href="<?= e(TenantResolver::url('/referral/promoters')) ?>">← 返回列表</a> ｜
    <a href="<?= e(TenantResolver::url('/referral/promoters/edit/' . $promoter['id'])) ?>">编辑</a>
</p>

<div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
    <div style="font-size:20px;font-weight:700;"><?= e($promoter['name']) ?>
        <span style="font-size:13px;font-weight:400;"><?= (int)$promoter['status'] === 1 ? '启用' : '禁用' ?></span>
    </div>
    <p style="margin:10px 0 0;">
        推荐人数 <b><?= (int)$promoter['total_referrals'] ?></b> ｜
        累计佣金 <b>¥<?= number_format((float)$promoter['total_commission'], 2) ?></b> ｜
        累计课时 <b><?= (int)$promoter['total_lessons'] ?></b>
    </p>
</div>

<div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
    <h3 style="margin-top:0;">基本信息</h3>
    <p>用户名：<?= e($promoter['username'] ?? '-') ?> ｜ 手机号：<?= e($promoter['phone'] ?: '未绑定') ?></p>
    <p>推荐码：<b><?= e($promoter['code']) ?></b> ｜ 佣金类型：<?= e($commissionLabel) ?> ｜ 佣金值：<b><?= e($commissionValueText) ?></b></p>
</div>

<div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
    <h3 style="margin-top:0;">推荐记录</h3>
    <?php if ($referrals === []): ?>
    <p>暂无推荐记录</p>
    <?php else: ?>
    <table border="1" cellpadding="6" cellspacing="0">
        <tr><th>姓名</th><th>手机号</th><th>缴费金额</th><th>时间</th><th>状态</th></tr>
        <?php foreach ($referrals as $r): ?>
        <tr>
            <td><?= e($r['real_name'] ?: '未知') ?></td>
            <td><?= e($r['phone'] ?: '-') ?></td>
            <td>¥<?= number_format((float)$r['amount'], 2) ?></td>
            <td><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
            <td><?= (int)$r['status'] === 2 ? '已缴费' : '已注册' ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</div>

<div style="border:1px solid #ddd;padding:16px;">
    <h3 style="margin-top:0;">佣金记录（最近 20 条）</h3>
    <?php if ($commissions === []): ?>
    <p>暂无佣金记录</p>
    <?php else: ?>
    <table border="1" cellpadding="6" cellspacing="0">
        <tr><th>被推荐人</th><th>类型</th><th>金额</th><th>课时</th><th>时间</th><th>状态</th></tr>
        <?php foreach ($commissions as $c): ?>
        <tr>
            <td><?= e($c['referee_name'] ?: '未知') ?></td>
            <td><?= e($types[(int)$c['type']] ?? '未知') ?></td>
            <td>+¥<?= number_format((float)$c['amount'], 2) ?></td>
            <td><?= (int)$c['lessons'] > 0 ? (int)$c['lessons'] . ' 节' : '-' ?></td>
            <td><?= e(substr((string)$c['created_at'], 0, 16)) ?></td>
            <td><?= (int)$c['status'] === 1 ? '已发放' : '待发放' ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</div>
