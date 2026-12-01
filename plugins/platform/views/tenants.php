<?php include __DIR__ . '/_layout.php'; platform_layout_header($pageTitle, $active); ?>

<h2 style="margin:0 0 14px;font-size:16px;">租户机构</h2>
<p style="color:#666;font-size:13px;margin-top:0;">管理入驻教培机构；点击状态卡筛选，支持关键字搜索（机构名/标识/归属手机号）。</p>

<div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
    <?php
    $cards = [
        ['' => '全部', 'n' => $stats['total'], 'c' => '#2e3a4d'],
        ['1' => '正常', 'n' => $stats['active'], 'c' => '#1cc88a'],
        ['2' => '试用', 'n' => $stats['trial'], 'c' => '#4e73df'],
        ['0' => '停用', 'n' => $stats['disabled'], 'c' => '#8a94a6'],
    ];
    foreach ($cards as $card):
        $st = (string)key($card); $label = current($card);
    ?>
    <a href="/v2.php?_r=platform/tenants<?= $st !== '' ? '&status=' . $st : '' ?><?= $keyword !== '' ? '&q=' . urlencode($keyword) : '' ?>"
       style="flex:1;min-width:130px;background:#fff;border:1px solid <?= $statusFilter === $st ? $card['c'] : '#e3e8ee' ?>;border-radius:8px;padding:14px;text-decoration:none;color:inherit;">
        <div style="font-size:24px;font-weight:700;"><?= (int)$card['n'] ?></div>
        <div style="color:#666;font-size:13px;"><?= e($label) ?></div>
    </a>
    <?php endforeach; ?>
</div>

<form method="get" action="/v2.php" style="margin-bottom:12px;">
    <input type="hidden" name="_r" value="platform/tenants">
    <?php if ($statusFilter !== ''): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
    <input type="text" name="q" value="<?= e($keyword) ?>" placeholder="搜索机构名 / 标识 / 手机号"
           style="width:280px;padding:8px 10px;border:1px solid #ccc;border-radius:6px;">
    <button type="submit" style="padding:8px 16px;background:#4e73df;color:#fff;border:none;border-radius:6px;cursor:pointer;">搜索</button>
    <?php if ($keyword !== ''): ?><a href="/v2.php?_r=platform/tenants<?= $statusFilter !== '' ? '&status=' . e($statusFilter) : '' ?>" style="margin-left:8px;font-size:13px;color:#4e73df;">清除</a><?php endif; ?>
    <span style="margin-left:12px;color:#999;font-size:13px;">共 <?= (int)$total ?> 家</span>
</form>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:8px;overflow:auto;">
<table style="width:100%;border-collapse:collapse;font-size:13px;min-width:900px;">
    <thead><tr style="background:#f8f9fb;text-align:left;">
        <th style="padding:10px 14px;">机构</th><th style="padding:10px 14px;">标识</th><th style="padding:10px 14px;">归属</th>
        <th style="padding:10px 14px;">套餐</th><th style="padding:10px 14px;">状态</th><th style="padding:10px 14px;">到期</th><th style="padding:10px 14px;">操作</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
        <tr><td colspan="7" style="padding:24px;text-align:center;color:#999;">暂无租户数据</td></tr>
    <?php else: foreach ($rows as $t):
        $status = (int)$t['status'];
        $statusColor = [0 => '#8a94a6', 1 => '#1cc88a', 2 => '#4e73df'][$status];
        $expiresRaw = (string)($t['expires_at'] ?? '');
        $expiresSoon = $expiresRaw !== '' && strtotime($expiresRaw) !== false && strtotime($expiresRaw) < strtotime('+30 days');
        if (!empty($t['owner_name']) || !empty($t['owner_phone'])) {
            $ownerName = (string)($t['owner_name'] ?: $t['owner_phone']);
        } elseif (!empty($t['admin_summary'])) {
            $ownerName = (string)$t['admin_summary'];
        } else {
            $ownerName = '演示租户';
        }
    ?>
        <tr style="border-top:1px solid #eef1f5;">
            <td style="padding:10px 14px;"><strong><?= e($t['name']) ?></strong><br><span style="color:#999;font-size:12px;">#<?= (int)$t['id'] ?></span></td>
            <td style="padding:10px 14px;"><code><?= e($t['slug']) ?></code></td>
            <td style="padding:10px 14px;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= e($ownerName) ?>"><?= e($ownerName) ?></td>
            <td style="padding:10px 14px;"><?= !empty($t['plan_name']) ? e($t['plan_name']) : '<span style="color:#999;">未分配</span>' ?></td>
            <td style="padding:10px 14px;"><span style="color:#fff;background:<?= $statusColor ?>;padding:2px 10px;border-radius:10px;font-size:12px;"><?= e(TenantsStatus($status)) ?></span></td>
            <td style="padding:10px 14px;<?= $expiresSoon ? 'color:#e74a3b;font-weight:700;' : '' ?>"><?= $expiresRaw !== '' ? e($expiresRaw) : '永久' ?></td>
            <td style="padding:10px 14px;">
                <a href="/v2.php?_r=platform/tenants/edit/<?= (int)$t['id'] ?>" style="color:#4e73df;text-decoration:none;margin-right:10px;">编辑</a>
                <a href="<?= e(\App\Tenant\TenantResolver::legacyUrl('login', ['tenant' => (string)$t['slug']])) ?>" target="_blank" rel="noopener" style="color:#4e73df;text-decoration:none;">后台 ↗</a>
            </td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
</table>
</div>

<?php if ($pages > 1): ?>
<div style="margin-top:14px;font-size:13px;">
    <?php for ($i = 1; $i <= $pages; $i++):
        $href = '/v2.php?_r=platform/tenants&page=' . $i . ($statusFilter !== '' ? '&status=' . e($statusFilter) : '') . ($keyword !== '' ? '&q=' . urlencode($keyword) : '');
    ?>
        <?php if ($i === $page): ?><b style="color:#4e73df;"><?= $i ?></b><?php else: ?><a href="<?= $href ?>" style="color:#4e73df;text-decoration:none;margin-right:4px;"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
</div>
<?php endif; ?>

<?php
function TenantsStatus(int $s): string { return [0 => '停用', 1 => '正常', 2 => '试用'][$s] ?? '-'; }
platform_layout_footer();
?>
