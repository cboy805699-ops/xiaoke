<?php /** @var array $rows */ use App\Tenant\TenantResolver; ?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<h1>轮播管理</h1>
<p><a href="<?= e(TenantResolver::url('/banner/create')) ?>">+ 新建轮播</a></p>
<?php if ($rows === []): ?>
<p>暂无轮播图</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>ID</th><th>标题</th><th>图片</th><th>链接</th><th>排序</th><th>状态</th><th>操作</th></tr>
    <?php foreach ($rows as $b): ?>
    <tr>
        <td><?= (int)$b['id'] ?></td>
        <td><?= e($b['title']) ?></td>
        <td><?php if ($b['image_path'] !== ''): ?><img src="<?= e($b['image_path']) ?>" alt="" style="max-height:40px"><?php endif; ?></td>
        <td><?= e($b['link_url'] ?: '-') ?></td>
        <td>
            <form method="post" action="<?= e(TenantResolver::url('/banner/sort/' . $b['id'])) ?>" style="display:inline">
                <input type="number" name="sort_order" value="<?= (int)$b['sort_order'] ?>" min="0" style="width:60px">
                <button type="submit">保存</button>
            </form>
        </td>
        <td><?= (int)$b['status'] === 1 ? '显示' : '隐藏' ?></td>
        <td>
            <a href="<?= e(TenantResolver::url('/banner/edit/' . $b['id'])) ?>">编辑</a>
            <a href="<?= e(TenantResolver::url('/banner/toggle/' . $b['id'])) ?>"><?= (int)$b['status'] === 1 ? '隐藏' : '显示' ?></a>
            <a href="<?= e(TenantResolver::url('/banner/delete/' . $b['id'])) ?>" onclick="return confirm('确认删除该轮播图？')">删除</a>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
