<?php
/** @var array $student @var array $expiring @var float $remaining @var string $error @var string $success @var string $csrfField @var string $backUrl */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('发送学员提醒', $backUrl);
if ($error !== '') {
    echo '<div class="flash error">' . e($error) . '</div>';
}
if ($success !== '') {
    echo '<div class="flash success">' . e($success) . '</div>';
}
?>
<div class="panel">
  <strong><?= e($student['real_name']) ?></strong>
  <span class="muted">剩余课时 <strong class="num"><?= e($remaining) ?></strong></span>
</div>
<?php if ($expiring !== []): ?>
<div class="panel">
  <strong>3 个月内到期课程</strong>
  <ul style="margin:8px 0 0;padding-left:18px">
    <?php foreach ($expiring as $c): ?>
      <li><?= e($c['name']) ?> — <span class="num"><?= e(substr((string)$c['valid_until'], 0, 10)) ?> 到期</span></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>
<form class="panel" method="post" action="<?= e(TenantResolver::url('student/send-reminder', ['id' => $student['id']])) ?>">
  <?= $csrfField ?>
  <input type="hidden" name="id" value="<?= e($student['id']) ?>">
  <label>标题<br><input type="text" name="title" maxlength="100" required style="width:100%" value="<?= $expiring !== [] ? '课程到期提醒' : '课时提醒' ?>"></label>
  <label style="display:block;margin-top:10px">内容<br>
    <textarea name="content" rows="5" required style="width:100%"><?= $expiring !== []
        ? '您的课程【' . e($expiring[0]['name']) . '】将于 ' . e(substr((string)$expiring[0]['valid_until'], 0, 10)) . ' 到期，请及时续费。'
        : '您好，您当前剩余课时 ' . e($remaining) . ' 节，请合理安排上课时间。' ?></textarea>
  </label>
  <div style="margin-top:12px"><button type="submit">发送站内提醒</button></div>
</form>
<?php student_admin_footer(); ?>
