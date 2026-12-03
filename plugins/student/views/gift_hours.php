<?php
/** @var array $student @var array $stats @var array $courses @var array $giftRecords @var array $cancelledGifts @var string $error @var ?array $flash @var string $csrfField @var string $backUrl */
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService;

require __DIR__ . '/_layout.php';
student_admin_header('赠送课时', $backUrl);
student_admin_flash($flash);
if ($error !== '') {
    echo '<div class="flash error">' . e($error) . '</div>';
}
?>
<form class="panel" method="post" action="<?= e(TenantResolver::url('student/gift-hours', ['id' => $student['id']])) ?>"
      onsubmit="if(document.getElementById('confirm_gift').value!=='1'){document.getElementById('confirm_gift').value='1';return confirm('确定赠送以下课时？再次点击提交即可完成。');}return true;">
  <?= $csrfField ?>
  <input type="hidden" name="form_action" value="gift">
  <input type="hidden" name="id" value="<?= e($student['id']) ?>">
  <input type="hidden" name="confirm_gift" id="confirm_gift" value="0">
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
    <label>课程<br>
      <select name="course_id" required style="width:100%">
        <option value="">请选择课程</option>
        <?php foreach ($courses as $c): ?>
          <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?><?= $c['teacher_name'] ? '（' . e($c['teacher_name']) . '）' : '' ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>赠送课时<br><input type="number" name="hours" min="1" max="999" step="1" required style="width:100%"></label>
    <label>备注（可选）<br><input type="text" name="remark" maxlength="100" style="width:100%"></label>
  </div>
  <div style="margin-top:12px"><button type="submit">赠送课时</button></div>
</form>

<div class="panel"><strong>赠课记录（近 30 条）</strong></div>
<div class="panel" style="padding:0;overflow:hidden">
  <table>
    <thead><tr><th>时间</th><th>课程</th><th>课时</th><th>备注</th><th>操作</th></tr></thead>
    <tbody>
    <?php if ($giftRecords === []): ?>
      <tr><td colspan="5" class="muted" style="text-align:center;padding:24px">暂无赠课记录</td></tr>
    <?php endif; ?>
    <?php foreach ($giftRecords as $r): ?>
      <tr>
        <td class="num"><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
        <td><?= e($r['course_id'] > 0 ? '#' . $r['course_id'] : '—') ?></td>
        <td class="num"><?= e(CourseStudentService::hours($r['hours'])) ?></td>
        <td class="muted"><?= e($r['remark']) ?></td>
        <td>
          <?php if (empty($cancelledGifts[(int)$r['id']])): ?>
            <form method="post" action="<?= e(TenantResolver::url('student/gift-hours', ['id' => $student['id']])) ?>" style="display:inline"
                  onsubmit="return confirm('确定取消该笔赠课并扣回课时？')">
              <?= $csrfField ?>
              <input type="hidden" name="form_action" value="cancel">
              <input type="hidden" name="gift_id" value="<?= e($r['id']) ?>">
              <button type="submit" class="gray" style="padding:2px 8px;font-size:12px">取消赠课</button>
            </form>
          <?php else: ?>
            <span class="muted" style="font-size:12px">已取消</span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php student_admin_footer(); ?>
