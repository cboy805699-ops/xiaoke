<?php include __DIR__ . '/_layout.php'; platform_layout_header($pageTitle, $active); ?>

<h2 style="margin:0 0 14px;font-size:16px;">订单管理</h2>
<div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
    <?php
    $cards = [
        ['累计订单', $stats['total'], '#2e3a4d'],
        ['待支付', $stats['pending'], '#f6a04d'],
        ['已支付', $stats['paid'], '#1cc88a'],
        ['已退款', $stats['refund'], '#8a94a6'],
        ['累计收款', '¥' . number_format($stats['paid_amount'], 2), '#1cc88a'],
    ];
    foreach ($cards as [$label, $num, $color]): ?>
    <div style="flex:1;min-width:130px;background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:14px;border-top:4px solid <?= $color ?>;">
        <div style="font-size:22px;font-weight:700;"><?= e((string)$num) ?></div>
        <div style="color:#666;font-size:13px;"><?= e($label) ?></div>
    </div>
    <?php endforeach; ?>
</div>

<form method="get" action="/v2.php" style="margin-bottom:12px;">
    <input type="hidden" name="_r" value="platform/orders">
    <select name="status" style="padding:8px;border:1px solid #ccc;border-radius:6px;">
        <option value="">全部状态</option>
        <option value="0" <?= $statusFilter === '0' ? 'selected' : '' ?>>待支付</option>
        <option value="1" <?= $statusFilter === '1' ? 'selected' : '' ?>>已支付</option>
        <option value="2" <?= $statusFilter === '2' ? 'selected' : '' ?>>已退款</option>
    </select>
    <input type="text" name="q" value="<?= e($keyword) ?>" placeholder="订单号 / 机构 / 手机号" style="width:240px;padding:8px 10px;border:1px solid #ccc;border-radius:6px;">
    <button type="submit" style="padding:8px 16px;background:#4e73df;color:#fff;border:none;border-radius:6px;cursor:pointer;">筛选</button>
    <span style="margin-left:12px;color:#999;font-size:13px;">共 <?= (int)$total ?> 单</span>
</form>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:8px;overflow:auto;">
<table style="width:100%;border-collapse:collapse;font-size:13px;min-width:960px;">
    <thead><tr style="background:#f8f9fb;text-align:left;">
        <th style="padding:10px 14px;">订单号</th><th style="padding:10px 14px;">机构</th><th style="padding:10px 14px;">套餐</th>
        <th style="padding:10px 14px;">金额</th><th style="padding:10px 14px;">周期</th><th style="padding:10px 14px;">支付方式</th>
        <th style="padding:10px 14px;">状态</th><th style="padding:10px 14px;">下单用户</th><th style="padding:10px 14px;">下单时间</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
        <tr><td colspan="9" style="padding:24px;text-align:center;color:#999;">暂无订单数据</td></tr>
    <?php else: foreach ($rows as $o):
        $ps = (int)$o['pay_status'];
        $psLabel = [0 => '待支付', 1 => '已支付', 2 => '已退款'][$ps] ?? '-';
        $psColor = [0 => '#f6a04d', 1 => '#1cc88a', 2 => '#8a94a6'][$ps] ?? '#999';
    ?>
        <tr style="border-top:1px solid #eef1f5;">
            <td style="padding:10px 14px;"><code><?= e((string)$o['order_no']) ?></code></td>
            <td style="padding:10px 14px;"><?= e((string)($o['tenant_name'] ?: '-')) ?></td>
            <td style="padding:10px 14px;"><?= e((string)($o['plan_name'] ?: '-')) ?></td>
            <td style="padding:10px 14px;font-weight:700;">¥<?= e(number_format((float)$o['amount'], 2)) ?></td>
            <td style="padding:10px 14px;"><?= e((string)$o['period'] === 'yearly' ? '年付' : '月付') ?></td>
            <td style="padding:10px 14px;"><?= e([1 => '微信', 2 => '支付宝'][$o['pay_method']] ?? (string)$o['pay_method']) ?></td>
            <td style="padding:10px 14px;"><span style="color:#fff;background:<?= $psColor ?>;padding:2px 10px;border-radius:10px;font-size:12px;"><?= $psLabel ?></span></td>
            <td style="padding:10px 14px;"><?= e((string)($o['user_name'] ?: $o['user_phone'] ?: '-')) ?></td>
            <td style="padding:10px 14px;color:#666;"><?= e((string)$o['created_at']) ?></td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
</table>
</div>

<?php if ($pages > 1): ?>
<div style="margin-top:14px;font-size:13px;">
    <?php for ($i = 1; $i <= $pages; $i++):
        $href = '/v2.php?_r=platform/orders&page=' . $i . ($statusFilter !== '' ? '&status=' . e($statusFilter) : '') . ($keyword !== '' ? '&q=' . urlencode($keyword) : '');
    ?>
        <?php if ($i === $page): ?><b style="color:#4e73df;"><?= $i ?></b><?php else: ?><a href="<?= $href ?>" style="color:#4e73df;text-decoration:none;margin-right:4px;"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
</div>
<?php endif; ?>

<?php platform_layout_footer(); ?>
