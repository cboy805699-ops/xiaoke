<?php include __DIR__ . '/_layout.php'; platform_layout_header($pageTitle, $active); ?>

<h2 style="margin:0 0 14px;font-size:16px;">套餐版本</h2>
<div style="display:flex;gap:16px;flex-wrap:wrap;">
<?php foreach ($rows as $p): ?>
    <div style="flex:1;min-width:280px;max-width:380px;background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:20px;border-top:4px solid #4e73df;">
        <strong style="font-size:17px;"><?= e((string)$p['name']) ?></strong>
        <code style="margin-left:8px;font-size:12px;color:#666;"><?= e((string)$p['code']) ?></code>
        <div style="margin:10px 0;color:#666;font-size:13px;">
            月付 <b style="color:#e74a3b;">¥<?= e(number_format((float)$p['price_monthly'], 2)) ?></b> ·
            年付 <b style="color:#e74a3b;">¥<?= e(number_format((float)$p['price_yearly'], 2)) ?></b>
        </div>
        <div style="font-size:13px;color:#444;line-height:1.9;">
            功能：<?= (int)$p['feature_count'] ?> 项 · 租户：<?= (int)$p['tenant_count'] ?> 家<br>
            学生上限：<?= (int)$p['max_students'] >= 9999 ? '不限' : (int)$p['max_students'] ?> ·
            老师上限：<?= (int)$p['max_teachers'] >= 9999 ? '不限' : (int)$p['max_teachers'] ?><br>
            分校：<?= !empty($p['allow_branches']) ? '允许（上限 ' . (int)$p['max_branches'] . '）' : '不允许' ?>
        </div>
        <p style="margin:14px 0 0;">
            <a href="/v2.php?_r=platform/plans/edit/<?= (int)$p['id'] ?>" style="display:inline-block;padding:8px 18px;background:#4e73df;color:#fff;border-radius:6px;text-decoration:none;font-size:13px;">编辑配置</a>
        </p>
    </div>
<?php endforeach; ?>
</div>
<?php platform_layout_footer(); ?>
