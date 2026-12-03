<?php
/** @var array $student @var array $stats @var array $courses @var array $teachers @var string $error @var string $csrfField @var string $backUrl */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('学员选课开课', $backUrl);
if ($error !== '') {
    echo '<div class="flash error">' . e($error) . '</div>';
}
?>
<div class="panel"><strong><?= e($student['real_name']) ?></strong>
  <span class="muted">剩余课时（含赠课）：<strong class="num"><?= e($stats['total']) ?></strong></span>
</div>
<form class="panel" method="post" action="<?= e(TenantResolver::url('student/select-course')) ?>">
  <?= $csrfField ?>
  <input type="hidden" name="student_id" value="<?= e($student['id']) ?>">
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
    <label>课程<br>
      <select name="course_id" required style="width:100%">
        <option value="">请选择课程</option>
        <?php foreach ($courses as $c): ?>
          <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?>（¥<?= e(number_format((float)$c['price'], 2)) ?>/节<?= $c['teacher_name'] ? ' · ' . e($c['teacher_name']) : '' ?>）</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>课时数<br><input type="number" name="hours" min="1" step="1" required style="width:100%"></label>
    <label>授课老师<br>
      <select name="teacher_id" required style="width:100%">
        <option value="">请选择老师</option>
        <?php foreach ($teachers as $t): ?>
          <option value="<?= e($t['id']) ?>"><?= e($t['real_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>教材费（¥）<br><input type="number" name="material_fee" min="0" step="0.01" value="0" style="width:100%"></label>
    <label>实付金额（¥）<br><input type="number" name="amount" min="0" step="0.01" required style="width:100%"></label>
  </div>
  <p class="muted" style="font-size:12px;margin:10px 0 0">应付金额 = 课程单价 × 课时 + 教材费，仅供参考；入账与通知使用上方填写的实付金额。</p>
  <div style="margin-top:12px"><button type="submit">确认开课</button></div>
</form>
<?php student_admin_footer(); ?>
