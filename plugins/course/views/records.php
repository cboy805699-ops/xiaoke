<?php
/** 消课记录（迁移自旧 pages/course_record.php，P11c；学生视角标题「我的消课」双路由，决策 C1） */
/** @var string $pageTitle */
/** @var bool $isStudent */
/** @var bool $canEdit */
/** @var bool $isAdmin */
use App\Core\Csrf;
use Plugin\course\CourseRecordService as R;

require_once __DIR__ . '/../../student/views/_layout.php';

/** 旧 formatCrDayLabel：Y.n.j */
$crDay = static function ($day): string {
    $ts = strtotime((string)$day);
    return $ts ? date('Y.n.j', $ts) : (string)$day;
};

// 构造带筛选参数的列表 URL（旧 buildFilterUrl）
$filterUrl = static function (array $extra = []) use ($teacherId, $startDate, $endDate, $studentSearch, $filterStudentId, $listUrl): string {
    $params = array_filter([
        'teacher_id' => $teacherId > 0 ? $teacherId : 0,
        'start_date' => $startDate,
        'end_date' => $endDate,
        'student_search' => $studentSearch,
        'student_id' => $filterStudentId > 0 ? $filterStudentId : 0,
    ], static fn($v) => $v !== 0 && $v !== '');
    return $listUrl . (str_contains($listUrl, '?') ? '&' : '?') . http_build_query(array_merge($params, $extra));
};

student_admin_header($pageTitle, $isStudent ? '' : \App\Tenant\TenantResolver::url('course'));
student_admin_flash($flash);
?>
<div class="panel">
  <strong><?= e(R::hours((float)$totalStats['total_hours'])) ?></strong> 节 ·
  <?= (int)$totalStats['total_records'] ?> 次消课
  <?php if (!$isStudent && $courseStats !== []): ?>
   · <?= count($courseStats) ?> 门课程
  <?php endif; ?>
  <?php if (!$isStudent && ($role === 2 || ($isAdmin && $teacherId > 0)) && $totalCommission > 0): ?>
   · 提成合计 ¥<?= number_format($totalCommission, 0) ?>
  <?php elseif (!$isStudent && $courseStats === []): ?>
   · 上课天数 <?= (int)$total ?>
  <?php endif; ?>
</div>

<?php if (!$isStudent && $courseStats !== []): ?>
<div class="panel">
  <strong>按课程汇总（跟随当前筛选）</strong>
  <table>
    <thead><tr><th>课程</th><th>节数</th><th>次数</th><th>金额</th><?php if ($role === 2 || $teacherId > 0): ?><th>提成</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($courseStats as $cs): ?>
      <tr>
        <td><?= e($cs['course_name'] ?: '未命名课程') ?></td>
        <td class="num"><?= e((string)(float)$cs['total_hours']) ?> 节</td>
        <td><?= (int)$cs['record_count'] ?></td>
        <td class="num">¥<?= e(number_format((float)$cs['total_amount'], 2)) ?></td>
        <?php if ($role === 2 || $teacherId > 0): ?>
        <td class="num">¥<?= e((string)$cs['commission_per_lesson']) ?>/节 · ¥<?= number_format((float)$cs['total_hours'] * (float)$cs['commission_per_lesson'], 0) ?></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php if ($hasFilter && !$isStudent): ?>
<div class="panel">
  <?php if ($teacherId > 0): ?>
    <span class="tag">老师：<?= e($teacherNameMap[$teacherId] ?? ('#' . $teacherId)) ?></span>
  <?php endif; ?>
  <?php if ($filterStudentId > 0): ?>
    <span class="tag">学生：<?= e($filterStudentName) ?></span>
  <?php endif; ?>
  <?php if ($studentSearch !== ''): ?>
    <span class="tag">搜索：<?= e($studentSearch) ?></span>
  <?php endif; ?>
  <?php if ($startDate !== '' || $endDate !== ''): ?>
    <span class="tag"><?= e(($startDate ?: '…') . ' ~ ' . ($endDate ?: '…')) ?></span>
  <?php endif; ?>
  <a href="<?= e($listUrl) ?>">清除全部</a>
</div>
<?php endif; ?>

<?php if (!$isStudent): ?>
<div class="panel">
  <form method="get" action="<?= e($listUrl) ?>">
    <?php foreach (['_r' => 'course/records', 'month' => $calMonth] as $hk => $hv): ?>
      <?php if ($hv !== ''): ?><input type="hidden" name="<?= e($hk) ?>" value="<?= e($hv) ?>"><?php endif; ?>
    <?php endforeach; ?>
    <?php if ($filterStudentId > 0): ?><input type="hidden" name="student_id" value="<?= (int)$filterStudentId ?>"><?php endif; ?>
    <?php if ($isAdmin): ?>
    <label>授课老师
      <select name="teacher_id">
        <option value="0">全部老师</option>
        <?php foreach ($teachers as $t): ?>
        <option value="<?= (int)$t['id'] ?>" <?= $teacherId === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['real_name']) ?>（<?= (int)$t['student_count'] ?>人）</option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <label>学生姓名 / 手机号 <input type="text" name="student_search" value="<?= e($studentSearch) ?>" autocomplete="off"></label>
    <label>开始 <input type="date" name="start_date" value="<?= e($startDate) ?>"></label>
    <label>结束 <input type="date" name="end_date" value="<?= e($endDate) ?>"></label>
    <button type="submit">应用筛选</button>
    <a href="<?= e($listUrl) ?>">重置</a>
    <a href="<?= e($filterUrl(['export' => '1'])) ?>">导出 CSV</a>
    <a href="<?= e($addUrl) ?>">+ 去销课</a>
  </form>
</div>
<?php endif; ?>

<?php if (!$isStudent): ?>
<div class="panel" id="crCalendar">
  <div style="display:flex;align-items:center;gap:10px">
    <a href="<?= e($filterUrl(['month' => $calPrevMonth])) ?>">← 上一月</a>
    <strong><?= e($calMonthLabel) ?></strong>
    <a href="<?= e($filterUrl(['month' => $calNextMonth])) ?>">下一月 →</a>
    <?php if ($selectedDay !== ''): ?><span class="tag">已选 <?= e($crDay($selectedDay)) ?></span><?php endif; ?>
  </div>
  <table style="margin-top:10px">
    <thead><tr><th>日</th><th>一</th><th>二</th><th>三</th><th>四</th><th>五</th><th>六</th></tr></thead>
    <tbody>
    <?php foreach (array_chunk($calCells, 7) as $week): ?>
      <tr>
        <?php foreach ($week as $cell): ?>
        <td style="min-width:44px;text-align:center<?= $cell === null ? ';background:#fafafa' : '' ?>">
          <?php if ($cell === null): ?>
            &nbsp;
          <?php elseif ($cell['has']): ?>
            <a href="<?= e($filterUrl(['month' => $calMonth, 'day' => $cell['date']])) ?>"
               title="<?= e($crDay($cell['date']) . ' · ' . R::hours((float)$cell['hours']) . '节') ?>"
               style="font-weight:<?= $cell['selected'] ? '700' : '400' ?>;<?= $cell['selected'] ? 'color:var(--xk-teal,#0f766e)' : '' ?>">
              <?= (int)$cell['day'] ?><span style="display:block;font-size:10px;color:var(--xk-link-blue,#2563eb)">●</span>
            </a>
          <?php else: ?>
            <span style="<?= $cell['today'] ? 'font-weight:700' : '' ?>"><?= (int)$cell['day'] ?></span>
          <?php endif; ?>
        </td>
        <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="panel">
  <strong><?= $selectedDay !== '' ? e($crDay($selectedDay)) . ' 消课汇总' : '消课汇总' ?></strong>
  <?php if ($selectedDay === ''): ?>
    <p class="muted"><?= $markedDays === [] ? ($hasFilter && !$isStudent ? '本月当前筛选下暂无消课' : '本月暂无消课记录') : '请点击日历中有标记的日期查看' ?></p>
    <?php if (!$isStudent && $markedDays === []): ?>
      <a href="<?= e($addUrl) ?>">去销课</a>
    <?php endif; ?>
  <?php elseif ($dayGroups === []): ?>
    <p class="muted">当天暂无消课记录</p>
  <?php else: ?>
  <table style="margin-top:8px">
    <thead><tr><th>日期</th><?php if (!$isStudent): ?><th>老师</th><?php endif; ?><th>消课</th><th>学生</th><th>记录</th><?php if ($canEdit): ?><th>操作</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($dayGroups as $g):
        $day = (string)$g['day'];
        $tid = (int)($g['teacher_id'] ?? 0);
        $tname = trim((string)($g['teacher_name'] ?? ''));
        $opRole = (int)($g['operator_role'] ?? 0);
        if ($opRole === 3) { $opLabel = '管理'; $opKind = 'admin'; }
        elseif ($opRole === 2) { $opLabel = '老师'; $opKind = 'teacher'; }
        else { $opLabel = ''; $opKind = 'other'; }
    ?>
      <tr>
        <td><?= e($crDay($day)) ?></td>
        <?php if (!$isStudent): ?>
        <td><?= e($tname) ?><?= $opLabel !== '' ? ' <span class="tag">' . e($opLabel) . '</span>' : '' ?></td>
        <?php endif; ?>
        <td class="num"><strong><?= e(R::hours((float)$g['total_hours'])) ?></strong> 节</td>
        <td><?= (int)$g['student_count'] ?> 人</td>
        <td><?= (int)$g['record_count'] ?> 次</td>
        <?php if ($canEdit): ?>
        <td>
          <button type="button" class="cr-day-detail-btn gray" data-day="<?= e($day) ?>" data-teacher-id="<?= $tid ?>"
                  data-title="<?= e($crDay($day) . ($tname !== '' ? ' · ' . $tname : '')) ?>">详情</button>
          <button type="button" class="cr-day-edit-btn" data-day="<?= e($day) ?>" data-teacher-id="<?= $tid ?>"
                  data-title="<?= e($crDay($day) . ($tname !== '' ? ' · ' . $tname : '') . ' · 编辑') ?>">编辑</button>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<?php if ($canEdit): ?>
<div class="panel" id="crDetailModal" style="display:none">
  <?= Csrf::field() ?>
  <strong id="crDetailTitle">消课详情</strong>
  <div id="crDetailSummary" class="muted"></div>
  <div id="crDetailBody"><div class="muted">加载中…</div></div>
  <button type="button" class="gray" id="crDetailClose">关闭</button>
</div>

<script>
(function () {
    var detailModal = document.getElementById('crDetailModal');
    var detailTitle = document.getElementById('crDetailTitle');
    var detailSummary = document.getElementById('crDetailSummary');
    var detailBody = document.getElementById('crDetailBody');
    var detailClose = document.getElementById('crDetailClose');
    var detailBase = <?= json_encode($filterUrl(['month' => $calMonth, 'day' => $selectedDay]), JSON_UNESCAPED_UNICODE) ?>;
    var csrfToken = <?= json_encode(Csrf::token(), JSON_UNESCAPED_UNICODE) ?>;
    var currentDay = '';
    var currentTid = '0';

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function renderDayRows(data) {
        if (detailSummary) {
            detailSummary.textContent = '共消课 ' + (data.total_hours || 0) + ' 节 · ' + (data.total_count || 0) + ' 条记录'
                + (data.edit ? '（可撤销误操作）' : '');
        }
        var rows = data.rows || [];
        if (!rows.length) {
            detailBody.innerHTML = '<div class="muted">当天暂无消课学生</div>';
            return;
        }
        var html = '<table><thead><tr><th>学生</th><th>课程</th><th>操作人</th><th>时间</th><th>课时</th><th>备注</th>' + (data.edit ? '<th>操作</th>' : '') + '</tr></thead><tbody>';
        rows.forEach(function (row) {
            html += '<tr data-id="' + escapeHtml(row.id) + '">';
            html += '<td>' + escapeHtml(row.student) + '</td>';
            html += '<td>' + escapeHtml(row.course) + '</td>';
            html += '<td>' + escapeHtml(row.operator) + (row.operator_label ? ' <span class="tag">' + escapeHtml(row.operator_label) + '</span>' : '') + '</td>';
            html += '<td>' + escapeHtml(row.time) + '</td>';
            html += '<td>-' + escapeHtml(row.hours) + '节</td>';
            html += '<td>' + escapeHtml(row.remark) + '</td>';
            if (data.edit && row.can_undo) {
                html += '<td><button type="button" class="danger cr-undo-btn" data-id="' + escapeHtml(row.id) + '" data-name="' + escapeHtml(row.student) + '" data-hours="' + escapeHtml(row.hours) + '">撤销</button></td>';
            } else if (data.edit) {
                html += '<td></td>';
            }
            html += '</tr>';
        });
        html += '</tbody></table>';
        detailBody.innerHTML = html;
    }

    function loadDayDetail(day, tid, title, edit) {
        currentDay = day;
        currentTid = tid;
        if (detailTitle) detailTitle.textContent = title || (edit ? '编辑消课' : '消课详情');
        if (detailSummary) detailSummary.textContent = '';
        if (detailBody) detailBody.innerHTML = '<div class="muted">加载中…</div>';
        if (detailModal) detailModal.style.display = '';
        var url = detailBase + (detailBase.indexOf('?') >= 0 ? '&' : '?')
            + 'ajax_day_detail=1&day=' + encodeURIComponent(day)
            + '&detail_teacher_id=' + encodeURIComponent(tid)
            + (edit ? '&edit=1' : '');
        fetch(url, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    detailBody.innerHTML = '<div class="muted">加载失败</div>';
                    return;
                }
                renderDayRows(data);
            })
            .catch(function () {
                detailBody.innerHTML = '<div class="muted">加载失败</div>';
            });
    }

    document.querySelectorAll('.cr-day-detail-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            loadDayDetail(btn.getAttribute('data-day') || '', btn.getAttribute('data-teacher-id') || '0', btn.getAttribute('data-title') || '消课详情', false);
        });
    });
    document.querySelectorAll('.cr-day-edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            loadDayDetail(btn.getAttribute('data-day') || '', btn.getAttribute('data-teacher-id') || '0', btn.getAttribute('data-title') || '编辑消课', true);
        });
    });
    if (detailClose) detailClose.addEventListener('click', function () { detailModal.style.display = 'none'; });

    if (detailBody) {
        detailBody.addEventListener('click', function (e) {
            var undoBtn = e.target.closest('.cr-undo-btn');
            if (!undoBtn) return;
            var id = undoBtn.getAttribute('data-id');
            var name = undoBtn.getAttribute('data-name') || '该学生';
            var hours = undoBtn.getAttribute('data-hours') || '';
            if (!id) return;
            if (!window.confirm('确定撤销【' + name + '】的消课（' + hours + ' 节）吗？\n撤销后课时将退回学生。')) {
                return;
            }
            undoBtn.disabled = true;
            undoBtn.textContent = '撤销中…';
            var body = new URLSearchParams();
            body.set('ajax_undo_deduct', '1');
            body.set('record_id', id);
            if (csrfToken) body.set('_csrf', csrfToken);
            fetch(detailBase, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' },
                body: body.toString()
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data || !data.ok) {
                        alert((data && data.message) ? data.message : '撤销失败');
                        undoBtn.disabled = false;
                        undoBtn.textContent = '撤销';
                        return;
                    }
                    var url = detailBase + (detailBase.indexOf('?') >= 0 ? '&' : '?')
                        + 'ajax_day_detail=1&day=' + encodeURIComponent(currentDay)
                        + '&detail_teacher_id=' + encodeURIComponent(currentTid)
                        + '&edit=1';
                    return fetch(url, { credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (dayData) {
                            if (!dayData || !dayData.ok || !(dayData.rows || []).length) {
                                window.location.reload();
                                return;
                            }
                            renderDayRows(dayData);
                        });
                })
                .catch(function () {
                    alert('撤销失败，请稍后重试');
                    undoBtn.disabled = false;
                    undoBtn.textContent = '撤销';
                });
        });
    }
})();
</script>
<?php endif; ?>

<?php student_admin_footer(); ?>
