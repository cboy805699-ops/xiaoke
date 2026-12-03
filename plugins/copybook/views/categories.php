<?php
/** @var array $categories */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>字库管理 · 销课云 v2</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:900px;margin:32px auto;padding:0 16px}h1{font-size:22px}h2{font-size:17px;margin:0 0 10px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px;margin-bottom:16px}.char{display:inline-block;border:1px solid #e5e7eb;border-radius:5px;padding:4px 8px;margin:3px;font-size:18px}a{color:#2563eb;text-decoration:none;font-size:12px;margin-left:4px}input,select,button{font:inherit;padding:6px 9px;border:1px solid #d1d5db;border-radius:5px}button{background:#2563eb;border-color:#2563eb;color:#fff;cursor:pointer}</style></head><body>
<div class="wrap"><h1>字库管理</h1>
<div class="panel"><a href="<?= e(TenantResolver::url('copybook')) ?>">返回字帖列表</a></div>
<?php foreach ($categories as $c): ?>
<div class="panel"><h2><?= e($c['name']) ?> <small>(<?= e($c['slug']) ?>)</small></h2>
<?php foreach ($c['chars'] as $id => $hanzi): ?><span class="char"><?= e($hanzi) ?><a href="<?= e(TenantResolver::url('copybook/categories/delete/' . $id)) ?>" onclick="return confirm('删除该汉字？')">×</a></span><?php endforeach; ?>
<?php if ($c['chars'] === []): ?><p style="color:#888">暂无汉字</p><?php endif; ?>
<form method="post" action="<?= e(TenantResolver::url('copybook/categories/add')) ?>" style="margin-top:12px">
<input type="hidden" name="category_id" value="<?= e($c['id']) ?>">
<input name="hanzi" placeholder="输入一个或多个汉字"><button type="submit">添加</button>
</form></div>
<?php endforeach; ?>
<?php if ($categories === []): ?><div class="panel">暂无分类，请先从旧库导入分类与字库种子数据。</div><?php endif; ?>
</div></body></html>
