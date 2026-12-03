<?php /** @var array $rows */ use App\Tenant\TenantResolver; ?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<h1>预约表单字段</h1>
<p><a href="<?= e(TenantResolver::url('/booking/fields/create')) ?>">+ 新建字段</a> | <a href="<?= e(TenantResolver::url('/booking/records')) ?>">预约记录</a> | <a href="<?= e(TenantResolver::url('/booking/submit')) ?>" target="_blank">提交页预览</a></p>
<?php if ($rows === []): ?>
<p>暂无字段。访客提交预约前需要先添加字段。</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>ID</th><th>字段名</th><th>显示名称</th><th>类型</th><th>必填</th><th>排序</th><th>状态</th><th>操作</th></tr>
    <?php foreach ($rows as $f): ?>
    <tr>
        <td><?= (int)$f['id'] ?></td>
        <td><?= e($f['field_name']) ?></td>
        <td><?= e($f['field_label']) ?></td>
        <td><?= e($f['field_type']) ?></td>
        <td><?= (int)$f['is_required'] === 1 ? '必填' : '-' ?></td>
        <td><?= (int)$f['sort_order'] ?></td>
        <td><?= (int)$f['status'] === 1 ? '启用' : '停用' ?></td>
        <td>
            <a href="<?= e(TenantResolver::url('/booking/fields/edit/' . $f['id'])) ?>">编辑</a>
            <a href="<?= e(TenantResolver::url('/booking/fields/delete/' . $f['id'])) ?>" onclick="return confirm('确认删除该字段？已有预约记录不受影响。')">删除</a>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
