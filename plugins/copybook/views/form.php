<?php
/** @var ?array $book @var array $errors @var array $values @var array $categories @var string $action */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title><?= $book ? '编辑' : '新建' ?>字帖</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:640px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:22px}label{display:block;margin-bottom:14px}label span{display:block;color:#555;margin-bottom:4px}input,textarea,select{font:inherit;padding:7px 10px;border:1px solid #d1d5db;border-radius:5px;width:100%;box-sizing:border-box}button{font:inherit;padding:8px 20px;background:#2563eb;border:1px solid #2563eb;border-radius:5px;color:#fff;cursor:pointer}a{color:#2563eb;text-decoration:none;margin-left:12px}.err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:10px;border-radius:6px;margin-bottom:14px}</style></head><body>
<div class="wrap"><h1><?= $book ? '编辑' : '新建' ?>字帖</h1><div class="panel">
<?php if ($errors !== []): ?><div class="err"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e($action) ?>">
<label><span>字帖名称</span><input name="title" value="<?= e($values['title']) ?>" required></label>
<label><span>分类</span><select name="category_id"><option value="0">未分类</option><?php foreach ($categories as $c): ?><option value="<?= e($c['id']) ?>" <?= (int)$values['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
<label><span>首字示范</span><input name="preset_char" maxlength="2" value="<?= e($values['preset_char']) ?>" required></label>
<label><span>练习文字（自动去除空白）</span><textarea name="content" rows="4" required><?= e($values['content']) ?></textarea></label>
<label><span>每行格数（2-12）</span><input type="number" name="cols" min="2" max="12" value="<?= e($values['cols']) ?>"></label>
<label><span>每字练习行数（1-8）</span><input type="number" name="rows_per_char" min="1" max="8" value="<?= e($values['rows_per_char']) ?>"></label>
<label><span>排序值</span><input type="number" name="sort_order" value="<?= e($values['sort_order']) ?>"></label>
<label><span>状态</span><select name="status"><option value="1" <?= $values['status'] === 1 ? 'selected' : '' ?>>启用</option><option value="0" <?= $values['status'] === 0 ? 'selected' : '' ?>>停用</option></select></label>
<button type="submit">保存</button><a href="<?= e(TenantResolver::url('copybook')) ?>">返回</a>
</form></div></div></body></html>
