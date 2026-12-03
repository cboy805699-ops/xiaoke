<?php
/** @var array $rows */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>字帖打印 · 销课云 v2</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:900px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}table{width:100%;border-collapse:collapse}th,td{padding:9px;border-bottom:1px solid #eee;text-align:left}th{background:#fafafa}a{color:#2563eb;text-decoration:none}.empty{padding:28px;text-align:center;color:#888}</style></head><body>
<div class="wrap"><h1>可打印字帖</h1>
<div class="panel" style="padding:0;overflow:hidden">
<?php if ($rows === []): ?><div class="empty">暂无启用字帖</div><?php else: ?>
<table><thead><tr><th>ID</th><th>名称</th><th>分类</th><th>首字</th><th>格数</th><th>操作</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<td><?= e($r['id']) ?></td><td><?= e($r['title']) ?></td><td><?= e($r['category_name'] ?: '—') ?></td>
<td><?= e($r['preset_char']) ?></td><td><?= e($r['cols']) ?>列×<?= e($r['rows_per_char']) ?>行</td>
<td><a href="<?= e(TenantResolver::url('copybook/preview/' . $r['id'])) ?>">预览/打印</a></td>
</tr><?php endforeach; ?></tbody></table><?php endif; ?></div></div></body></html>
