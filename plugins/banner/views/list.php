<?php /** @var array $rows */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 pages/banner_list.php + css/pages/banner_list.css
   卡片列表视觉回退；行内操作按 DF-015 裁定保留新路由链接、套旧 .action-btn 描边按钮形态。 */
admin_layout_header('轮播图管理', '教务', '', false, '/assets/portal/css/pages/banner_list.css?v=pages-1');
$e = 'htmlspecialchars';
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-images"></i>轮播图管理</div>
        <div class="page-title-actions">
            <a href="<?= $e(TenantResolver::url('/banner/create')) ?>" class="xk-btn xk-btn-success xk-btn-sm"><i class="fa-solid fa-plus"></i> 新建轮播</a>
        </div>
    </div>
</div>

<div class="banner-list">
    <?php if ($rows === []): ?>
    <div class="banner-card">
        <div class="banner-img"><i class="fa-solid fa-images"></i></div>
        <div class="banner-info">
            <div class="banner-title">暂无轮播图</div>
            <div class="banner-meta">点击右上角添加按钮创建轮播图</div>
        </div>
    </div>
    <?php else: ?>
    <?php foreach ($rows as $b): ?>
    <div class="banner-card">
        <div class="banner-img">
            <?php if ($b['image_path'] !== ''): ?>
            <img src="<?= $e($b['image_path']) ?>" alt="<?= $e($b['title']) ?>">
            <?php else: ?>
            <i class="fa-solid fa-image"></i><span><?= $e($b['title']) ?></span>
            <?php endif; ?>
        </div>
        <div class="banner-info">
            <div class="banner-title"><?= $e($b['title']) ?></div>
            <div class="banner-meta">排序：<?= (int)$b['sort_order'] ?> | 状态：<?= (int)$b['status'] === 1 ? '显示' : '隐藏' ?><?= $b['link_url'] !== '' ? ' | 链接：' . $e($b['link_url']) : '' ?></div>
            <div class="banner-actions">
                <a class="action-btn" href="<?= $e(TenantResolver::url('/banner/toggle/' . $b['id'])) ?>"><?= (int)$b['status'] === 1 ? '隐藏' : '显示' ?></a>
                <a class="action-btn" href="<?= $e(TenantResolver::url('/banner/edit/' . $b['id'])) ?>">编辑</a>
                <a class="action-btn" href="<?= $e(TenantResolver::url('/banner/delete/' . $b['id'], ['_csrf' => \App\Core\Csrf::token()])) ?>" onclick="return confirm('确定删除该轮播图吗？')">删除</a>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
