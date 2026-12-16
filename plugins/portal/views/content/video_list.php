<?php

/**
 * 公开课程列表（P11e，等价旧 public_video_list.php）
 * @var array $videos
 * @var int $page
 * @var int $pages
 * @var string $editUrl
 */
require_once __DIR__ . '/../_admin_layout.php';
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 css/pages/public_video_list.css
   pvl-* 封面卡片网格形态回退；显示/隐藏 toggle 与排序列为新版增量保留。 */
admin_layout_header('公开课程', '内容', '', false);
$e = 'htmlspecialchars';
$listUrl = \App\Tenant\TenantResolver::url('portal/videos');
?>
<style>
/* 旧 css/pages/public_video_list.css token 化等价实现 */
.pvl-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 12px; }
@media (min-width: 760px) { .pvl-grid { grid-template-columns: repeat(3, 1fr); } }
.pvl-card { background: var(--xk-surface); border-radius: 12px; padding: 12px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; }
.pvl-cover { width: 100%; height: 90px; border-radius: 8px; background: #f0f2f5; margin-bottom: 8px; display: flex; align-items: center; justify-content: center; overflow: hidden; color: var(--xk-primary-hover); font-size: 28px; }
.pvl-cover img { width: 100%; height: 100%; object-fit: cover; }
.pvl-title { font-size: 14px; font-weight: 700; color: var(--xk-text); margin-bottom: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pvl-meta { font-size: 11px; color: var(--xk-text-3); margin-bottom: 10px; }
.pvl-actions { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; width: 100%; }
.pvl-del-form { margin: 0; min-width: 0; }
.pvl-btn { display: inline-flex; align-items: center; justify-content: center; width: 100%; height: 34px; padding: 0 8px; border: 1px solid var(--xk-border); border-radius: 8px; background: #f8fafc; color: #475569; font-size: 12px; font-weight: 600; text-align: center; text-decoration: none; cursor: pointer; box-sizing: border-box; }
.pvl-btn:active { background: #eef2f7; }
.pvl-btn.danger { color: #dc2626; border-color: #fecaca; background: var(--xk-surface); }
.pvl-btn.danger:active { background: #fef2f2; }
.pvl-empty { text-align: center; padding: 48px 20px; background: var(--xk-surface); border-radius: 12px; color: var(--xk-text-3); box-shadow: var(--xk-shadow); }
.pvl-empty i { font-size: 44px; color: #ddd; margin-bottom: 10px; }
</style>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-video"></i>公开课程</div>
        <div class="page-title-actions">
            <a href="<?= $e($editUrl) ?>" class="xk-btn xk-btn-success xk-btn-sm"><i class="fa-solid fa-plus"></i> 添加视频</a>
        </div>
    </div>
</div>
<?php if (empty($videos)): ?>
    <div class="pvl-empty"><i class="fa-solid fa-video"></i><p>暂无视频</p></div>
<?php else: ?>
    <div class="pvl-grid">
        <?php foreach ($videos as $v): ?>
        <div class="pvl-card">
            <div class="pvl-cover">
                <?php if (!empty($v['cover_image'])): ?><img src="<?= $e($v['cover_image']) ?>" alt="">
                <?php else: ?><i class="fa-solid fa-play-circle"></i><?php endif; ?>
            </div>
            <div class="pvl-title"><?= $e($v['title']) ?></div>
            <div class="pvl-meta">时长 <?= gmdate('i:s', (int)$v['duration']) ?> · 浏览 <?= (int)$v['view_count'] ?> · 排序 <?= (int)$v['sort_order'] ?> · <?= (int)$v['status'] === 1 ? '显示' : '隐藏' ?></div>
            <div class="pvl-actions">
                <a href="<?= $e($editUrl . '/' . (int)$v['id']) ?>" class="pvl-btn">编辑</a>
                <form method="post" action="<?= $e($listUrl) ?>" class="pvl-del-form">
                    <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                    <button type="submit" class="pvl-btn"><?= (int)$v['status'] === 1 ? '隐藏' : '显示' ?></button>
                </form>
                <form method="post" action="<?= $e($listUrl) ?>" class="pvl-del-form" onsubmit="return confirm('确定删除？')">
                    <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                    <button type="submit" class="pvl-btn danger">删除</button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?>
        <div class="pagination">
            <?php for ($i = 1; $i <= $pages; $i++): ?>
                <?php if ($i === $page): ?><b><?= $i ?></b><?php else: ?><a href="<?= $e($listUrl . '&page=' . $i) ?>"><?= $i ?></a><?php endif; ?>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php admin_layout_footer(); ?>
