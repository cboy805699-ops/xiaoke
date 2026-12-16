<?php
/**
 * 学生列表（旧 pages/student_list.php:128-259 + css/student_list.css v6 视觉回退 · R3-1）。
 * 功能契约不变：排序 / 搜索 / 批量删除 / 新生标 / 课时预警 / 提醒 / 更多菜单（赠课·退费·删除）/
 * 会员管理下拉（回收站；微信访客·绑定审核按用户决策 2026-12-16 已移除）；老师角色仅可见自己关联学员且操作收敛为「详情+提醒」。
 * 视觉：旧 .page-title-box/.sl-* 结构与样式（admin.css body.admin-backend 作用域原值移植），
 * 列表行无圆形头像，分页回退旧 renderPagination 形态（首页/尾页+页码下拉）。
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

/** 旧 modules/functions.php:3799 renderPagination 等价移植（markup 原样，样式见 admin.css R3-1 分页段） */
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

admin_layout_header('学生管理', '教务', '', false);
admin_layout_flash(StudentHourService::flashGet());

$perPage = $pages > 0 ? max(1, (int)ceil($total / $pages)) : 15;
$editReturnQuery = $listQuery($page);
?>
<div class="page-title-box sl-head">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-users"></i>学生列表
            <span class="sl-count">共 <?= e((string)$total) ?> 人</span>
        </div>
        <?php if ($isAdmin): ?>
        <div class="page-title-actions">
            <div class="sl-member">
                <button type="button" class="sl-member-btn" id="slMemberBtn" title="会员管理" aria-expanded="false">
                    <i class="fa-solid fa-id-card"></i>
                </button>
                <div class="sl-member-menu" id="slMemberMenu">
                    <a href="<?= e(TenantResolver::url('student/trash')) ?>">
                        <i class="fa-solid fa-trash"></i>回收站
                    </a>
                </div>
            </div>
            <a href="<?= e(TenantResolver::url('student/create')) ?>" class="xk-btn-head is-primary" title="添加学生">
                <i class="fa-solid fa-plus"></i><span>添加学生</span>
            </a>
            <a href="<?= e(TenantResolver::url('student/idle')) ?>" class="xk-btn-head" title="久未上课查询">
                <i class="fa-solid fa-hourglass-half"></i><span>久未上课</span>
            </a>
        </div>
        <?php else: ?>
        <div class="page-title-actions">
            <?php /* 老师视角：桌面显示完整按钮；窄屏（≤720px）收起为图标下拉，与会员管理同交互 */ ?>
            <a href="<?= e(TenantResolver::url('student/idle')) ?>" class="xk-btn-head sl-head-idle-link" title="久未上课查询">
                <i class="fa-solid fa-hourglass-half"></i><span>久未上课</span>
            </a>
            <div class="sl-member sl-head-more">
                <button type="button" class="sl-member-btn" title="更多" aria-expanded="false">
                    <i class="fa-solid fa-ellipsis"></i>
                </button>
                <div class="sl-member-menu">
                    <a href="<?= e(TenantResolver::url('student/idle')) ?>">
                        <i class="fa-solid fa-hourglass-half"></i>久未上课
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="sl-card">
    <form method="get" class="sl-search-bar" action="<?= e(TenantResolver::formAction()) ?>">
        <?= TenantResolver::formFields('student') ?>
        <select name="sort" class="sl-sort" onchange="this.form.submit()">
            <option value="" <?= $sort === '' ? 'selected' : '' ?>>入学</option>
            <option value="remaining_asc" <?= $sort === 'remaining_asc' ? 'selected' : '' ?>>课时↑</option>
            <option value="remaining_desc" <?= $sort === 'remaining_desc' ? 'selected' : '' ?>>课时↓</option>
        </select>
        <input type="text" name="search" class="sl-search-input" placeholder="姓名/手机号" value="<?= e($search) ?>" autocomplete="off">
        <button type="submit" class="sl-search-btn">搜索</button>
    </form>

    <?php if ($rows === []): ?>
    <div class="sl-empty"><?= $search !== '' ? '未找到匹配的学生' : '暂无学生数据' ?></div>
    <?php else: ?>

    <?php if ($isAdmin): ?>
    <form method="post" id="batchForm" action="<?= e(TenantResolver::url('student/batch-delete')) ?>">
      <?= Csrf::field() ?>
      <div class="sl-batch">
        <label class="sl-check-all">
            <input type="checkbox" id="selectAll">
            <span>全选</span>
        </label>
        <button type="submit" class="sl-batch-del"
                onclick="return confirm('确定删除选中的学生吗？删除后可在回收站恢复。')">删除所选</button>
      </div>
    <?php endif; ?>

    <div class="sl-table-wrap">
    <table class="xk-table sl-table">
      <colgroup>
        <?php if ($isAdmin): ?><col style="width:4%"><?php endif; ?>
        <col style="width:<?= $isAdmin ? 20 : 24 ?>%">
        <col style="width:<?= $isAdmin ? 14 : 18 ?>%">
        <?php if ($isAdmin): ?><col style="width:20%"><?php endif; ?>
        <col style="width:<?= $isAdmin ? 12 : 16 ?>%">
        <col style="width:<?= $isAdmin ? 30 : 42 ?>%">
      </colgroup>
      <thead>
      <tr>
        <?php if ($isAdmin): ?><th>选</th><?php endif; ?>
        <th>学员</th>
        <th>电话</th>
        <?php if ($isAdmin): ?><th>关联老师 / 课程</th><?php endif; ?>
        <th>剩余课时</th>
        <th style="text-align:right">操作</th>
      </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row):
          $sid = (int)$row['id'];
          $remaining = (float)$row['remaining'];
          $hoursClass = $remaining <= 3 ? 'is-low' : ($remaining <= 10 ? 'is-warn' : '');
          $isNew = empty($row['new_viewed']) && strtotime((string)$row['created_at']) > time() - 7 * 86400;
          $teacherNames = array_values(array_unique(array_filter($teachers[$sid] ?? [], static fn ($v) => (string)$v !== '')));
      ?>
        <tr>
          <?php if ($isAdmin): ?>
          <td><label class="sl-check"><input type="checkbox" name="student_ids[]" value="<?= e((string)$sid) ?>" class="student-checkbox" form="batchForm"></label></td>
          <?php endif; ?>
          <td>
            <div class="sl-name">
                <?= e((string)$row['real_name']) ?>
                <?php if ($isNew): ?><em class="sl-tag">新生</em><?php endif; ?>
                <?php if ((int)$row['status'] === 0): ?><em class="sl-tag is-off">禁用</em><?php endif; ?>
            </div>
          </td>
          <td style="color:var(--xk-text-2)"><?= e((string)$row['phone']) ?: '—' ?></td>
          <?php if ($isAdmin): ?>
          <td style="color:var(--xk-text-2);word-break:break-all"><?= e(implode('、', $teacherNames)) ?: '—' ?></td>
          <?php endif; ?>
          <td><span class="sl-hours <?= $hoursClass ?>"><?= e(PortalService::formatHours($remaining)) ?><span>课时</span></span></td>
          <td style="text-align:right;white-space:nowrap">
            <a class="sl-act is-main" href="<?= e(TenantResolver::url('student/detail/' . $sid)) ?>">详情</a>
            <?php if ($isAdmin): ?>
            <a class="sl-act" href="<?= e(TenantResolver::url('student/edit/' . $sid, $editReturnQuery)) ?>">编辑</a>
            <a class="sl-act" href="<?= e(TenantResolver::url('student/send-reminder', ['id' => $sid])) ?>">提醒</a>
            <span class="sl-more">
                <button type="button" class="sl-act sl-more-btn">更多</button>
                <span class="sl-more-menu">
                    <a href="<?= e(TenantResolver::url('student/gift-hours', ['id' => $sid])) ?>">赠课</a>
                    <a href="<?= e(TenantResolver::url('student/refund', ['id' => $sid])) ?>">退费</a>
                    <a class="is-danger" href="<?= e(TenantResolver::url('student/delete/' . $sid, ['_csrf' => \App\Core\Csrf::token()])) ?>"
                       onclick="return confirm('确定删除该学生吗？删除后可在回收站恢复。')">删除</a>
                </span>
            </span>
            <?php else: ?>
            <a class="sl-act" href="<?= e(TenantResolver::url('student/send-reminder', ['id' => $sid])) ?>">提醒</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>

    <?php if ($isAdmin): ?>
    </form>
    <?php endif; ?>

    <?php // 手机端卡片形态（旧 sl-row 原样回退；桌面由 CSS 隐藏，见 admin.css sl-cards 段） ?>
    <div class="sl-list">
    <?php foreach ($rows as $row):
        $sid = (int)$row['id'];
        $remaining = (float)$row['remaining'];
        $hoursClass = $remaining <= 3 ? 'is-low' : ($remaining <= 10 ? 'is-warn' : '');
        $isNew = empty($row['new_viewed']) && strtotime((string)$row['created_at']) > time() - 7 * 86400;
        $teacherNames = array_values(array_unique(array_filter($teachers[$sid] ?? [], static fn ($v) => (string)$v !== '')));
        $subParts = [];
        if ((string)$row['phone'] !== '') $subParts[] = (string)$row['phone'];
        if ($teacherNames !== []) $subParts[] = implode('、', $teacherNames);
    ?>
        <div class="sl-row">
            <div class="sl-row-main">
                <?php if ($isAdmin): ?>
                <label class="sl-check">
                    <input type="checkbox" name="student_ids[]" value="<?= e((string)$sid) ?>" class="student-checkbox" form="batchForm">
                </label>
                <?php endif; ?>
                <div class="sl-info">
                    <div class="sl-name">
                        <?= e((string)$row['real_name']) ?>
                        <?php if ($isNew): ?><em class="sl-tag">新生</em><?php endif; ?>
                        <?php if ((int)$row['status'] === 0): ?><em class="sl-tag is-off">禁用</em><?php endif; ?>
                    </div>
                    <?php if ($subParts !== []): ?>
                    <div class="sl-sub"><?= e(implode(' · ', $subParts)) ?></div>
                    <?php endif; ?>
                </div>
                <div class="sl-hours <?= $hoursClass ?>"><?= e(PortalService::formatHours($remaining)) ?><span>课时</span></div>
            </div>
            <div class="sl-actions<?= $isAdmin ? '' : ' is-simple' ?>">
                <a class="sl-act is-main" href="<?= e(TenantResolver::url('student/detail/' . $sid)) ?>">详情</a>
                <?php if ($isAdmin): ?>
                <a class="sl-act" href="<?= e(TenantResolver::url('student/edit/' . $sid, $editReturnQuery)) ?>">编辑</a>
                <a class="sl-act" href="<?= e(TenantResolver::url('student/send-reminder', ['id' => $sid])) ?>">提醒</a>
                <div class="sl-more">
                    <button type="button" class="sl-act sl-more-btn">更多</button>
                    <div class="sl-more-menu">
                        <a href="<?= e(TenantResolver::url('student/gift-hours', ['id' => $sid])) ?>">赠课</a>
                        <a href="<?= e(TenantResolver::url('student/refund', ['id' => $sid])) ?>">退费</a>
                        <a class="is-danger" href="<?= e(TenantResolver::url('student/delete/' . $sid, ['_csrf' => \App\Core\Csrf::token()])) ?>"
                           onclick="return confirm('确定删除该学生吗？删除后可在回收站恢复。')">删除</a>
                    </div>
                </div>
                <?php else: ?>
                <a class="sl-act" href="<?= e(TenantResolver::url('student/send-reminder', ['id' => $sid])) ?>">提醒</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
    </div>

    <?php xk_legacy_pagination($total, $page, $perPage, 'student', $listQuery($page)); ?>
    <?php endif; ?>
</div>

<script>
function toggleSelectAll() {
    var selectAll = document.getElementById('selectAll');
    var checkboxes = document.querySelectorAll('.student-checkbox');
    if (!selectAll) return;
    checkboxes.forEach(function (cb) { cb.checked = selectAll.checked; });
}
(function () {
    var selectAll = document.getElementById('selectAll');
    if (selectAll) selectAll.addEventListener('change', toggleSelectAll);

    document.querySelectorAll('.sl-more-btn').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var wrap = btn.closest('.sl-more');
            document.querySelectorAll('.sl-more.is-open').forEach(function (el) {
                if (el !== wrap) el.classList.remove('is-open');
            });
            var member = document.querySelector('.sl-member.is-open');
            if (member) member.classList.remove('is-open');
            if (wrap) wrap.classList.toggle('is-open');
        });
    });

    document.querySelectorAll('.sl-member-btn').forEach(function (btn) {
        var wrap = btn.closest('.sl-member');
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            document.querySelectorAll('.sl-more.is-open').forEach(function (el) {
                el.classList.remove('is-open');
            });
            document.querySelectorAll('.sl-member.is-open').forEach(function (el) {
                if (el !== wrap) el.classList.remove('is-open');
            });
            var open = wrap.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    document.addEventListener('click', function () {
        document.querySelectorAll('.sl-more.is-open, .sl-member.is-open').forEach(function (el) {
            el.classList.remove('is-open');
        });
        document.querySelectorAll('.sl-member-btn').forEach(function (b) {
            b.setAttribute('aria-expanded', 'false');
        });
    });
})();
</script>
<?php admin_layout_footer(); ?>
