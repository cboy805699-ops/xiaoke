<?php
/** 收支统计（旧 pages/income_stats.php）：净收入 = 实收 − 佣金 − 退费 */
/** @var array $stats */
/** @var array|null $flash */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('收入统计', '系统');
admin_layout_flash($flash);
?>
<div class="panel">
  <form method="GET" class="row">
    <input type="hidden" name="_r" value="system/income">
    <label>起始 <input type="date" name="start_date" value="<?= e($stats['start']) ?>"></label>
    <label>结束 <input type="date" name="end_date" value="<?= e($stats['end']) ?>"></label>
    <label>课程 <select name="course_id"><option value="0">全部课程</option>
      <?php foreach ($stats['courses'] as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$stats['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    </select></label>
    <button type="submit">统计</button>
  </form>
</div>
<div class="grid">
  <div class="stat"><span>充值实收</span><b class="num">¥<?= e(number_format($stats['total_amount'], 2)) ?></b></div>
  <div class="stat"><span>退费金额</span><b class="num">¥<?= e(number_format($stats['total_refund'], 2)) ?></b></div>
  <div class="stat"><span>推荐佣金</span><b class="num">¥<?= e(number_format($stats['total_commission'], 2)) ?></b></div>
  <div class="stat"><span>净收入</span><b class="num">¥<?= e(number_format($stats['net_income'], 2)) ?></b></div>
</div>
<div class="panel">
  <strong>充值记录（<?= count($stats['recharges']) ?>）</strong>
  <table style="margin-top:8px"><thead><tr><th>日期</th><th>学员</th><th>课程</th><th>课时</th><th>金额</th><th>操作人</th></tr></thead><tbody>
  <?php foreach ($stats['recharges'] as $r): ?>
    <tr><td><?= e($r['created_at']) ?></td><td><?= e($r['student_name']) ?></td><td><?= e($r['course_name']) ?></td>
      <td class="num"><?= e($r['hours']) ?></td><td class="num"><?= e($r['amount']) ?></td><td><?= e($r['operator_name'] ?? '') ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<div class="panel">
  <strong>退费记录（<?= count($stats['refunds']) ?>）</strong>
  <table style="margin-top:8px"><thead><tr><th>日期</th><th>学员</th><th>课程</th><th>金额</th></tr></thead><tbody>
  <?php foreach ($stats['refunds'] as $r): ?>
    <tr><td><?= e($r['created_at']) ?></td><td><?= e($r['student_name']) ?></td><td><?= e($r['course_name']) ?></td><td class="num"><?= e($r['amount']) ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<div class="panel">
  <strong>推荐佣金支出（<?= count($stats['commissions']) ?>）</strong>
  <p class="muted">注：旧版统计口径仅含推荐佣金，推广人佣金未单独统计。</p>
  <table style="margin-top:8px"><thead><tr><th>日期</th><th>推荐人</th><th>类型</th><th>金额</th></tr></thead><tbody>
  <?php foreach ($stats['commissions'] as $c): ?>
    <tr><td><?= e($c['created_at']) ?></td><td><?= e($c['referrer_name']) ?></td><td><?= e($c['type_name']) ?></td><td class="num"><?= e($c['amount']) ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<?php admin_layout_footer(); ?>
