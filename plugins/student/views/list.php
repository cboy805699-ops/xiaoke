<?php
/**
 * 学员管理列表（UI 重设计样板页 2026-12）。
 * 功能与旧 student_list.php 对齐：排序 / 搜索 / 批量删除 / 新生标 / 课时预警 /
 * 提醒 / 更多菜单（赠课·退费·删除）/ 会员管理下拉（微信访客·绑定审核·回收站）；
 * 老师角色仅可见自己关联学员且操作收敛为「详情」。
 *
 * @var array $rows @var array $teachers @var int $total @var int $page @var int $pages
 * @var string $search @var string $sort @var bool $isTeacher
 */
use App\Auth\Auth;
use App\Core\Csrf;
use App\Tenant\TenantResolver;
use Plugin\student\StudentHourService;
use Plugin\portal\PortalService;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$isAdmin = Auth::isAdmin();
$listQuery = static fn (int $p): array => array_filter([
    'page' => $p > 1 ? $p : null,
    'search' => $search !== '' ? $search : null,
    'sort' => $sort !== '' ? $sort : null,
], static fn ($v) => $v !== null);

admin_layout_header('学员管理', '教务', '', false);
admin_layout_flash(StudentHourService::flashGet());
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-users" style="color:var(--xk-primary)"></i>学员管理
    <span class="xk-tag xk-tag-muted">共 <?= e((string)$total) ?> 人</span>
  </h1>
  <?php if ($isAdmin): ?>
  <div class="xk-page-actions">
    <div class="xk-dd" id="memberDd">
      <button type="button" class="xk-btn xk-btn-sm" id="memberDdBtn" title="会员管理"><i class="fa-solid fa-id-card"></i> 会员管理</button>
      <div class="xk-dd-menu">
        <a href="<?= e(TenantResolver::url('student/wx-guests')) ?>"><i class="fa-brands fa-weixin"></i>微信访客</a>
        <a href="<?= e(TenantResolver::url('student/wx-bind')) ?>"><i class="fa-solid fa-link"></i>绑定审核</a>
        <a href="<?= e(TenantResolver::url('student/trash')) ?>"><i class="fa-solid fa-trash-can"></i>回收站</a>
      </div>
    </div>
    <a class="xk-btn xk-btn-primary xk-btn-sm" href="<?= e(TenantResolver::url('student/create')) ?>"><i class="fa-solid fa-plus"></i> 新增学员</a>
  </div>
  <?php endif; ?>
</div>

<div class="xk-card">
  <form method="get" action="<?= e(TenantResolver::url('student')) ?>" class="xk-form-row" style="margin-bottom:0">
    <select name="sort" class="xk-select" onchange="this.form.submit()" style="width:120px">
      <option value="" <?= $sort === '' ? 'selected' : '' ?>>按入学</option>
      <option value="remaining_asc" <?= $sort === 'remaining_asc' ? 'selected' : '' ?>>课时 ↑</option>
      <option value="remaining_desc" <?= $sort === 'remaining_desc' ? 'selected' : '' ?>>课时 ↓</option>
    </select>
    <input type="text" name="search" class="xk-input" style="width:220px" placeholder="姓名 / 手机号 / 用户名"
           value="<?= e($search) ?>" autocomplete="off">
    <button type="submit" class="xk-btn xk-btn-primary"><i class="fa-solid fa-magnifying-glass"></i> 搜索</button>
  </form>
</div>

<div class="xk-card xk-card-flush">
  <?php if ($rows === []): ?>
    <div class="xk-empty"><div class="xk-empty-icon">👥</div><?= $search !== '' ? '未找到匹配的学员' : '暂无学员数据' ?></div>
  <?php else: ?>
    <?php if ($isAdmin): ?>
    <form method="post" id="batchForm" action="<?= e(TenantResolver::url('student/batch-delete')) ?>">
      <?= Csrf::field() ?>
      <div class="xk-row no-print" style="padding:10px 16px 0;margin-bottom:0">
        <label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--xk-text-2)">
          <input type="checkbox" id="selectAll"> 全选
        </label>
        <button type="submit" class="xk-btn xk-btn-danger xk-btn-sm"
                onclick="return confirm('确定删除所选学员吗？删除后可在回收站恢复。')">删除所选</button>
      </div>
    </form>
    <?php endif; ?>

    <div class="xk-list">
    <?php foreach ($rows as $row):
        $sid = (int)$row['id'];
        $remaining = (float)$row['remaining'];
        $hoursClass = $remaining <= 3 ? 'is-low' : ($remaining <= 10 ? 'is-warn' : '');
        $isNew = empty($row['new_viewed']) && strtotime((string)$row['created_at']) > time() - 7 * 86400;
        $teacherNames = array_values(array_unique(array_filter($teachers[$sid] ?? [], static fn ($v) => (string)$v !== '')));
        // 用户名保留在副行（旧版有独立「用户名」列），供管理员核对登录账号
        $sub = array_filter([
            (string)$row['username'] !== '' ? (string)$row['username'] : '',
            (string)$row['phone'] !== '' ? $row['phone'] : '',
            implode('、', array_slice($teacherNames, 0, 2)),
        ]);
    ?>
      <div class="xk-list-row">
        <?php if ($isAdmin): ?>
        <input type="checkbox" name="student_ids[]" value="<?= e((string)$sid) ?>" class="student-checkbox" form="batchForm" style="width:16px;height:16px">
        <?php endif; ?>
        <div class="xk-avatar"><?= e(mb_substr((string)$row['real_name'], 0, 1)) ?></div>
        <div class="xk-list-main">
          <div class="xk-list-title"><?= e((string)$row['real_name']) ?>
            <?php if ($isNew): ?><span class="xk-tag xk-tag-success">新生</span><?php endif; ?>
            <?php if ((int)$row['status'] === 0): ?><span class="xk-tag xk-tag-danger">禁用</span><?php endif; ?>
          </div>
          <?php if ($sub !== []): ?><div class="xk-list-sub"><?= e(implode(' · ', $sub)) ?></div><?php endif; ?>
        </div>
        <div class="xk-list-side">
          <span class="xk-hours <?= $hoursClass ?>"><?= e(PortalService::formatHours($remaining)) ?><small>课时</small></span>
        </div>
        <div class="xk-list-actions no-print">
          <a class="xk-link-btn is-main" href="<?= e(TenantResolver::url('student/detail/' . $sid)) ?>">详情</a>
          <?php if ($isAdmin): ?>
          <a class="xk-link-btn" href="<?= e(TenantResolver::url('student/edit/' . $sid, $listQuery($page))) ?>">编辑</a>
          <a class="xk-link-btn" href="<?= e(TenantResolver::url('student/send-reminder', ['id' => $sid])) ?>">提醒</a>
          <div class="xk-dd">
            <button type="button" class="xk-link-btn xk-dd-btn">更多 ▾</button>
            <div class="xk-dd-menu">
              <a href="<?= e(TenantResolver::url('student/gift-hours', ['id' => $sid])) ?>">赠课</a>
              <a href="<?= e(TenantResolver::url('student/refund', ['id' => $sid])) ?>">退费</a>
              <a class="is-danger" href="<?= e(TenantResolver::url('student/delete/' . $sid)) ?>"
                 onclick="return confirm('确定删除该学员吗？删除后可在回收站恢复。')">删除</a>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="xk-pager">
  <span>共 <?= e((string)$total) ?> 条 · 第 <?= e((string)$page) ?>/<?= e((string)$pages) ?> 页</span>
  <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('student', $listQuery($page - 1))) ?>">上一页</a><?php endif; ?>
  <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('student', $listQuery($page + 1))) ?>">下一页</a><?php endif; ?>
</div>

<script>
document.addEventListener('click', function (ev) {
  document.querySelectorAll('.xk-dd.is-open').forEach(function (dd) {
    if (!dd.contains(ev.target)) dd.classList.remove('is-open');
  });
});
document.querySelectorAll('.xk-dd-btn, #memberDdBtn').forEach(function (btn) {
  btn.addEventListener('click', function (ev) {
    ev.stopPropagation();
    var dd = btn.closest('.xk-dd');
    var wasOpen = dd.classList.contains('is-open');
    document.querySelectorAll('.xk-dd.is-open').forEach(function (d) { d.classList.remove('is-open'); });
    if (!wasOpen) dd.classList.add('is-open');
  });
});
var selectAll = document.getElementById('selectAll');
if (selectAll) {
  selectAll.addEventListener('change', function () {
    document.querySelectorAll('.student-checkbox').forEach(function (cb) { cb.checked = selectAll.checked; });
  });
}
</script>
<?php admin_layout_footer(); ?>
