<?php
/** @var string $message @var array $results @var array $stats @var string $csrfField @var string $backUrl */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('分配学员给老师', $backUrl);
if ($message !== '') {
    echo '<div class="flash ' . ($results !== [] ? 'success' : 'error') . '">' . e($message) . '</div>';
}
?>
<form class="panel" method="post" action="<?= e(TenantResolver::url('student/assign-teachers')) ?>"
      onsubmit="return confirm('将把所有未分配老师的学员按顺序轮转分配给在职老师，确定执行？')">
  <?= $csrfField ?>
  <strong>轮转分配</strong>
  <p class="muted" style="margin:6px 0">把「没有老师的在职学员」按顺序轮流分配给在职老师，并同步更新其全部课程的授课老师。</p>
  <button type="submit">开始分配</button>
</form>
<?php if ($results !== []): ?>
<div class="panel"><strong>本次分配结果</strong></div>
<div class="panel" style="padding:0;overflow:hidden">
  <table>
    <thead><tr><th>#</th><th>学员</th><th>分配老师</th></tr></thead>
    <tbody>
    <?php foreach ($results as $i => $r): ?>
      <tr><td class="num"><?= $i + 1 ?></td><td><?= e($r['student']) ?></td><td><?= e($r['teacher']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<div class="panel"><strong>当前老师带教人数</strong></div>
<div class="panel" style="padding:0;overflow:hidden">
  <table>
    <thead><tr><th>老师</th><th>学员数</th></tr></thead>
    <tbody>
    <?php if ($stats === []): ?>
      <tr><td colspan="2" class="muted" style="text-align:center;padding:24px">暂无在职老师</td></tr>
    <?php endif; ?>
    <?php foreach ($stats as $s): ?>
      <tr><td><?= e($s['real_name']) ?></td><td class="num"><?= e($s['student_count']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php student_admin_footer(); ?>
