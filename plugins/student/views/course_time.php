<?php
/** @var array $student @var array $courses @var int $courseId @var ?array $selected @var array $slotCapacityMap @var array $times @var array $days @var array $teachers @var string $csrfField @var string $backUrl */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('按课程设置上课时间', $backUrl);
student_admin_flash(\Plugin\student\StudentHourService::flashGet());
$grouped = [];
foreach ($times as $t) {
    $grouped[(int)$t['day_of_week']][] = $t;
}
?>
<div class="panel">
  <strong><?= e($student['real_name']) ?></strong>
  <span style="margin-left:16px">
    <?php foreach ($courses as $cid => $c): ?>
      <a href="<?= e(TenantResolver::url('student/course-time', ['student_id' => $student['id'], 'course_id' => $cid])) ?>"
         style="<?= $cid === $courseId ? 'font-weight:500;text-decoration:underline' : '' ?>"><?= e($c['name']) ?></a>&nbsp;
    <?php endforeach; ?>
    <?php if ($courses === []): ?><span class="muted">该学员暂无有效课程</span><?php endif; ?>
  </span>
</div>
<?php if ($selected !== null): ?>
<form class="panel" method="post" action="<?= e(TenantResolver::url('student/course-time', ['student_id' => $student['id']])) ?>">
  <?= $csrfField ?>
  <input type="hidden" name="student_id" value="<?= e($student['id']) ?>">
  <input type="hidden" name="course_id" value="<?= e($courseId) ?>">
  <div style="display:grid;grid-template-columns:240px;gap:12px">
    <label>授课老师<br>
      <select name="teacher_id" required style="width:100%">
        <option value="">请选择老师</option>
        <?php foreach ($teachers as $t): ?>
          <option value="<?= e($t['id']) ?>" <?= (int)$t['id'] === (int)$selected['teacher_id'] ? 'selected' : '' ?>><?= e($t['real_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div style="margin-top:14px">
    <strong>上课时段</strong><span class="muted">（括号内为 已约/上限；容量已满的时段不可勾选）</span>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:6px;margin-top:8px">
      <?php foreach ($days as $dNum => $dName): ?>
        <?php if (!isset($grouped[$dNum])) continue; ?>
        <div>
          <div class="muted" style="font-weight:500"><?= e($dName) ?></div>
          <?php foreach ($grouped[$dNum] as $t): ?>
            <?php
            $cap = $slotCapacityMap[(int)$t['id']] ?? null;
            $enrolled = (int)($cap['enrolled'] ?? 0);
            $max = (int)($cap['max'] ?? 0);
            $full = $max > 0 && $enrolled >= $max;
            $checked = in_array((int)$t['id'], $selected['times'], true);
            ?>
            <label style="display:block;font-size:13px;<?= $full && !$checked ? 'color:#aaa' : '' ?>">
              <input type="checkbox" name="class_time[]" value="<?= e($t['id']) ?>" <?= $checked ? 'checked' : '' ?> <?= $full && !$checked ? 'disabled' : '' ?>>
              <?= e(substr((string)$t['start_time'], 0, 5)) ?>-<?= e(substr((string)$t['end_time'], 0, 5)) ?>
              <span class="muted">（<?= $enrolled ?>/<?= $max ?>）</span>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div style="margin-top:14px"><button type="submit">保存</button></div>
</form>
<?php endif; ?>
<?php student_admin_footer(); ?>
