<?php include __DIR__ . '/_layout.php'; platform_layout_header($pageTitle, $active); ?>

<?php if ($error): ?><p style="color:#e74a3b;"><b><?= e($error) ?></b></p><?php endif; ?>
<?php if ($success): ?><p style="color:#1cc88a;"><b><?= e($success) ?></b></p><?php endif; ?>

<div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-start;">
    <section style="flex:1;min-width:320px;background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;">
        <h3 style="margin:0 0 12px;font-size:15px;">发布公告</h3>
        <form method="post" action="/v2.php?_r=platform/notices">
            <input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">
            <p><label><b>标题</b><br>
                <input type="text" name="title" maxlength="100" required style="width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #ccc;border-radius:6px;margin-top:4px;">
            </label></p>
            <p><label><b>内容</b><br>
                <textarea name="content" rows="5" required style="width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #ccc;border-radius:6px;margin-top:4px;"></textarea>
            </label></p>
            <button type="submit" style="padding:9px 22px;background:#4e73df;color:#fff;border:none;border-radius:6px;font-weight:700;cursor:pointer;">发布（全量租户）</button>
        </form>
    </section>
    <section style="flex:1.2;min-width:340px;background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;">
        <h3 style="margin:0 0 12px;font-size:15px;">最近 20 条</h3>
        <?php if (!$rows): ?><p style="color:#999;font-size:13px;">暂无公告</p>
        <?php else: foreach ($rows as $n): ?>
            <div style="border-bottom:1px solid #eef1f5;padding:10px 0;">
                <strong style="font-size:13px;"><?= e((string)$n['title']) ?></strong>
                <span style="color:#999;font-size:12px;margin-left:8px;"><?= e((string)$n['created_at']) ?></span>
                <div style="color:#555;font-size:13px;margin-top:4px;white-space:pre-wrap;"><?= e((string)$n['content']) ?></div>
            </div>
        <?php endforeach; endif; ?>
    </section>
</div>
<?php platform_layout_footer(); ?>
