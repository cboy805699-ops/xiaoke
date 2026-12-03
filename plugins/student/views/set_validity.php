<?php
/** @var array $student @var ?array $row @var int $courseId @var string $error @var string $success @var string $csrfField @var string $backUrl */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('学程时效设置', $backUrl);
if ($error !== '') {
    echo '<div class="flash error">' . e($error) . '</div>';
}
if ($success !== '') {
    echo '<div class="flash success">' . e($success) . '</div>';
}
?>
<div class="panel">
  <strong><?= e($student['real_name']) ?></strong>
  <span class="muted">课程：<?= e($row['course_name'] ?? ('#' . $courseId)) ?></span>
</div>
<?php if ($row === null): ?>
<div class="panel muted">该学员未购买此课程，无法设置有效期。</div>
<?php else: ?>
<form class="panel" method="post"
      action="<?= e(TenantResolver::url('student/set-validity', ['student_id' => $student['id'], 'course_id' => $courseId])) ?>">
  <?= $csrfField ?>
  <input type="hidden" name="student_id" value="<?= e($student['id']) ?>">
  <input type="hidden" name="course_id" value="<?= e($courseId) ?>">
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
    <label>生效日期（留空 = 立即生效）<br>
      <input type="date" name="valid_from" value="<?= e($row['valid_from'] ? substr((string)$row['valid_from'], 0, 10) : '') ?>" style="width:100%">
    </label>
    <label>失效日期（留空 = 永久有效）<br>
      <input type="date" name="valid_until" value="<?= e($row['valid_until'] ? substr((string)$row['valid_until'], 0, 10) : '') ?>" style="width:100%">
    </label>
  </div>
  <div style="margin-top:12px"><button type="submit">保存</button></div>
</form>
<?php endif; ?>
<?php student_admin_footer(); ?>
