<?php
/** @var array $student @var array $courses @var array $times @var array $days @var array $teachers @var string $error @var string $success @var string $csrfField @var string $ajaxUrl @var string $backUrl */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('修改排课', $backUrl);
if ($error !== '') {
    echo '<div class="flash error">' . e($error) . '</div>';
}
if ($success !== '') {
    echo '<div class="flash success">' . e($success) . '</div>';
}
$grouped = [];
foreach ($times as $t) {
    $grouped[(int)$t['day_of_week']][] = $t;
}
?>
<form class="panel" method="post" action="<?= e(TenantResolver::url('student/edit-schedule', ['student_id' => $student['id']])) ?>">
  <?= $csrfField ?>
  <input type="hidden" name="student_id" value="<?= e($student['id']) ?>">
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
    <label>课程<br>
      <select name="course_id" id="course_id" required style="width:100%" onchange="loadSchedule()">
        <option value="">请选择课程</option>
        <?php foreach ($courses as $c): ?>
          <option value="<?= e($c['course_id']) ?>"><?= e($c['course_name'] ?: '#' . $c['course_id']) ?>（现老师：<?= e($c['teacher_name'] ?: '未分配') ?>）</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>授课老师<br>
      <select name="teacher_id" id="teacher_id" required style="width:100%">
        <option value="">请先选择授课老师</option>
        <?php foreach ($teachers as $t): ?>
          <option value="<?= e($t['id']) ?>"><?= e($t['real_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div style="margin-top:14px">
    <strong>上课时段</strong><span class="muted">（括号内为 已约/上限；勾选后保存）</span>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:6px;margin-top:8px">
      <?php foreach ($days as $dNum => $dName): ?>
        <?php if (!isset($grouped[$dNum])) continue; ?>
        <div>
          <div class="muted" style="font-weight:500"><?= e($dName) ?></div>
          <?php foreach ($grouped[$dNum] as $t): ?>
            <label style="display:block;font-size:13px">
              <input type="checkbox" name="class_time[]" value="<?= e($t['id']) ?>" data-slot="<?= e($t['id']) ?>">
              <?= e(substr((string)$t['start_time'], 0, 5)) ?>-<?= e(substr((string)$t['end_time'], 0, 5)) ?>
              <span class="muted cap-hint" data-slot="<?= e($t['id']) ?>"></span>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($grouped === []): ?><div class="muted">暂无可选时段</div><?php endif; ?>
    </div>
  </div>
  <div style="margin-top:14px"><button type="submit">保存排课</button></div>
</form>
<script>
var AJAX_URL = <?= json_encode($ajaxUrl, JSON_UNESCAPED_UNICODE) ?>;
function loadSchedule() {
  var courseId = document.getElementById('course_id').value;
  var caps = document.querySelectorAll('.cap-hint');
  caps.forEach(function (el) { el.textContent = ''; });
  if (!courseId) return;
  var xhr = new XMLHttpRequest();
  xhr.open('GET', AJAX_URL + '&course_id=' + courseId, true);
  xhr.onreadystatechange = function () {
    if (xhr.readyState !== 4 || xhr.status !== 200) return;
    var res;
    try { res = JSON.parse(xhr.responseText); } catch (e) { return; }
    if (res.teacher_id) document.getElementById('teacher_id').value = res.teacher_id;
    document.querySelectorAll('input[name="class_time[]"]').forEach(function (cb) { cb.checked = false; });
    (res.class_time || []).forEach(function (id) {
      var cb = document.querySelector('input[name="class_time[]"][value="' + id + '"]');
      if (cb) cb.checked = true;
    });
    Object.keys(res.slot_capacity || {}).forEach(function (id) {
      var cap = res.slot_capacity[id];
      var el = document.querySelector('.cap-hint[data-slot="' + id + '"]');
      if (el) el.textContent = '（' + (cap.enrolled || 0) + '/' + (cap.max || 0) + '）';
    });
  };
  xhr.send();
}
</script>
<?php student_admin_footer(); ?>
