<?php /** @var array $rows @var string $q @var int $page @var int $pages */ use App\Tenant\TenantResolver; ?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<h1>新闻管理</h1>
<p><a href="<?= e(TenantResolver::url('/news/create')) ?>">+ 新建新闻</a> | <a href="<?= e(TenantResolver::url('/news/portal')) ?>">学生端预览</a></p>
<form method="get" action="<?= e(TenantResolver::url('/news')) ?>">
    <input type="hidden" name="_r" value="news">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="按标题搜索">
    <button type="submit">搜索</button>
</form>
<?php if ($rows === []): ?>
<p>暂无新闻</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>ID</th><th>标题</th><th>作者</th><th>状态</th><th>置顶</th><th>浏览</th><th>发布时间</th><th>操作</th></tr>
    <?php foreach ($rows as $n): ?>
    <tr>
        <td><?= (int)$n['id'] ?></td>
        <td><?= e($n['title']) ?></td>
        <td><?= e($n['author'] ?: '-') ?></td>
        <td><?= (int)$n['status'] === 1 ? '已发布' : '草稿' ?></td>
        <td><?= (int)$n['is_top'] === 1 ? '置顶' : '-' ?></td>
        <td><?= (int)$n['view_count'] ?></td>
        <td><?= e(substr((string)($n['published_at'] ?: $n['created_at']), 0, 10)) ?></td>
        <td>
            <a href="<?= e(TenantResolver::url('/news/edit/' . $n['id'])) ?>">编辑</a>
            <a href="<?= e(TenantResolver::url('/news/toggle_top/' . $n['id'])) ?>"><?= (int)$n['is_top'] === 1 ? '取消置顶' : '置顶' ?></a>
            <a href="<?= e(TenantResolver::url('/news/delete/' . $n['id'])) ?>" onclick="return confirm('删除新闻将同时删除其评论与点赞，确认？')">删除</a>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($pages > 1): ?>
<p>
    <?php for ($i = 1; $i <= $pages; $i++): ?>
        <?php if ($i === $page): ?><b><?= $i ?></b><?php else: ?><a href="<?= e(TenantResolver::url('/news?page=' . $i . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
</p>
<?php endif; ?>
