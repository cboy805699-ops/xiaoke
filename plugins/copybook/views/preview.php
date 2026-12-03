<?php
/** @var array $book @var array $chars @var int $cols @var int $rows */
use App\Tenant\TenantResolver;
$total = count($chars) * $rows;
$cells = [];
for ($i = 0; $i < $total; $i++) {
    $cells[] = $chars[(int)floor($i / $rows)] ?? '';
}
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>预览：<?= e($book['title']) ?></title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:960px;margin:24px auto;padding:0 16px}h1{font-size:22px}.toolbar{margin-bottom:14px}a{color:#2563eb;text-decoration:none;margin-right:12px}.paper{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:24px}.grid{display:grid;gap:0;border-top:1px solid #333;border-left:1px solid #333}.cell{position:relative;aspect-ratio:1;border-right:1px solid #333;border-bottom:1px solid #333;display:flex;align-items:center;justify-content:center;font-size:26px;color:#444}.cell::before,.cell::after{content:"";position:absolute;background:#ddd}.cell::before{left:50%;top:0;bottom:0;width:1px}.cell::after{top:50%;left:0;right:0;height:1px}.cell span{position:relative;z-index:1;background:transparent}@media print{body{background:#fff}.toolbar{display:none}.paper{border:none}}</style></head><body>
<div class="wrap"><h1><?= e($book['title']) ?></h1>
<div class="toolbar"><a href="<?= e(TenantResolver::url('copybook/print')) ?>">返回列表</a><a href="javascript:window.print()">打印 / 保存为 PDF</a></div>
<div class="paper"><div class="grid" style="grid-template-columns:repeat(<?= e($cols) ?>,1fr)">
<?php foreach ($cells as $ch): ?><div class="cell"><span><?= e($ch) ?></span></div><?php endforeach; ?>
</div></div></div></body></html>
