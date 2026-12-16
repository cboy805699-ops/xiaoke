<?php
/** 学科类别字典管理（2026-12-16 新功能，无旧版对应页）。
 *  视觉沿用老师管理 tl-* 白卡列表；功能：列表（排序/状态/引用数）、删除（引用保护）、新增入口。 */
/** @var array $rows @var array $usage @var array|null $flash */
use App\Core\Csrf;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$base = TenantResolver::url('system/categories');
admin_layout_header('类别管理', '系统', '', false, '/assets/portal/css/pages/teacher_list.css?v=pages-1');
admin_layout_flash($flash);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-tags"></i>类别管理</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-success xk-btn-sm" href="<?= e(TenantResolver::url('system/categories/edit')) ?>"><i class="fa-solid fa-plus"></i> 添加类别</a>
  </div>
</div>

<div class="tl-page">
  <div class="tl-search-hint" style="padding:0 4px 10px;">老师任教类别与课程归属类别共用本字典；删除前需先改开引用。</div>

  <div class="tl-list">
    <?php if ($rows === []): ?>
      <div class="tl-empty"><i class="fa-solid fa-tags"></i><p>暂无类别，点右上角「添加类别」</p></div>
    <?php else: ?>
      <?php foreach ($rows as $c): ?>
      <?php $cid = (int)$c['id']; $u = $usage[$cid] ?? []; ?>
      <article class="tl-card">
        <div class="tl-card-body">
          <div class="tl-avatar"><i class="fa-solid fa-tag"></i></div>
          <div class="tl-info">
            <div class="tl-name"><?= e((string)$c['name']) ?></div>
            <div class="tl-meta">
              <span class="tl-username">排序 <?= (int)$c['sort_order'] ?></span>
              <span class="tl-status <?= (int)$c['status'] === 1 ? 'active' : 'inactive' ?>"><?= (int)$c['status'] === 1 ? '启用' : '停用' ?></span>
              <span class="tl-username">老师 <?= (int)($u['teachers'] ?? 0) ?> · 课程 <?= (int)($u['courses'] ?? 0) ?></span>
            </div>
          </div>
        </div>
        <div class="tl-actions">
          <a href="<?= e(TenantResolver::url('system/categories/edit/' . $cid)) ?>" class="tl-action-btn">
            <i class="fa-solid fa-pen"></i> 编辑
          </a>
          <form method="post" action="<?= e($base) ?>" onsubmit="return confirm('确定删除该类别吗？')">
            <?= Csrf::field() ?>
            <input type="hidden" name="delete_id" value="<?= $cid ?>">
            <button type="submit" class="tl-action-btn danger">
              <i class="fa-solid fa-trash"></i> 删除
            </button>
          </form>
        </div>
      </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
<?php admin_layout_footer(); ?>
