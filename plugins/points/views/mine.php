<?php /** @var array $summary @var array $records @var int $balance */ use App\Tenant\TenantResolver; ?>
<h1>我的积分</h1>
<p>当前余额：<b><?= (int)$balance ?></b> 分 ｜ <a href="<?= e(TenantResolver::url('/points/shop')) ?>">去商城兑换</a></p>
<h3>积分来源汇总</h3>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>类型</th><th>累计积分</th></tr>
    <?php $typeNames = ['manual' => '手动调整', 'exchange' => '商品兑换', 'homework' => '作业奖励', 'checkin' => '打卡', 'recharge' => '充值']; ?>
    <?php if ($summary === []): ?><tr><td colspan="2">暂无积分记录</td></tr><?php endif; ?>
    <?php foreach ($summary as $s): ?>
    <tr>
        <td><?= e($typeNames[$s['type']] ?? $s['type']) ?></td>
        <td><?= (int)$s['total'] > 0 ? '+' : '' ?><?= (int)$s['total'] ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<h3>积分流水（最近 100 条）</h3>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>积分</th><th>类型</th><th>说明</th><th>兑换状态</th><th>时间</th></tr>
    <?php $esNames = [0 => '待核销', 1 => '已核销', 2 => '已退回']; ?>
    <?php foreach ($records as $r): ?>
    <tr>
        <td><?= (int)$r['points'] > 0 ? '+' : '' ?><?= (int)$r['points'] ?></td>
        <td><?= e($typeNames[$r['type']] ?? $r['type']) ?></td>
        <td><?= e($r['description'] ?: '-') ?></td>
        <td><?= $r['type'] === 'exchange' ? e($esNames[(int)$r['exchange_status']] ?? '-') : '-' ?></td>
        <td><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
    </tr>
    <?php endforeach; ?>
</table>
