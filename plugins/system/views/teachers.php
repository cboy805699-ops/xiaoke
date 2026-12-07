<?php
/** 老师管理（旧 pages/teacher_list.php；UI 设计系统第二批） */
/** @var array $data @var string $search @var array|null $flash */
use App\Core\Csrf;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$base = TenantResolver::url('system/teachers');
$page = (int)($data['page'] ?? 1);
$pages = max(1, (int)($data['pages'] ?? 1));
$pageUrl = static fn (int $p): string => TenantResolver::url('system/teachers', array_filter([
    'search' => $search !== '' ? $search : null,
    'page' => $p > 1 ? $p : null,
], static fn ($v) => $v !== null));

admin_layout_header('老师管理', '系统', '', false);
admin_layout_flash($flash);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-chalkboard-user" style="color:var(--xk-primary)"></i>老师管理
    <span class="xk-tag xk-tag-muted">共 <?= e((string)$data['total']) ?> 人</span>
  </h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-primary xk-btn-sm" href="<?= e(TenantResolver::url('system/teachers/edit')) ?>"><i class="fa-solid fa-plus"></i> 添加老师</a>
  </div>
</div>

<div class="xk-card">
  <form method="get" class="xk-form-row" style="margin-bottom:0">
    <input type="hidden" name="_r" value="system/teachers">
    <input name="search" class="xk-input" style="width:260px" value="<?= e($search) ?>" placeholder="搜索姓名、手机号或用户名">
    <button type="submit" class="xk-btn xk-btn-primary"><i class="fa-solid fa-magnifying-glass"></i> 搜索</button>
    <?php if ($search !== ''): ?><a class="xk-btn xk-btn-ghost" href="<?= e($base) ?>">清除搜索</a><?php endif; ?>
    <span class="xk-muted" style="font-size:12px">字段：姓名 / 用户名 / 手机号 / 邮箱 / 入职时间</span>
  </form>
</div>

<div class="xk-card xk-card-flush">
  <?php if ($data['rows'] === []): ?>
    <div class="xk-empty"><div class="xk-empty-icon">🧑‍🏫</div><?= $search !== '' ? '未找到匹配的老师' : '暂无老师数据' ?></div>
  <?php else: ?>
    <?php foreach ($data['rows'] as $t): ?>
      <?php
        $sub = array_filter([
            (string)$t['username'],
            (string)$t['phone'] !== '' ? '手机 ' . $t['phone'] : '',
            (string)$t['email'] !== '' ? '邮箱 ' . $t['email'] : '',
        ]);
      ?>
      <div class="xk-list-row">
        <div class="xk-avatar"><?= e(mb_substr((string)$t['real_name'], 0, 1)) ?></div>
        <div class="xk-list-main">
          <div class="xk-list-title"><?= e((string)$t['real_name']) ?>
            <span class="xk-tag <?= (int)$t['status'] === 1 ? 'xk-tag-success' : 'xk-tag-muted' ?>"><?= (int)$t['status'] === 1 ? '启用' : '停用' ?></span>
          </div>
          <?php if ($sub !== []): ?><div class="xk-list-sub"><?= e(implode(' · ', $sub)) ?></div><?php endif; ?>
        </div>
        <div class="xk-list-side xk-muted" style="font-size:12.5px">入职 <?= e((string)$t['created_at']) ?></div>
        <div class="xk-list-actions no-print">
          <a class="xk-link-btn is-main" href="<?= e(TenantResolver::url('system/teachers/edit', ['id' => $t['id']])) ?>">编辑</a>
          <form method="post" action="<?= e($base) ?>" style="margin:0" onsubmit="return confirm('确定删除该老师？')">
            <?= Csrf::field() ?>
            <input type="hidden" name="delete_id" value="<?= (int)$t['id'] ?>">
            <button type="submit" class="xk-link-btn is-danger" style="border:0;background:transparent">删除</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<div class="xk-pager">
  <span>共 <?= e((string)$data['total']) ?> 条 · 第 <?= e((string)$page) ?>/<?= e((string)$pages) ?> 页</span>
  <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>">上一页</a><?php endif; ?>
  <?php if ($page < $pages): ?><a href="<?= e($pageUrl($page + 1)) ?>">下一页</a><?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
