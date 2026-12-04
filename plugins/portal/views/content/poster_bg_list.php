<?php

/**
 * 海报背景管理（P11e，等价旧 poster_bg_list.php）
 * @var array $backgrounds
 * @var string $editUrl
 * @var string $listUrl
 */
require_once __DIR__ . '/../_admin_layout.php';
admin_layout_header('海报背景管理', '内容');
$e = 'htmlspecialchars';
?>
<div class="panel">
    <div class="row"><a class="button" href="<?= $e($editUrl) ?>">+ 上传背景图</a></div>
    <?php if (empty($backgrounds)): ?>
        <p class="muted">暂无海报背景图</p>
    <?php else: ?>
        <table>
            <tr><th>预览</th><th>名称</th><th>排序</th><th>状态</th><th class="no-print">操作</th></tr>
            <?php foreach ($backgrounds as $bg): ?>
                <tr>
                    <td><?php if (!empty($bg['image_url'])): ?><img src="<?= $e($bg['image_url']) ?>" alt="" style="max-height:64px;border-radius:4px"><?php endif; ?></td>
                    <td><?= $e($bg['title']) ?></td>
                    <td class="num"><?= (int)$bg['sort_order'] ?></td>
                    <td><?= (int)$bg['status'] === 1 ? '显示中' : '已隐藏' ?></td>
                    <td class="no-print">
                        <form method="post" action="<?= $e($listUrl) ?>" style="display:inline">
                            <?php // toggle/delete 走同路由 POST（与旧页一致） ?>
                            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?= (int)$bg['id'] ?>">
                            <input type="hidden" name="status" value="<?= (int)$bg['status'] === 1 ? 0 : 1 ?>">
                            <button type="submit" class="gray"><?= (int)$bg['status'] === 1 ? '隐藏' : '显示' ?></button>
                        </form>
                        <a href="<?= $e($editUrl . '/' . (int)$bg['id']) ?>">编辑</a>
                        <form method="post" action="<?= $e($listUrl) ?>" style="display:inline" onsubmit="return confirm('确定删除该背景图吗？')">
                            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$bg['id'] ?>">
                            <button type="submit" class="danger">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
