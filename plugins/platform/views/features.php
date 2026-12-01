<?php include __DIR__ . '/_layout.php'; platform_layout_header($pageTitle, $active); ?>

<h2 style="margin:0 0 8px;font-size:16px;">功能定义（只读）</h2>
<p style="color:#666;font-size:13px;margin-top:0;">功能码由系统种子数据维护（modules/saas/features.php 清单）；此处仅查看，不提供编辑。</p>
<div style="background:#fff;border:1px solid #e3e8ee;border-radius:8px;overflow:auto;">
<table style="width:100%;border-collapse:collapse;font-size:13px;min-width:640px;">
    <thead><tr style="background:#f8f9fb;text-align:left;">
        <th style="padding:10px 14px;">ID</th><th style="padding:10px 14px;">功能码</th><th style="padding:10px 14px;">名称</th>
        <th style="padding:10px 14px;">所属模块</th><th style="padding:10px 14px;">说明</th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $f): ?>
        <tr style="border-top:1px solid #eef1f5;">
            <td style="padding:9px 14px;color:#999;"><?= (int)$f['id'] ?></td>
            <td style="padding:9px 14px;"><code><?= e((string)$f['code']) ?></code></td>
            <td style="padding:9px 14px;font-weight:700;"><?= e((string)$f['name']) ?></td>
            <td style="padding:9px 14px;"><?= e((string)($f['module'] ?: '其他')) ?></td>
            <td style="padding:9px 14px;color:#666;"><?= e((string)($f['description'] ?: '-')) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php platform_layout_footer(); ?>
