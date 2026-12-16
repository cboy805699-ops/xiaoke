<?php
/**
 * 招生漏斗（运营报表 P1-6，2026-12-17）：
 *  - 三段漏斗：登记（学员）→ 报课（有 student_courses）→ 消课（有效 type=1 记录）；
 *  - 来源字典维护（新增/改名/删除，删除有学员引用保护）；
 *  - 学员来源在学员新增/编辑表单维护；月份切换按学员 created_at 落月，支持累计。
 *
 * @var array $funnel {month, rows[], totals{leads,enrolled,attended,enroll_rate,attend_rate}}
 * @var string $month '__all__'=累计
 * @var array $sources 启用来源 [{id,name}]
 * @var array|null $flash
 */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('招生漏斗', '运营', '', false);
admin_layout_flash($flash);
$e = 'htmlspecialchars';
$u = static fn(string $p, array $q = []): string => \App\Tenant\TenantResolver::url($p, $q);
$editId = (int)($_GET['edit_id'] ?? 0);
$editName = '';
foreach ($sources as $s) {
    if ((int)$s['id'] === $editId) {
        $editName = (string)$s['name'];
        break;
    }
}
// 最近 6 个月选项（含当月）
$monthOptions = [];
for ($i = 0; $i < 6; $i++) {
    $monthOptions[] = date('Y-m', strtotime(date('Y-m-01') . " -{$i} month"));
}
$allSelected = $month === '__all__';
?>
<style>
.lf-card { background: var(--xk-surface); border-radius: 10px; padding: 15px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; margin-bottom: 12px; }
.lf-nav { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.lf-btn { border: 1px solid var(--xk-border); background: var(--xk-surface); border-radius: 8px; padding: 6px 12px; font-size: 13px; color: var(--xk-text); text-decoration: none; cursor: pointer; }
.lf-input { border: 1px solid var(--xk-border); border-radius: 8px; padding: 6px 10px; font-size: 13px; }
.lf-table { width: 100%; border-collapse: collapse; }
.lf-table th, .lf-table td { padding: 9px 10px; font-size: 13px; text-align: right; white-space: nowrap; }
.lf-table th:first-child, .lf-table td:first-child { text-align: left; }
.lf-table thead th { color: var(--xk-text-2); font-weight: 600; border-bottom: 1px solid var(--xk-border); }
.lf-table tbody tr { border-bottom: 1px solid #f1f5f9; }
.lf-table tfoot td { font-weight: 700; border-top: 2px solid var(--xk-border); color: var(--xk-text); }
.lf-bar-wrap { min-width: 220px; }
.lf-bar { height: 12px; border-radius: 999px; background: linear-gradient(90deg, var(--xk-primary,#0f766e), #2dd4bf); min-width: 2px; }
.lf-stage { display: inline-block; width: 20px; height: 20px; line-height: 20px; text-align: center; border-radius: 50%; background: var(--xk-primary,#0f766e); color: #fff; font-size: 11px; font-weight: 700; margin-right: 6px; }
.lf-muted { color: #94a3b8; font-size: 12px; }
.lf-src-row { display: flex; align-items: center; gap: 8px; padding: 7px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px; }
.lf-src-row:last-child { border-bottom: none; }
.lf-link { color: #1e6bff; text-decoration: none; font-size: 12px; }
.lf-danger { color: #dc2626; text-decoration: none; font-size: 12px; background: none; border: none; cursor: pointer; }
</style>

<div class="lf-card">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
    <strong style="color:var(--xk-text)"><?= $allSelected ? '累计（全部历史）' : $e($month) ?> 招生漏斗</strong>
    <div class="lf-nav">
      <?php foreach ($monthOptions as $mo): ?>
      <a class="lf-btn<?= !$allSelected && $mo === $month ? '" style="background:#eef7f6;border-color:var(--xk-primary,#0f766e);color:var(--xk-primary,#0f766e)' : '' ?>" href="<?= $e($u('system/lead-funnel', ['month' => $mo])) ?>"><?= $e($mo) ?></a>
      <?php endforeach; ?>
      <a class="lf-btn<?= $allSelected ? '" style="background:#eef7f6;border-color:var(--xk-primary,#0f766e);color:var(--xk-primary,#0f766e)' : '' ?>" href="<?= $e($u('system/lead-funnel', ['month' => '__all__'])) ?>">累计</a>
    </div>
  </div>
  <div style="font-size:12px;color:#64748b;margin-top:8px;">
    三段口径：登记 = 该来源学员数；报课 = 其中已购课（有报名记录）；消课 = 其中已上课（有效消课记录）。
    转化率按登记数分母计算。
  </div>
</div>

<div class="lf-card">
  <div class="is-card-title" style="margin-bottom:10px;">漏斗明细</div>
  <?php if ($funnel['rows'] === []): ?>
  <div class="lf-muted">该范围内暂无学员</div>
  <?php else: ?>
  <table class="lf-table">
    <thead><tr><th>来源</th><th>① 登记</th><th>② 报课</th><th>③ 消课</th><th class="lf-bar-wrap">报课转化</th><th class="lf-bar-wrap">消课转化</th></tr></thead>
    <tbody>
    <?php foreach ($funnel['rows'] as $r): ?>
      <?php $maxStage = max(1, (int)$r['leads']); ?>
      <tr>
        <td><?= $e($r['name']) ?></td>
        <td><strong><?= (int)$r['leads'] ?></strong></td>
        <td><?= (int)$r['enrolled'] ?></td>
        <td><?= (int)$r['attended'] ?></td>
        <td class="lf-bar-wrap">
          <div class="lf-bar" style="width:<?= (int)round((int)$r['enrolled'] / $maxStage * 100) ?>%;"></div>
          <span class="lf-muted"><?= $r['enroll_rate'] === null ? '—' : $e((string)$r['enroll_rate']) . '%' ?></span>
        </td>
        <td class="lf-bar-wrap">
          <div class="lf-bar" style="width:<?= (int)round((int)$r['attended'] / $maxStage * 100) ?>%;opacity:.65;"></div>
          <span class="lf-muted"><?= $r['attend_rate'] === null ? '—' : $e((string)$r['attend_rate']) . '%' ?></span>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <td>合计</td>
        <td><?= (int)$funnel['totals']['leads'] ?></td>
        <td><?= (int)$funnel['totals']['enrolled'] ?></td>
        <td><?= (int)$funnel['totals']['attended'] ?></td>
        <td class="lf-muted"><?= $funnel['totals']['enroll_rate'] === null ? '—' : $e((string)$funnel['totals']['enroll_rate']) . '%' ?></td>
        <td class="lf-muted"><?= $funnel['totals']['attend_rate'] === null ? '—' : $e((string)$funnel['totals']['attend_rate']) . '%' ?></td>
      </tr>
    </tfoot>
  </table>
  <?php endif; ?>
</div>

<div class="lf-card">
  <div class="is-card-title" style="margin-bottom:10px;">招生来源管理</div>
  <!-- POST 表单 action 必须带 _r（路由只认 $_GET['_r']，POST body 中的隐藏 _r 不会被 Router 读取） -->
  <form method="post" action="<?= $e($u('system/lead-funnel')) ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:6px;">
    <?= \App\Core\Csrf::field() ?>
    <?= \App\Tenant\TenantResolver::formFields('system/lead-funnel') ?>
    <input type="hidden" name="action" value="save_source">
    <input type="hidden" name="month" value="<?= $e($month) ?>">
    <input type="hidden" name="id" value="<?= $editId ?>">
    <input type="text" class="lf-input" name="name" maxlength="20" placeholder="来源名称（如 老带新）" value="<?= $e($editName) ?>" required style="min-width:200px;">
    <button type="submit" class="lf-btn" style="background:var(--xk-primary,#0f766e);border-color:var(--xk-primary,#0f766e);color:#fff;"><?= $editId > 0 ? '保存改名' : '新增来源' ?></button>
    <?php if ($editId > 0): ?>
    <a class="lf-btn" href="<?= $e($u('system/lead-funnel', ['month' => $month])) ?>">取消</a>
    <?php endif; ?>
  </form>
  <?php foreach ($sources as $s): ?>
  <div class="lf-src-row">
    <span style="flex:1;"><?= $e((string)$s['name']) ?></span>
    <a class="lf-link" href="<?= $e($u('system/lead-funnel', ['month' => $month, 'edit_id' => (int)$s['id']])) ?>">改名</a>
    <form method="post" action="<?= $e($u('system/lead-funnel')) ?>" style="display:inline;" onsubmit="return confirm('确认删除该来源？');">
      <?= \App\Core\Csrf::field() ?>
      <?= \App\Tenant\TenantResolver::formFields('system/lead-funnel') ?>
      <input type="hidden" name="action" value="delete_source">
      <input type="hidden" name="month" value="<?= $e($month) ?>">
      <input type="hidden" name="delete_id" value="<?= (int)$s['id'] ?>">
      <button type="submit" class="lf-danger">删除</button>
    </form>
  </div>
  <?php endforeach; ?>
  <div style="font-size:12px;color:#64748b;margin-top:8px;">来源被学员引用时不可删除，请先把学员改挂其他来源。学员来源在「学生编辑」表单维护。</div>
</div>
<?php admin_layout_footer(); ?>
