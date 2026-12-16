<?php
/** 续费预警（运营报表 P0-2，2026-12-16）：低余额 / 快耗尽双口径名单 */
/** @var array $rows */
/** @var int $balanceThreshold */
/** @var int $weeksThreshold */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('续费预警', '运营', '', false);
$e = 'htmlspecialchars';
$url = static fn(array $p = []): string => \App\Tenant\TenantResolver::url('student/renew-alert', $p);
?>
<style>
.ra-bar { background: var(--xk-surface); border-radius: 10px; padding: 14px 15px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
.ra-thRESH { font-size: 13px; color: var(--xk-text-2); }
.ra-thRESH b { color: var(--xk-text); }
.ra-tabs { display: flex; gap: 6px; }
.ra-tab { border: 1px solid var(--xk-border); border-radius: 8px; padding: 5px 12px; font-size: 12px; color: var(--xk-text-2); text-decoration: none; }
.ra-tab.is-on { background: var(--xk-primary); border-color: var(--xk-primary); color: #fff; }
.ra-table { width: 100%; border-collapse: collapse; background: var(--xk-surface); border-radius: 10px; overflow: hidden; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; }
.ra-table th, .ra-table td { padding: 10px 12px; border-bottom: 1px solid var(--xk-border); text-align: left; font-size: 13px; }
.ra-table th { color: var(--xk-text-2); font-weight: 600; white-space: nowrap; }
.ra-num { text-align: right; font-variant-numeric: tabular-nums; }
.ra-tag { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; }
.ra-tag.danger { background: #fee2e2; color: #b91c1c; }
.ra-tag.warn { background: #fef3c7; color: #92400e; }
.ra-tag.muted { background: #f1f5f9; color: #64748b; }
.ra-empty { text-align: center; color: #94a3b8; padding: 40px 0; font-size: 14px; }
</style>

<div class="ra-bar">
  <div class="ra-thRESH">
    预警口径：课程余额 ≤ <b><?= (int)$balanceThreshold ?></b> 次，或按近 4 周周均消课预计 <b><?= (int)$weeksThreshold ?></b> 周内耗尽
  </div>
  <div class="ra-tabs">
    <a class="ra-tab is-on" href="<?= $e($url()) ?>">默认（5 次 / 2 周）</a>
    <a class="ra-tab" href="<?= $e($url(['balance' => 8, 'weeks' => 4])) ?>">宽松（8 次 / 4 周）</a>
    <a class="ra-tab" href="<?= $e($url(['balance' => 3, 'weeks' => 1])) ?>">收紧（3 次 / 1 周）</a>
  </div>
</div>

<?php if ($rows === []): ?>
<div class="ra-bar"><div class="ra-empty">当前口径下没有需要续费跟进的学员，保持得很好 ✓</div></div>
<?php else: ?>
<table class="ra-table">
  <thead><tr>
    <th>学员</th><th>手机号</th><th>课程</th>
    <th class="ra-num">余额（次）</th><th class="ra-num">周均消课</th><th class="ra-num">预计耗尽</th><th>状态</th><th style="text-align:right">操作</th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td style="font-weight:600;color:var(--xk-text)"><?= $e($r['student_name']) ?></td>
      <td style="color:var(--xk-text-2)"><?= $e($r['phone']) ?: '—' ?></td>
      <td style="color:var(--xk-text-2)"><?= $e($r['course_name']) ?></td>
      <td class="ra-num"><?= (float)$r['balance'] <= 0 ? '0' : $e((string)$r['balance']) ?></td>
      <td class="ra-num"><?= $r['weekly_avg'] > 0 ? $e((string)$r['weekly_avg']) : '—' ?></td>
      <td class="ra-num"><?= $r['est_date'] !== '' ? $e($r['est_date']) : '—' ?></td>
      <td>
        <?php if ($r['depleted']): ?>
          <span class="ra-tag danger">已耗尽</span>
        <?php elseif (str_contains($r['reason'], '·')): ?>
          <span class="ra-tag danger"><?= $e($r['reason']) ?></span>
        <?php elseif ($r['reason'] === '快耗尽'): ?>
          <span class="ra-tag warn">快耗尽</span>
        <?php else: ?>
          <span class="ra-tag muted">低余额</span>
        <?php endif; ?>
      </td>
      <td style="text-align:right">
        <a href="<?= $e(\App\Tenant\TenantResolver::url('student/detail/' . (int)$r['student_id'])) ?>"
           style="color:var(--xk-primary);text-decoration:none;font-size:13px;white-space:nowrap">跟进<i class="fa-solid fa-chevron-right" style="font-size:10px;margin-left:4px"></i></a>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php admin_layout_footer(); ?>
