<?php
/** @var array $rows */
use App\Auth\Session;
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>字帖管理 · 销课云 v2</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:1080px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}table{width:100%;border-collapse:collapse}th,td{padding:9px;border-bottom:1px solid #eee;text-align:left}th{background:#fafafa}a{color:#2563eb;text-decoration:none;margin-right:8px}.empty{padding:28px;text-align:center;color:#888}</style></head><body>
<div class="wrap"><h1>字帖管理</h1>
<?php
// 创建/编辑/上传成功 flash（旧 setFlashMessage 同 session 键；批次 C 补齐渲染）
$flash = Session::get('flash');
if ($flash !== null) {
    Session::forget('flash');
    admin_layout_flash($flash);
}
?>
<div class="panel"><a href="<?= e(TenantResolver::url('copybook/upload')) ?>">上传字帖</a><a href="<?= e(TenantResolver::url('copybook/create')) ?>">+ 新建字帖</a><a href="<?= e(TenantResolver::url('copybook/categories')) ?>">字库管理</a><a href="<?= e(TenantResolver::url('copybook/print')) ?>">学生可见列表</a></div>
<div class="panel" style="padding:0;overflow:hidden">
<?php if ($rows === []): ?><div class="empty">暂无字帖</div><?php else: ?>
<table><thead><tr><th>ID</th><th>名称</th><th>分类</th><th>类型</th><th>首字</th><th>练习文字</th><th>格数</th><th>状态</th><th>操作</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<td><?= e($r['id']) ?></td><td><?= e($r['title']) ?></td><td><?= e($r['category_name'] ?: '—') ?></td>
<td><?= (int)$r['type'] === 2 ? '上传文件' : '生成字帖' ?></td><td><?= e($r['preset_char']) ?></td>
<td><?= e(mb_strimwidth((string)$r['content'], 0, 24, '…')) ?></td><td><?= e($r['cols']) ?>列×<?= e($r['rows_per_char']) ?>行</td>
<td><?= (int)$r['status'] === 1 ? '启用' : '停用' ?></td>
<td><a href="<?= e(TenantResolver::url('copybook/preview/' . $r['id'])) ?>">预览</a><a href="<?= e(TenantResolver::url('copybook/edit/' . $r['id'])) ?>">编辑</a><a href="<?= e(TenantResolver::url('copybook/toggle/' . $r['id'])) ?>"><?= (int)$r['status'] === 1 ? '停用' : '启用' ?></a><a href="<?= e(TenantResolver::url('copybook/delete/' . $r['id'])) ?>" onclick="return confirm('确定删除？')">删除</a></td>
</tr><?php endforeach; ?></tbody></table><?php endif; ?></div></div></body></html>
