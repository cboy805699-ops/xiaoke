<?php
/** 上课时间管理（迁移自旧 pages/class_time_list.php，P11c；写操作口径逐字，删除沿用 LIKE 模糊判断） */
/** @var string $error */
/** @var array|null $flash */
/** @var array $days */
/** @var int $campusDefaultMax */
/** @var bool $needApproval */
/** @var array $groupedTimes */
/** @var array $pendingRequests */
/** @var array $slotStudentsJson */
/** @var string $actionUrl */
use App\Core\Csrf;

require_once __DIR__ . '/../../student/views/_layout.php';

student_admin_header('上课时间管理', \App\Tenant\TenantResolver::url('course'));
student_admin_flash($flash);
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 css/pages/class_time_list.css ctl-*
   token 化等价实现（页内 scoped）；调课开关/时段卡/人数弹窗形态回退，交互 JS 契约不动。 */
?>
<style>
/* 旧 css/pages/class_time_list.css token 化等价实现 */
.panel strong { display: flex; align-items: center; gap: 8px; }
.panel strong i { color: var(--xk-primary); }
#ctlRuleForm label { font-weight: 600; color: var(--xk-text); }
.panel form label { font-size: 13px; color: var(--xk-text-2); margin-right: 10px; }
.panel form select, .panel form input[type="time"] { height: 38px; border: 1px solid var(--xk-border); border-radius: 8px; padding: 0 10px; font-size: 14px; background: var(--xk-surface); color: var(--xk-text); }
#ctlPeopleModal { position: fixed; inset: 0; margin: 0; z-index: 1000; background: rgba(0,0,0,0.45); justify-content: center; align-items: center; padding: 15px; box-sizing: border-box; }
#ctlPeopleModal:not([style*="none"]) { display: flex; }
.ctl-people-panel { background: var(--xk-surface); border-radius: 12px; width: 100%; max-width: 420px; max-height: 76vh; overflow: auto; box-shadow: var(--xk-shadow-pop); padding: 16px; box-sizing: border-box; }
/* 时间列与「人数 N/M」按钮同规格（2026-12-17 用户裁定：先缩小后调大）——桌面 14px / 手机 12px */
.ctl-time { font-size: 14px; }
.ctl-people-btn { font-size: 14px; padding: 6px 12px; height: auto; }
@media (max-width: 720px) {
  table td.ctl-time { font-size: 12px !important; }
  table .ctl-people-btn { font-size: 12px !important; padding: 5px 10px; }
}
/* 时段名称徽标（2026-12-17 区分同一时间的多个班） */
.ctl-slot-tag { display: inline-block; background: #e0e7ff; color: #4338ca; font-size: 11px; font-weight: 600; padding: 1px 7px; border-radius: 10px; vertical-align: 1px; }
/* gray 按钮与背景太融合（2026-12-17 用户反馈）：页内加浅灰底+深边框，悬停加深 */
.panel button.gray { background: #f1f5f9; border-color: #94a3b8; color: #475569; }
.panel button.gray:hover { background: #e2e8f0; color: #1e293b; border-color: #64748b; }
/* 「禁用」（关闭时段）按钮仍不够醒目（2026-12-17 用户二次反馈）：深灰实底白字，与红色「删除」区分 */
.panel button.ctl-toggle-btn { background: #475569; border-color: #475569; color: #fff; }
.panel button.ctl-toggle-btn:hover { background: #334155; border-color: #334155; color: #fff; }
/* 人数弹窗底部「关闭」按钮（2026-12-17 用户三次反馈定位：弹窗不在 .panel 内，前两次样式未覆盖）：深灰实底白字 */
.ctl-people-panel button.gray { background: #475569; border-color: #475569; color: #fff; }
.ctl-people-panel button.gray:hover { background: #334155; border-color: #334155; color: #fff; }
/* 人数弹窗学生列表 scoped（2026-12-17 用户反馈）：固定布局+允许换行，弹窗内不再挤压溢出；
   显式 white-space:normal 盖过 admin.css 手机端全局 nowrap 硬规则（id 选择器特异性更高） */
#ctlPeopleBody { margin-top: 8px; max-height: 48vh; overflow-y: auto; }
#ctlPeopleBody table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 13px; }
#ctlPeopleBody th, #ctlPeopleBody td { padding: 7px 8px; text-align: left; border-bottom: 1px solid #eef2f7; white-space: normal; word-break: break-all; vertical-align: top; }
#ctlPeopleBody thead th { background: #f8fafc; color: #64748b; font-size: 12px; font-weight: 600; }
#ctlPeopleBody th:nth-child(1), #ctlPeopleBody td:nth-child(1) { width: 26%; }
#ctlPeopleBody th:nth-child(2), #ctlPeopleBody td:nth-child(2) { width: 30%; }
#ctlPeopleBody th:nth-child(3), #ctlPeopleBody td:nth-child(3) { width: 24%; }
#ctlPeopleBody th:nth-child(4), #ctlPeopleBody td:nth-child(4) { width: 20%; }
#ctlPeopleBody td a { color: #2563eb; text-decoration: none; font-weight: 600; }
</style>
<?php if ($error): ?>
<div class="flash error"><?= e($error) ?></div>
<?php endif; ?>

<p class="muted">
  容纳人数按「同一课程 + 同一老师 + 该时间段」统计，默认
  <strong><?= $campusDefaultMax > 0 ? ($campusDefaultMax . ' 人') : '不限' ?></strong>。
  可在校区管理中修改，保存后会同步到全部上课时段。点「人数」可查看该时段已排课学生。
</p>

<div class="panel">
  <strong>学生调课</strong>
  <form method="POST" id="ctlRuleForm" action="<?= e($actionUrl) ?>" style="margin-top:8px">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="set_change_rule">
    <label class="xk-switch"><input type="checkbox" name="need_approval" value="1" id="ctlRuleSwitch" <?= $needApproval ? 'checked' : '' ?>><span class="xk-switch-slider"></span><span>学生改上课时间需要我确认</span></label>
    <div class="muted" id="ctlRuleDesc" style="font-size:12px"><?= $needApproval ? '开启后：学生提交调课申请，在本页「调课待确认」通过后才生效。' : '关闭后：学生改完立即生效，授课老师和管理员都会收到通知。' ?></div>
    <div class="muted" id="ctlRuleState" style="font-size:12px">当前：<b><?= $needApproval ? '需要确认' : '不需要确认（立即生效）' ?></b>　拨动开关即自动保存</div>
  </form>
</div>

<?php if ($pendingRequests !== []): ?>
<div class="panel">
  <strong>调课待确认（<?= count($pendingRequests) ?>）</strong>
  <?php foreach ($pendingRequests as $pr): ?>
  <div style="padding:10px 0;border-top:1px solid #eee;margin-top:8px">
    <div><strong><?= e($pr['student_name'] ?: '学生') ?></strong> · <?= e($pr['course_name'] ?: '课程') ?></div>
    <div class="muted">
      原：<?= e(\Plugin\course\CourseStudentService::timeLabel($pr['class_time'])) ?>
      → 申请：<strong><?= e(\Plugin\course\CourseStudentService::timeLabel($pr['pending_class_time'])) ?></strong>
    </div>
    <div class="muted" style="font-size:12px">提交于 <?= e((string)$pr['pending_class_time_at']) ?></div>
    <div style="margin-top:6px">
      <form method="POST" action="<?= e($actionUrl) ?>" style="display:inline">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="approve">
        <input type="hidden" name="student_course_id" value="<?= (int)$pr['id'] ?>">
        <button type="submit">通过</button>
      </form>
      <form method="POST" action="<?= e($actionUrl) ?>" style="display:inline" onsubmit="return confirm('确定拒绝该调课申请？')">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="reject">
        <input type="hidden" name="student_course_id" value="<?= (int)$pr['id'] ?>">
        <button type="submit" class="gray">拒绝</button>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="panel">
  <strong>添加上课时间</strong>
  <form method="POST" action="<?= e($actionUrl) ?>" style="margin-top:8px">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="add">
    <label>星期
      <select name="day_of_week" required>
        <option value="">请选择</option>
        <?php foreach ($days as $num => $name): ?>
        <option value="<?= $num ?>"><?= e($name) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>开始 <input type="time" name="start_time" required></label>
    <label>结束 <input type="time" name="end_time" required></label>
    <label>名称 <input type="text" name="label" maxlength="50" placeholder="可选：如 美术" style="width:110px"></label>
    <button type="submit">添加</button>
  </form>
  <p class="muted" style="font-size:12px">新建时段自动使用校区默认容纳人数（当前 <?= $campusDefaultMax > 0 ? ($campusDefaultMax . ' 人') : '不限' ?>）。同一时间可添加多条并用名称区分（如 美术/音乐/书法 都用周一 09:00-10:00），各自独立统计人数。</p>
</div>

<?php
/* 满班率汇总（2026-12-17 运营报表 P1）：启用时段的占用率 = 已排人数 ÷ 容量（不限人数不计入） */
$occSlots = 0;
$occNearFull = 0;
foreach ($groupedTimes as $daySlots) {
    foreach ($daySlots as $ct) {
        if ((int)$ct['status'] !== 1) {
            continue;
        }
        $m = \Plugin\course\CourseRecordService::slotMax($ct);
        if ($m <= 0) {
            continue;
        }
        $n = count($slotStudentsJson[(string)(int)$ct['id']] ?? []);
        $occSlots++;
        if ($n / $m >= 0.9) {
            $occNearFull++;
        }
    }
}
?>
<?php if ($occSlots > 0): ?>
<div class="panel" style="margin-bottom:10px">
  <strong>满班率概览</strong>
  <span class="muted" style="font-size:12px;margin-left:10px">
    启用时段 <?= $occSlots ?> 个 · 将满班（≥90%）<strong style="color:<?= $occNearFull > 0 ? '#dc2626' : '#059669' ?>"><?= $occNearFull ?></strong> 个 · 占用率标色：≥90% 红 / ≥70% 橙
  </span>
</div>
<?php endif; ?>

<?php foreach ($days as $dayNum => $dayName): ?>
<?php if (!empty($groupedTimes[$dayNum])): ?>
<div class="panel">
  <strong><?= e($dayName) ?></strong>
  <table style="margin-top:8px">
    <thead><tr><th>时间</th><th>容纳</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($groupedTimes[$dayNum] as $ct): ?>
    <?php
        $slotId = (int)$ct['id'];
        $max = \Plugin\course\CourseRecordService::slotMax($ct);
        $slotPeople = $slotStudentsJson[(string)$slotId] ?? [];
        $slotCount = count($slotPeople);
        $slotLabel = \Plugin\course\CourseRecordService::slotLabel($ct);
    ?>
    <tr<?= (int)$ct['status'] === 0 ? ' style="color:#aaa"' : '' ?>>
      <td class="ctl-time"><?= (trim((string)($ct['label'] ?? '')) !== '' ? '<span class="ctl-slot-tag">' . e(trim((string)$ct['label'])) . '</span> ' : '') ?><i class="fa-solid fa-clock"></i> <?= e(substr((string)$ct['start_time'], 0, 5) . ' - ' . substr((string)$ct['end_time'], 0, 5)) ?></td>
      <td>
        <?php /* 「人数/满数」形态（2026-12-17 用户裁定）：仅按钮展示（列内数字与按钮重复，已去除）；上限 0（不限）显示「不限」 */ ?>
        <button type="button" class="gray ctl-people-btn" data-slot-id="<?= $slotId ?>" data-slot-label="<?= e($slotLabel) ?>">人数 <?= $slotCount ?>/<?= $max > 0 ? $max : '不限' ?></button>
      </td>
      <td>
        <form method="POST" action="<?= e($actionUrl) ?>" style="display:inline">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="toggle">
          <input type="hidden" name="id" value="<?= $slotId ?>">
          <input type="hidden" name="status" value="<?= (int)$ct['status'] === 1 ? 0 : 1 ?>">
          <button type="submit" class="ctl-toggle-btn<?= (int)$ct['status'] === 1 ? ' gray' : '' ?>"><?= (int)$ct['status'] === 1 ? '禁用' : '启用' ?></button>
        </form>
        <form method="POST" action="<?= e($actionUrl) ?>" style="display:inline" onsubmit="return confirm('确定删除？')">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= $slotId ?>">
          <button type="submit" class="danger">删除</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php endforeach; ?>

<div class="ctl-people-panel" id="ctlPeopleModal" style="display:none">
  <strong id="ctlPeopleTitle">时段人数</strong>
  <div class="muted" id="ctlPeopleSub"></div>
  <div id="ctlPeopleBody" style="margin-top:8px"></div>
  <button type="button" class="gray" onclick="document.getElementById('ctlPeopleModal').style.display='none'">关闭</button>
</div>

<script>
(function () {
    var map = <?= json_encode($slotStudentsJson, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
    var modal = document.getElementById('ctlPeopleModal');
    var titleEl = document.getElementById('ctlPeopleTitle');
    var subEl = document.getElementById('ctlPeopleSub');
    var bodyEl = document.getElementById('ctlPeopleBody');
    if (!modal || !bodyEl) return;

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function openModal(slotId, label) {
        var list = map[String(slotId)] || [];
        titleEl.textContent = '时段人数';
        subEl.textContent = (label || '') + ' · 共 ' + list.length + ' 人';
        if (!list.length) {
            bodyEl.innerHTML = '<div class="muted">该时段暂无已排课学生</div>';
        } else {
            var html = '<table><thead><tr><th>学生</th><th>课程</th><th>老师</th><th>手机号</th></tr></thead><tbody>';
            for (var i = 0; i < list.length; i++) {
                var row = list[i] || {};
                var name = row.real_name || ('学员#' + (row.student_id || ''));
                var href = row.detail_url || '#';
                html += '<tr>'
                    + '<td><a href="' + esc(href) + '">' + esc(name) + '</a></td>'
                    + '<td>' + esc(row.course_name || '未命名课程') + '</td>'
                    + '<td>' + esc(row.teacher_name || '未指定老师') + '</td>'
                    + '<td>' + esc(row.phone || '—') + '</td>'
                    + '</tr>';
            }
            html += '</tbody></table>';
            bodyEl.innerHTML = html;
        }
        modal.style.display = '';
    }

    document.querySelectorAll('.ctl-people-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            openModal(btn.getAttribute('data-slot-id'), btn.getAttribute('data-slot-label') || '');
        });
    });
})();

(function () {
    var form = document.getElementById('ctlRuleForm');
    var sw = document.getElementById('ctlRuleSwitch');
    var desc = document.getElementById('ctlRuleDesc');
    var state = document.getElementById('ctlRuleState');
    if (!form || !sw || !desc) return;
    var textOn = '开启后：学生提交调课申请，在本页「调课待确认」通过后才生效。';
    var textOff = '关闭后：学生改完立即生效，授课老师和管理员都会收到通知。';
    function sync() { desc.textContent = sw.checked ? textOn : textOff; }
    function setState(html, cls) {
        if (!state) return;
        state.innerHTML = html;
        state.className = 'muted' + (cls ? ' ' + cls : '');
    }
    function stateText() {
        return '当前：<b>' + (sw.checked ? '需要确认' : '不需要确认（立即生效）') + '</b>　拨动开关即自动保存';
    }
    sync();
    var busy = false;
    sw.addEventListener('change', function () {
        sync();
        if (busy) return;
        busy = true;
        var token = form.querySelector('input[name="_csrf"]');
        var body = new URLSearchParams();
        body.set('action', 'set_change_rule');
        body.set('ajax', '1');
        if (token) body.set('_csrf', token.value);
        if (sw.checked) body.set('need_approval', '1'); // 未勾选不提交，后端按 isset 判断
        sw.disabled = true;
        setState('正在保存…');
        fetch(window.location.href, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString()
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (!res || !res.ok) throw new Error('save failed');
            setState(stateText().replace('拨动开关即自动保存', '已保存'));
            window.setTimeout(function () { setState(stateText()); }, 2000);
        }).catch(function () {
            sw.checked = !sw.checked;
            sync();
            setState('保存失败，请检查网络后重试');
        }).then(function () {
            busy = false;
            sw.disabled = false;
        });
    });
})();
</script>

<?php student_admin_footer(); ?>
