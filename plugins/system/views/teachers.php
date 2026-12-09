<?php
/** 老师管理（旧 pages/teacher_list.php；UI 设计系统第二批） */
/** @var array $data @var string $search @var array|null $flash */
use App\Core\Csrf;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$base = TenantResolver::url('system/teachers');
$page = (int)($data['page'] ?? 1);
$pages = max(1, (int)($data['pages'] ?? 1));

/** 旧 modules/functions.php:3799 renderPagination 等价移植（样式见 admin.css R3-1 分页段） */
if (!function_exists('xk_legacy_pagination')) {
    function xk_legacy_pagination(int $total, int $page, int $perPage, string $path, array $params = []): void
    {
        $totalPages = (int)ceil($total / max(1, $perPage));
        if ($totalPages <= 1) {
            return;
        }
        $page = max(1, min($page, $totalPages));
        $buildUrl = static fn (int $p): string => TenantResolver::url($path, array_merge($params, ['page' => $p]));
        $jumpId = 'paginationJump_' . substr(md5($path . json_encode($params)), 0, 8);
        ?>
        <div class="pagination">
            <div class="pagination-inner">
                <div class="pagination-nav-group">
                    <?php if ($page > 1): ?>
                    <a href="<?= e($buildUrl(1)) ?>" class="pagination-nav-btn" title="首页">首页</a>
                    <?php else: ?>
                    <span class="pagination-nav-btn is-disabled">首页</span>
                    <?php endif; ?>
                </div>
                <div class="pagination-pages">
                    <label class="pagination-jump" for="<?= e($jumpId) ?>">
                        <span class="pagination-jump-label">全部</span>
                        <select id="<?= e($jumpId) ?>" class="pagination-jump-select" aria-label="跳转到页码"
                            onchange="if(this.value){window.location.href=this.value;}">
                            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <option value="<?= e($buildUrl($i)) ?>"<?= $i === $page ? ' selected' : '' ?>>第<?= $i ?>页</option>
                            <?php endfor; ?>
                        </select>
                    </label>
                </div>
                <div class="pagination-nav-group is-end">
                    <?php if ($page < $totalPages): ?>
                    <a href="<?= e($buildUrl($totalPages)) ?>" class="pagination-nav-btn" title="尾页">尾页</a>
                    <?php else: ?>
                    <span class="pagination-nav-btn is-disabled">尾页</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }
}

admin_layout_header('老师管理', '系统', '', false);
admin_layout_flash($flash);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-user-tie"></i>老师管理</h1>
  <div class="xk-page-actions">
    <a class="xk-btn-add" href="<?= e(TenantResolver::url('system/teachers/edit')) ?>" title="添加老师"><i class="fa-solid fa-plus"></i></a>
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
            <button type="submit" class="xk-link-btn is-danger">删除</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php
$perPage = $pages > 0 ? max(1, (int)ceil((int)$data['total'] / $pages)) : 15;
xk_legacy_pagination((int)$data['total'], $page, $perPage, 'system/teachers', array_filter([
    'search' => $search !== '' ? $search : null,
], static fn ($v) => $v !== null));
?>
<?php admin_layout_footer(); ?>
