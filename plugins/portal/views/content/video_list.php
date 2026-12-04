<?php

/**
 * 公开课程列表（P11e，等价旧 public_video_list.php）
 * @var array $videos
 * @var int $page
 * @var int $pages
 * @var string $editUrl
 */
require_once __DIR__ . '/../_admin_layout.php';
admin_layout_header('公开课程', '内容');
$e = 'htmlspecialchars';
$listUrl = \App\Tenant\TenantResolver::url('portal/videos');
?>
<div class="panel">
    <div class="row"><a class="button" href="<?= $e($editUrl) ?>">+ 添加视频</a></div>
    <?php if (empty($videos)): ?>
        <p class="muted">暂无视频</p>
    <?php else: ?>
        <table>
            <tr><th>封面</th><th>标题</th><th>时长</th><th>浏览</th><th>排序</th><th>状态</th><th class="no-print">操作</th></tr>
            <?php foreach ($videos as $v): ?>
                <tr>
                    <td><?php if (!empty($v['cover_image'])): ?><img src="<?= $e($v['cover_image']) ?>" alt="" style="max-height:48px;border-radius:4px"><?php else: ?><span class="muted">—</span><?php endif; ?></td>
                    <td><?= $e($v['title']) ?></td>
                    <td class="num"><?= gmdate('i:s', (int)$v['duration']) ?></td>
                    <td class="num"><?= (int)$v['view_count'] ?></td>
                    <td class="num"><?= (int)$v['sort_order'] ?></td>
                    <td><?= (int)$v['status'] === 1 ? '显示' : '隐藏' ?></td>
                    <td class="no-print">
                        <a href="<?= $e($editUrl . '/' . (int)$v['id']) ?>">编辑</a>
                        <form method="post" action="<?= $e($listUrl) ?>" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                            <button type="submit" class="gray"><?= (int)$v['status'] === 1 ? '隐藏' : '显示' ?></button>
                        </form>
                        <form method="post" action="<?= $e($listUrl) ?>" style="display:inline" onsubmit="return confirm('确定删除？')">
                            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                            <button type="submit" class="danger">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php if ($pages > 1): ?>
            <div class="row" style="margin-top:12px">
                <?php for ($i = 1; $i <= $pages; $i++): ?>
                    <?php if ($i === $page): ?>
                        <b><?= $i ?></b>
                    <?php else: ?>
                        <a href="<?= $e($listUrl . '?page=' . $i) ?>"><?= $i ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
