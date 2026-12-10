<?php
/** 收支统计（旧 pages/income_stats.php）：净收入 = 实收 − 佣金 − 退费 */
/** @var array $stats */
/** @var array|null $flash */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 css/income_stats.css token 化等价实现
   （页内 scoped）；筛选卡/绿色净收入 hero 卡/明细白卡形态回退，明细保持表格（信息密度增量）。 */
admin_layout_header('收入统计', '系统');
admin_layout_flash($flash);
$e = 'htmlspecialchars';
?>
<style>
/* 旧 css/income_stats.css token 化等价实现 */
.is-filter-card { background: var(--xk-surface); margin: 0 0 12px; border-radius: 10px; padding: 15px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; overflow: hidden; }
.is-filter-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; min-width: 0; width: 100%; }
.is-filter-item { display: flex; flex-direction: column; gap: 6px; min-width: 0; overflow: hidden; }
.is-filter-item.full { grid-column: 1 / -1; }
.is-filter-label { font-size: 12px; color: #64748b; }
.is-filter-label i { color: var(--xk-primary-hover); margin-right: 4px; }
.is-filter-input { width: 100%; min-width: 0; height: 40px; border: 1px solid var(--xk-border); border-radius: 8px; padding: 0 12px; font-size: 14px; outline: none; background: var(--xk-surface); box-sizing: border-box; color: var(--xk-text); }
.is-filter-input[type="date"] { line-height: 40px; padding-right: 8px; }
.is-filter-input:focus { border-color: var(--xk-primary-hover); box-shadow: 0 0 0 3px rgba(78, 115, 223, 0.12); }
.is-filter-actions { display: flex; gap: 10px; margin-top: 12px; }
.is-filter-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; background: var(--xk-success); color: #fff; border: none; padding: 10px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; }
.is-filter-btn:hover { background: var(--xk-success-deep); color: #fff; text-decoration: none; }
.is-filter-btn-secondary { display: inline-flex; align-items: center; justify-content: center; gap: 6px; background: #f8f9fa; color: #64748b; border: 1px solid #e3e6ea; padding: 10px 16px; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; }
@media (max-width: 420px) { .is-filter-row { grid-template-columns: 1fr; gap: 14px; } }
.is-stats-card { background: linear-gradient(135deg, var(--xk-success), var(--xk-success-deep)); margin: 0 0 12px; border-radius: 10px; padding: 20px; color: #fff; box-shadow: 0 3px 10px rgba(28, 200, 138, 0.3); text-align: center; }
.is-stats-value { font-size: 32px; font-weight: 700; margin-bottom: 8px; }
.is-stats-label { font-size: 13px; opacity: 0.9; }
.is-stats-row { display: flex; justify-content: space-around; padding-top: 14px; border-top: 1px solid rgba(255, 255, 255, 0.3); margin-top: 14px; flex-wrap: wrap; gap: 10px; }
.is-stat-item { text-align: center; }
.is-stat-value { font-size: 16px; font-weight: 700; margin-bottom: 4px; }
.is-stat-label { font-size: 11px; opacity: 0.9; }
.is-record-card { background: var(--xk-surface); margin: 0 0 12px; border-radius: 10px; padding: 15px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; }
.is-card-title { font-size: 15px; font-weight: 700; color: var(--xk-text); margin-bottom: 12px; }
</style>
<div class="is-filter-card">
  <form method="GET">
    <input type="hidden" name="_r" value="system/income">
    <div class="is-filter-row">
      <div class="is-filter-item">
        <label class="is-filter-label"><i class="fa-solid fa-calendar"></i>开始日期</label>
        <input type="date" name="start_date" value="<?= $e($stats['start']) ?>" class="is-filter-input">
      </div>
      <div class="is-filter-item">
        <label class="is-filter-label"><i class="fa-solid fa-calendar"></i>结束日期</label>
        <input type="date" name="end_date" value="<?= $e($stats['end']) ?>" class="is-filter-input">
      </div>
      <div class="is-filter-item full">
        <label class="is-filter-label"><i class="fa-solid fa-book"></i>课程</label>
        <select name="course_id" class="is-filter-input"><option value="0">全部课程</option>
          <?php foreach ($stats['courses'] as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$stats['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= $e($c['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="is-filter-actions">
      <button type="submit" class="is-filter-btn"><i class="fa-solid fa-search"></i> 统计</button>
      <a href="<?= $e(\App\Tenant\TenantResolver::url('system/income')) ?>" class="is-filter-btn-secondary"><i class="fa-solid fa-rotate-left"></i> 重置</a>
    </div>
  </form>
</div>
<div class="is-stats-card">
  <div class="is-stats-value">¥<?= $e(number_format($stats['net_income'], 2)) ?></div>
  <div class="is-stats-label">净收入 <?= $e($stats['start']) ?> 至 <?= $e($stats['end']) ?></div>
  <div class="is-stats-row">
    <div class="is-stat-item"><div class="is-stat-value"><?= count($stats['recharges']) ?>次</div><div class="is-stat-label">充值次数</div></div>
    <div class="is-stat-item"><div class="is-stat-value">¥<?= $e(number_format($stats['total_amount'], 2)) ?></div><div class="is-stat-label">实收总额</div></div>
    <div class="is-stat-item"><div class="is-stat-value">¥<?= $e(number_format($stats['total_refund'], 2)) ?></div><div class="is-stat-label">退费金额</div></div>
    <div class="is-stat-item"><div class="is-stat-value">¥<?= $e(number_format($stats['total_commission'], 2)) ?></div><div class="is-stat-label">推荐佣金</div></div>
  </div>
</div>
<div class="is-record-card">
  <div class="is-card-title">充值记录（<?= count($stats['recharges']) ?>）</div>
  <table><thead><tr><th>日期</th><th>学员</th><th>课程</th><th>课时</th><th>金额</th><th>操作人</th></tr></thead><tbody>
  <?php foreach ($stats['recharges'] as $r): ?>
    <tr><td><?= $e($r['created_at']) ?></td><td><?= $e($r['student_name']) ?></td><td><?= $e($r['course_name']) ?></td>
      <td class="num"><?= $e($r['hours']) ?></td><td class="num"><?= $e($r['amount']) ?></td><td><?= $e($r['operator_name'] ?? '') ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<div class="is-record-card">
  <div class="is-card-title">退费记录（<?= count($stats['refunds']) ?>）</div>
  <table><thead><tr><th>日期</th><th>学员</th><th>课程</th><th>金额</th></tr></thead><tbody>
  <?php foreach ($stats['refunds'] as $r): ?>
    <tr><td><?= $e($r['created_at']) ?></td><td><?= $e($r['student_name']) ?></td><td><?= $e($r['course_name']) ?></td><td class="num"><?= $e($r['amount']) ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<div class="is-record-card">
  <div class="is-card-title">推荐佣金支出（<?= count($stats['commissions']) ?>）</div>
  <p class="muted">注：旧版统计口径仅含推荐佣金，推广人佣金未单独统计。</p>
  <table><thead><tr><th>日期</th><th>推荐人</th><th>类型</th><th>金额</th></tr></thead><tbody>
  <?php foreach ($stats['commissions'] as $c): ?>
    <tr><td><?= $e($c['created_at']) ?></td><td><?= $e($c['referrer_name']) ?></td><td><?= $e($c['type_name']) ?></td><td class="num"><?= $e($c['amount']) ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<?php admin_layout_footer(); ?>
