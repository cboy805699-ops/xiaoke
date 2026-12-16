<?php

/**
 * 海报背景管理（P11e，等价旧 poster_bg_list.php:40-87）。
 * R3-5 视觉还原：poster-bg-list 双列白卡网格 + 空态卡；toggle/delete 走同路由 POST
 * （与旧页一致，保留 CSRF）；页级 CSS 拷贝至 assets/portal/css/pages/。
 *
 * @var array $backgrounds
 * @var string $editUrl
 * @var string $listUrl
 */
require_once __DIR__ . '/../_admin_layout.php';
admin_layout_header('海报背景管理', '内容', '', false, '/assets/portal/css/pages/poster_bg_list.css?v=pages-1');
$e = 'htmlspecialchars';
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-panorama"></i>海报背景管理</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-success xk-btn-sm" href="<?= $e($editUrl) ?>"><i class="fa-solid fa-plus"></i> 上传背景图</a>
  </div>
</div>

<div class="poster-bg-list">
    <?php if (empty($backgrounds)): ?>
    <div class="poster-bg-card empty-card">
        <i class="fa-solid fa-image"></i>
        <p>暂无海报背景图</p>
        <a href="<?= $e($editUrl) ?>" class="btn btn-primary btn-sm">上传背景图</a>
    </div>
    <?php else: ?>
    <?php foreach ($backgrounds as $bg): ?>
    <div class="poster-bg-card">
        <div class="poster-bg-thumb">
            <img src="<?= $e($bg['image_url'] ?? '') ?>" alt="<?= $e((string)$bg['title']) ?>">
        </div>
        <div class="poster-bg-info">
            <div class="poster-bg-title"><?= $e((string)$bg['title']) ?></div>
            <div class="poster-bg-meta">排序：<?= (int)$bg['sort_order'] ?> · <?= (int)$bg['status'] === 1 ? '显示中' : '已隐藏' ?></div>
            <div class="poster-bg-actions">
                <form method="post" action="<?= $e($listUrl) ?>" style="display:inline">
                    <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$bg['id'] ?>">
                    <input type="hidden" name="status" value="<?= (int)$bg['status'] === 1 ? 0 : 1 ?>">
                    <button type="submit" class="action-btn"><?= (int)$bg['status'] === 1 ? '隐藏' : '显示' ?></button>
                </form>
                <a href="<?= $e($editUrl . '/' . (int)$bg['id']) ?>" class="action-btn">编辑</a>
                <form method="post" action="<?= $e($listUrl) ?>" style="display:inline" onsubmit="return confirm('确定删除该背景图吗？')">
                    <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$bg['id'] ?>">
                    <button type="submit" class="action-btn danger">删除</button>
                </form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
