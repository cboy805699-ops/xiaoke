<?php
/**
 * 老师课耗人效（运营报表 P1-5，2026-12-17）：
 *  - 账期可自定义起始日（如每月 6 日~次月 5 日），1=自然月；成本按账期月份归档；
 *  - 月度报表：老师 × 当月消课节数 / 课耗金额 / 成本 / 人效（金额÷成本）；
 *  - 成本按「老师×账期月份」手工登记汇总一笔（upsert），不做工资模块；
 *  - 口径与全站一致：课耗金额 = Σ(hours × courses.price)，消课 type=1 排除取消赠课/退费。
 *
 * @var array $report {month, rows[], totals{lessons,amount,cost,ratio}}
 * @var string $month
 * @var int $cycleDay 账期起始日 1~28
 * @var array $range [start, end]
 * @var array|null $flash
 */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('老师人效', '运营', '', false);
admin_layout_flash($flash);
$e = 'htmlspecialchars';
$money = static fn(float|int|string $v): string => '¥' . number_format((float)$v, 0, '.', '');
$fmt = static fn(float|int $v): string => number_format((float)$v, 0, '.', '');

$prevMonth = date('Y-m', strtotime($month . '-01 -1 month'));
$nextMonth = date('Y-m', strtotime($month . '-01 +1 month'));
// 账期起始日非 1 时「当前账期」可能落在上一个自然月
$isCur = $month === \Plugin\system\TeacherEfficiencyService::normalizeMonth('');
$u = static fn(string $p, array $q = []): string => \App\Tenant\TenantResolver::url($p, $q);
?>
<style>
.te-card { background: var(--xk-surface); border-radius: 10px; padding: 15px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; margin-bottom: 12px; }
.te-nav { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.te-btn { border: 1px solid var(--xk-border); background: var(--xk-surface); border-radius: 8px; padding: 6px 12px; font-size: 13px; color: var(--xk-text); text-decoration: none; cursor: pointer; }
.te-table { width: 100%; border-collapse: collapse; }
.te-table th, .te-table td { padding: 9px 10px; font-size: 13px; text-align: right; white-space: nowrap; }
.te-table th:first-child, .te-table td:first-child { text-align: left; }
.te-table thead th { color: var(--xk-text-2); font-weight: 600; border-bottom: 1px solid var(--xk-border); }
.te-table tbody tr { border-bottom: 1px solid #f1f5f9; }
.te-table tfoot td { font-weight: 700; border-top: 2px solid var(--xk-border); color: var(--xk-text); }
.te-ratio { font-weight: 700; }
.te-ratio.is-low { color: #dc2626; }
.te-ratio.is-good { color: #0e9f6e; }
.te-muted { color: #94a3b8; font-size: 12px; }
.te-input { border: 1px solid var(--xk-border); border-radius: 8px; padding: 6px 10px; font-size: 13px; }
.te-form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; align-items: end; }
.te-label { display: block; font-size: 12px; color: var(--xk-text-2); margin-bottom: 4px; }
</style>

<div class="te-card">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
    <div class="te-nav">
      <strong style="color:var(--xk-text)"><?= $e($month) ?> 老师人效（账期 <?= $e(substr($range[0], 0, 10)) ?> ~ <?= $e(substr($range[1], 0, 10)) ?>）</strong>
      <a class="te-btn" href="<?= $e($u('system/teacher-efficiency', ['month' => $prevMonth])) ?>">← 上月</a>
      <?php if (!$isCur): ?>
      <a class="te-btn" href="<?= $e($u('system/teacher-efficiency', ['month' => $nextMonth])) ?>">下月 →</a>
      <?php endif; ?>
      <a class="te-btn" href="<?= $e($u('system/teacher-efficiency')) ?>">本月</a>
    </div>
    <form method="get" action="<?= $e(\App\Tenant\TenantResolver::formAction()) ?>" class="te-nav">
      <?= \App\Tenant\TenantResolver::formFields('system/teacher-efficiency') ?>
      <input type="month" class="te-input" name="month" value="<?= $e($month) ?>" max="<?= $e(date('Y-m')) ?>">
      <button type="submit" class="te-btn">查看</button>
    </form>
  </div>
  <div style="font-size:12px;color:#64748b;margin-top:8px;">
    人效 = 本账期课耗金额 ÷ 本账期成本（工资/课时费等汇总一笔）；成本未登记显示「—」。
    课耗金额 = Σ(消课节数 × 课程价目价)，与消课排行同口径。
  </div>
  <!-- POST 表单 action 必须带 _r（路由只认 $_GET['_r']，POST body 中的隐藏 _r 不会被 Router 读取） -->
  <form method="post" action="<?= $e($u('system/teacher-efficiency')) ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:10px;">
    <?= \App\Core\Csrf::field() ?>
    <?= \App\Tenant\TenantResolver::formFields('system/teacher-efficiency') ?>
    <input type="hidden" name="action" value="save_cycle_day">
    <input type="hidden" name="month" value="<?= $e($month) ?>">
    <label class="te-label" style="margin:0;">账期起始日：每月
      <input type="number" class="te-input" name="cycle_day" min="1" max="28" value="<?= (int)$cycleDay ?>" style="width:60px;">
      号
    </label>
    <button type="submit" class="te-btn">保存账期</button>
    <span class="te-muted">1 = 自然月；6 = 每月 6 日至次月 5 日（支持 1~28，避开大小月歧义）。改起始日后已登记成本仍按账期月份归属，不丢失。</span>
  </form>
</div>

<?php /* 阶段4 分校区对比（2026-12-17）：仅总校长且多校区时渲染，分校页面源码无此区块 */ ?>
<?php if (\Plugin\system\CampusScope::mayViewAll() && count($report['campus_totals'] ?? []) > 1): ?>
<div class="te-card">
  <div class="is-card-title" style="margin-bottom:10px;">分校区对比（<?= $e($month) ?> 账期）</div>
  <table class="te-table">
    <thead><tr><th>校区</th><th>老师数</th><th>消课节数</th><th>课耗金额</th><th>成本合计</th><th>人效</th></tr></thead>
    <tbody>
    <?php foreach ($report['campus_totals'] as $ct): ?>
      <tr>
        <td><?= $e($ct['name']) ?><?= (int)$ct['campus_id'] === (int)\Plugin\system\CampusScope::writeCampus() ? ' <span class="te-muted">（总校）</span>' : '' ?></td>
        <td><?= (int)$ct['teachers'] ?></td>
        <td><?= $e($fmt($ct['lessons'])) ?></td>
        <td><?= $e($money($ct['amount'])) ?></td>
        <td><?= $e($money($ct['cost'])) ?></td>
        <td><?php if ((float)$ct['cost'] > 0): ?><?= $e((string)round((float)$ct['amount'] / (float)$ct['cost'], 2)) ?><?php else: ?><span class="te-muted">—</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="te-card">
  <div class="is-card-title" style="margin-bottom:10px;">分老师明细（按课耗金额降序）</div>
  <?php if ($report['rows'] === []): ?>
  <div class="te-muted">暂无启用老师</div>
  <?php else: ?>
  <table class="te-table">
    <thead><tr><th>老师</th><th>消课节数</th><th>课耗金额</th><th>当月成本</th><th>人效</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($report['rows'] as $r): ?>
      <?php if ((float)$r['lessons'] == 0.0 && (float)$r['cost'] == 0.0) { continue; } ?>
      <tr>
        <td><?= $e($r['teacher_name']) ?></td>
        <td><?= $e($fmt($r['lessons'])) ?></td>
        <td><?= $e($money($r['amount'])) ?></td>
        <td><?php if ((float)$r['cost'] > 0): ?><?= $e($money($r['cost'])) ?><?php else: ?><span class="te-muted">未登记</span><?php endif; ?></td>
        <td><?php
            if ($r['ratio'] === null) {
                echo '<span class="te-muted">—</span>';
            } else {
                $cls = (float)$r['ratio'] < 1 ? 'is-low' : ((float)$r['ratio'] >= 2 ? 'is-good' : '');
                echo '<span class="te-ratio ' . $cls . '">' . $e((string)$r['ratio']) . '</span>';
            }
        ?></td>
        <td><?php if ((float)$r['cost'] > 0): ?>
        <form method="post" action="<?= $e($u('system/teacher-efficiency')) ?>" style="display:inline;"
              onsubmit="return confirm('撤销 <?= $e($r['teacher_name']) ?> 在 <?= $e($month) ?> 账期的成本登记？撤销后人效按未登记口径显示。')">
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="action" value="delete_cost">
            <input type="hidden" name="teacher_id" value="<?= (int)$r['teacher_id'] ?>">
            <input type="hidden" name="month" value="<?= $e($month) ?>">
            <button type="submit" class="te-btn" style="padding:2px 8px;font-size:12px;color:#dc2626;border-color:#fecaca;">撤销</button>
        </form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <td>合计</td>
        <td><?= $e($fmt($report['totals']['lessons'])) ?></td>
        <td><?= $e($money($report['totals']['amount'])) ?></td>
        <td><?= $e($money($report['totals']['cost'])) ?></td>
        <td><?php if ($report['totals']['ratio'] === null): ?><span class="te-muted">—</span><?php else: ?><?= $e((string)$report['totals']['ratio']) ?><?php endif; ?></td>
        <td></td>
      </tr>
    </tfoot>
  </table>
  <?php endif; ?>
</div>

<div class="te-card">
  <div class="is-card-title" style="margin-bottom:10px;">登记该账期成本</div>
  <form method="post" action="<?= $e($u('system/teacher-efficiency')) ?>">
    <?= \App\Core\Csrf::field() ?>
    <?= \App\Tenant\TenantResolver::formFields('system/teacher-efficiency') ?>
    <input type="hidden" name="action" value="save_cost">
    <div class="te-form-grid">
      <div>
        <label class="te-label">老师</label>
        <select class="te-input" name="teacher_id" required style="width:100%;">
          <?php foreach ($report['rows'] as $r): ?>
          <option value="<?= (int)$r['teacher_id'] ?>"><?= $e($r['teacher_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="te-label">账期月份</label>
        <input type="month" class="te-input" name="month" value="<?= $e($month) ?>" max="<?= $e(date('Y-m')) ?>" style="width:100%;">
      </div>
      <div>
        <label class="te-label">成本（元）</label>
        <input type="number" class="te-input" name="cost" min="0" step="1" placeholder="如 8000" style="width:100%;" required>
      </div>
      <div>
        <label class="te-label">备注（可选）</label>
        <input type="text" class="te-input" name="note" maxlength="255" placeholder="如 12月工资+课时费" style="width:100%;">
      </div>
      <div>
        <button type="submit" class="te-btn" style="background:var(--xk-primary,#0f766e);border-color:var(--xk-primary,#0f766e);color:#fff;">保存</button>
      </div>
    </div>
    <div style="font-size:12px;color:#64748b;margin-top:8px;">登记错了这样回退：① 同一老师同一月份重新登记即覆盖原值；② 成本填 0 保存即清空；③ 在上方明细里点「撤销」直接删除该笔登记（恢复为未登记）。</div>
  </form>
</div>
<?php admin_layout_footer(); ?>
