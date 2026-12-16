<?php
/** 老师管理（旧 pages/teacher_list.php:52-203；R3-5 长尾视觉还原：tl-* 白卡列表 + 联系方式弹层）。
 *  功能契约不变：搜索 ?search=、新增/编辑新路由、删除保留 POST+CSRF（delete_id）。
 *  差异备案：旧版 renderPagination 由 xk_legacy_pagination 等价承接（admin.css R3-1 分页段）。 */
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

admin_layout_header('老师管理', '系统', '', false, '/assets/portal/css/pages/teacher_list.css?v=pages-1');
admin_layout_flash($flash);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-user-tie"></i>老师管理</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-sm" href="<?= e(TenantResolver::url('system/categories')) ?>"><i class="fa-solid fa-tags"></i> 类别管理</a>
    <a class="xk-btn xk-btn-success xk-btn-sm" href="<?= e(TenantResolver::url('system/teachers/edit')) ?>"><i class="fa-solid fa-plus"></i> 添加老师</a>
  </div>
</div>

<div class="tl-page">
  <div class="tl-search-wrap">
    <form method="get" class="tl-search-form">
      <input type="hidden" name="_r" value="system/teachers">
      <div class="tl-search-field">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" name="search" placeholder="搜索姓名、手机号或用户名" value="<?= e($search) ?>">
        <?php if ($search !== ''): ?><a href="<?= e($base) ?>" class="tl-search-clear" title="清除搜索"><i class="fa-solid fa-xmark"></i></a><?php endif; ?>
      </div>
      <select name="category_id" class="tl-cat-select" onchange="this.form.submit()" style="height:44px;border:1px solid #e2e8f0;border-radius:10px;padding:0 10px;font-size:14px;color:#334155;background:#fff;">
        <option value="-1"<?= (int)($categoryId ?? -1) === -1 ? ' selected' : '' ?>>全部类别</option>
        <option value="0"<?= (int)($categoryId ?? -1) === 0 ? ' selected' : '' ?>>未分类</option>
        <?php foreach (($categoryOptions ?? []) as $c): ?>
        <option value="<?= (int)$c['id'] ?>"<?= (int)($categoryId ?? -1) === (int)$c['id'] ? ' selected' : '' ?>><?= e((string)$c['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="tl-search-btn">搜索</button>
    </form>
    <div class="tl-search-hint">字段：姓名 / 用户名 / 手机号 / 邮箱 / 入职时间</div>
  </div>

  <div class="tl-list">
    <?php if ($data['rows'] === []): ?>
      <div class="tl-empty"><i class="fa-solid fa-user-slash"></i><p><?= $search !== '' ? '未找到匹配的老师' : '暂无老师数据' ?></p></div>
    <?php else: ?>
      <?php foreach ($data['rows'] as $t): ?>
      <article class="tl-card">
        <div class="tl-card-contact">
          <button type="button"
                  class="tl-contact-btn<?= (string)$t['phone'] === '' ? ' is-empty' : '' ?>"
                  title="查看电话"
                  data-type="phone"
                  data-name="<?= e((string)$t['real_name']) ?>"
                  data-value="<?= e((string)$t['phone'] !== '' ? $t['phone'] : '未绑定手机号') ?>"
                  onclick="showTeacherContact(this)">
            <i class="fa-solid fa-phone"></i>
          </button>
          <button type="button"
                  class="tl-contact-btn<?= (string)$t['email'] === '' ? ' is-empty' : '' ?>"
                  title="查看邮箱"
                  data-type="email"
                  data-name="<?= e((string)$t['real_name']) ?>"
                  data-value="<?= e((string)$t['email'] !== '' ? $t['email'] : '未绑定邮箱') ?>"
                  onclick="showTeacherContact(this)">
            <i class="fa-solid fa-envelope"></i>
          </button>
        </div>

        <div class="tl-card-body">
          <div class="tl-avatar"><i class="fa-solid fa-user-tie"></i></div>
          <div class="tl-info">
            <div class="tl-name"><?= e((string)$t['real_name']) ?></div>
            <div class="tl-meta">
              <span class="tl-username">@<?= e((string)$t['username']) ?></span>
              <span class="tl-username"><i class="fa-solid fa-tag" style="font-size:11px;"></i> <?= e(($categoryMap ?? [])[(int)$t['category_id']] ?? '未分类') ?></span>
              <span class="tl-status <?= (int)$t['status'] === 1 ? 'active' : 'inactive' ?>"><?= (int)$t['status'] === 1 ? '启用' : '禁用' ?></span>
            </div>
          </div>
        </div>

        <div class="tl-actions">
          <a href="<?= e(TenantResolver::url('system/teachers/edit/' . (int)$t['id'])) ?>" class="tl-action-btn">
            <i class="fa-solid fa-pen"></i> 编辑
          </a>
          <form method="post" action="<?= e($base) ?>" onsubmit="return confirm('确定要删除该老师吗？')">
            <?= Csrf::field() ?>
            <input type="hidden" name="delete_id" value="<?= (int)$t['id'] ?>">
            <button type="submit" class="tl-action-btn danger">
              <i class="fa-solid fa-trash"></i> 删除
            </button>
          </form>
        </div>
      </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <?php
  $perPage = $pages > 0 ? max(1, (int)ceil((int)$data['total'] / $pages)) : 15;
  xk_legacy_pagination((int)$data['total'], $page, $perPage, 'system/teachers', array_filter([
      'search' => $search !== '' ? $search : null,
      'category_id' => (int)($categoryId ?? -1) >= 0 ? (int)$categoryId : null,
  ], static fn ($v) => $v !== null));
  ?>
</div>

<div id="tlContactModal" class="tl-modal" style="display:none;" onclick="if(event.target===this)closeTeacherContact()">
  <div class="tl-modal-box">
    <div class="tl-modal-header">
      <h3 id="tlContactModalTitle">联系方式</h3>
      <button type="button" class="tl-modal-close" onclick="closeTeacherContact()">&times;</button>
    </div>
    <div class="tl-modal-body">
      <div class="tl-modal-icon" id="tlContactModalIcon"><i class="fa-solid fa-phone"></i></div>
      <p class="tl-modal-value" id="tlContactModalValue"></p>
    </div>
    <div class="tl-modal-footer">
      <button type="button" class="tl-modal-ok" onclick="closeTeacherContact()">知道了</button>
    </div>
  </div>
</div>

<script>
function showTeacherContact(btn) {
    var modal = document.getElementById('tlContactModal');
    var title = document.getElementById('tlContactModalTitle');
    var iconWrap = document.getElementById('tlContactModalIcon');
    var valueEl = document.getElementById('tlContactModalValue');
    if (!modal || !btn) return;

    var type = btn.getAttribute('data-type');
    var name = btn.getAttribute('data-name') || '';
    var value = btn.getAttribute('data-value') || '';

    if (type === 'phone') {
        title.textContent = name + ' · 电话';
        iconWrap.innerHTML = '<i class="fa-solid fa-phone"></i>';
    } else {
        title.textContent = name + ' · 邮箱';
        iconWrap.innerHTML = '<i class="fa-solid fa-envelope"></i>';
    }
    valueEl.textContent = value;
    modal.style.display = 'flex';
}

function closeTeacherContact() {
    var modal = document.getElementById('tlContactModal');
    if (modal) modal.style.display = 'none';
}
</script>
<?php admin_layout_footer(); ?>
