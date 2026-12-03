<?php
/** @var array $student @var array $details @var float $totalRefund @var float $totalRemaining @var string $error @var ?array $flash @var string $csrfField @var string $backUrl */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('学员退费结算', $backUrl);
student_admin_flash($flash);
if ($error !== '') {
    echo '<div class="flash error">' . e($error) . '</div>';
}
$disabled = (int)$student['status'] === 0;
?>
<div class="panel">
  <strong><?= e($student['real_name']) ?></strong>
  <?php if ($disabled): ?><span class="tag" style="background:#fef2f2;color:#991b1b">账户已禁用</span><?php endif; ?>
  <span class="muted" style="float:right">应退合计 <strong class="num" style="color:#d97706">¥<?= e(number_format($totalRefund, 2)) ?></strong>
    · 待清剩余课时 <strong class="num"><?= e($totalRemaining) ?></strong></span>
</div>
<div class="panel" style="padding:0;overflow:hidden">
  <table>
    <thead><tr><th>课程</th><th>购买课时</th><th>实付合计</th><th>教材费</th><th>已消主课</th><th>退费清课</th><th>赠课</th><th>剩余</th><th>可退课时</th><th>课时单价</th><th>应退</th></tr></thead>
    <tbody>
    <?php if ($details === []): ?>
      <tr><td colspan="11" class="muted" style="text-align:center;padding:24px">无可退课程记录</td></tr>
    <?php endif; ?>
    <?php foreach ($details as $d): ?>
      <tr>
        <td><?= e($d['course_name']) ?></td>
        <td class="num"><?= e($d['total_hours']) ?></td>
        <td class="num">¥<?= e(number_format($d['total_amount'], 2)) ?></td>
        <td class="num"><?= $d['material_fee'] > 0 ? '¥' . e(number_format($d['material_fee'], 2)) : '—' ?></td>
        <td class="num"><?= e($d['lesson_consumed']) ?></td>
        <td class="num"><?= e(max(0, $d['total_hours'] - $d['lesson_consumed'] - $d['refundable_hours'])) ?></td>
        <td class="num"><?= e($d['gift_hours']) ?></td>
        <td class="num"><?= e($d['remaining_hours']) ?></td>
        <td class="num"><?= e($d['refundable_hours']) ?></td>
        <td class="num"><?= $d['total_amount'] > 0 ? '¥' . e(number_format($d['unit_price'], 2)) : '—' ?></td>
        <td class="num" style="color:#d97706">¥<?= e(number_format($d['refund_amount'], 2)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php if (!$disabled && $details !== []): ?>
<form class="panel" method="post" action="<?= e(TenantResolver::url('student/refund', ['id' => $student['id']])) ?>">
  <?= $csrfField ?>
  <input type="hidden" name="id" value="<?= e($student['id']) ?>">
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
    <label>单课退费 · 课程<br>
      <select name="refund_course" style="width:100%">
        <option value="0">（不选 = 全部退费时留空）</option>
        <?php foreach ($details as $d): ?>
          <option value="<?= e($d['course_id']) ?>"><?= e($d['course_name']) ?>（应退 ¥<?= e(number_format($d['refund_amount'], 2)) ?>）</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>退费金额（¥，留 0 则按应退上限内填写）<br><input type="number" name="refund_amount" min="0" step="0.01" value="0" style="width:100%"></label>
    <label>备注（可选）<br><input type="text" name="remark" maxlength="100" style="width:100%"></label>
  </div>
  <div style="margin-top:12px"><button type="submit" onclick="return confirm('确定执行单课退费？将清空该课程剩余课时。')">单课退费</button></div>
</form>
<form class="panel" method="post" action="<?= e(TenantResolver::url('student/refund', ['id' => $student['id']])) ?>"
      onsubmit="return confirm('全部退费将清空该学员全部剩余课时并禁用账户，确定继续？')">
  <?= $csrfField ?>
  <input type="hidden" name="id" value="<?= e($student['id']) ?>">
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
    <label>全部退费金额（¥，应退上限 ¥<?= e(number_format($totalRefund, 2)) ?>）<br><input type="number" name="refund_amount_all" min="0" step="0.01" value="<?= e(number_format($totalRefund, 2, '.', '')) ?>" style="width:100%"></label>
    <label>备注（可选）<br><input type="text" name="remark_all" maxlength="100" style="width:100%"></label>
  </div>
  <div style="margin-top:12px"><button type="submit" class="danger">全部退费并禁用账户</button></div>
</form>
<?php endif; ?>
<?php student_admin_footer(); ?>
