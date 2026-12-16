<?php /** @var array $rows @var string $q @var int $page @var int $pages */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 pages/news_list.php 卡片列表视觉回退；
   行内操作按 DF-015 裁定保留新路由链接、套旧 .action-btn 描边按钮形态；
   搜索/分页为新版能力保留（旧版无搜索）。 */
admin_layout_header('新闻管理', '教务', '', false, '/assets/portal/css/pages/news_list.css?v=pages-3');
$e = 'htmlspecialchars';
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-newspaper"></i>新闻管理</div>
        <div class="page-title-actions">
            <a href="<?= $e(TenantResolver::url('/news/portal')) ?>" class="xk-link-btn" target="_blank"><i class="fa-solid fa-eye"></i> 学生端预览</a>
            <a href="<?= $e(TenantResolver::url('/news/create')) ?>" class="xk-btn xk-btn-success xk-btn-sm"><i class="fa-solid fa-plus"></i> 新建新闻</a>
        </div>
    </div>
</div>

<div class="news-list">
    <form method="get" action="<?= $e(TenantResolver::formAction()) ?>" style="margin:0 0 12px;display:flex;gap:8px">
        <?= TenantResolver::formFields('news') ?>
        <input type="text" name="q" value="<?= $e($q) ?>" placeholder="按标题搜索" style="flex:1;max-width:280px;height:40px;border:1px solid #e3e6ea;border-radius:8px;padding:0 12px;font-size:14px">
        <button type="submit" class="ml-btn primary" style="padding:9px 16px">搜索</button>
    </form>
    <?php if ($rows === []): ?>
    <div class="news-card">
        <div class="news-header">
            <div class="news-icon"><i class="fa-solid fa-newspaper"></i></div>
            <div class="news-title">暂无新闻</div>
        </div>
        <div class="news-meta">点击右上角发布新闻按钮创建新闻</div>
    </div>
    <?php else: ?>
    <?php foreach ($rows as $n): ?>
    <div class="news-card">
        <div class="news-header">
            <div class="news-icon"><i class="fa-solid fa-newspaper"></i></div>
            <div class="news-title"><?= $e($n['title']) ?></div>
            <div class="news-status <?= (int)$n['status'] === 1 ? 'status-published' : 'status-draft' ?>">
                <?= (int)$n['status'] === 1 ? '已发布' : '草稿' ?>
            </div>
        </div>
        <div class="news-meta">作者：<?= $e($n['author'] ?: '-') ?><?= (int)$n['is_top'] === 1 ? ' | <b style="color:var(--xk-primary)">置顶</b>' : '' ?> | 发布时间：<?= $e(substr((string)($n['published_at'] ?: $n['created_at']), 0, 10)) ?> | 浏览：<?= (int)$n['view_count'] ?>次</div>
        <div class="news-actions">
            <a href="<?= $e(TenantResolver::url('/news/view/' . $n['id'])) ?>" class="action-btn" target="_blank">预览</a>
            <a href="<?= $e(TenantResolver::url('/news/edit/' . $n['id'])) ?>" class="action-btn">编辑</a>
            <a href="<?= $e(TenantResolver::url('/news/toggle_top/' . $n['id'])) ?>" class="action-btn"><?= (int)$n['is_top'] === 1 ? '取消置顶' : '置顶' ?></a>
            <a href="<?= $e(TenantResolver::url('/news/delete/' . $n['id'], ['_csrf' => \App\Core\Csrf::token()])) ?>" class="action-btn" onclick="return confirm('删除新闻将同时删除其评论与点赞，确认？')">删除</a>
        </div>
    </div>
    <?php endforeach; ?>
    <?php if ($pages > 1): ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
            <?php if ($i === $page): ?><b><?= $i ?></b><?php else: ?><a href="<?= $e(TenantResolver::url('/news?page=' . $i . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>"><?= $i ?></a><?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
