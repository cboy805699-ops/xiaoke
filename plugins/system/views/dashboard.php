<?php
/** 经营概览（运营报表 P0-1，2026-12-16）：当日简报 + 环比 + 近7日走势一屏 */
/** @var array $brief {cur,prev,trend} */
/** @var array $week 近7日 daily 序列 */
/** @var string $date */
/** @var array|null $flash */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('经营概览', '运营', '', false);
admin_layout_flash($flash);
$e = 'htmlspecialchars';
use Plugin\system\OpsReportService as O;

$cur = $brief['cur'];
$trend = $brief['trend'];
$fmt = static fn(float|int $v): string => number_format((float)$v, 0, '.', '');
/** 环比小徽标：↑绿 ↓红（中国口径：涨红跌绿用于股价，经营数据升=好为绿） */
$trendBadge = static function (string $k) use ($trend, $e, $fmt): string {
    if (!isset($trend[$k])) {
        return '';
    }
    $t = $trend[$k];
    if ($t['diff'] == 0) {
        return '<span class="ob-trend ob-flat">— 持平</span>';
    }
    $up = $t['diff'] > 0;
    $cls = $up ? 'ob-up' : 'ob-down';
    $arrow = $up ? '▲' : '▼';
    $pct = $t['pct'] !== null ? ' ' . abs((float)$t['pct']) . '%' : '';
    return '<span class="ob-trend ' . $cls . '">' . $arrow . $e((string)$fmt(abs($t['diff']))) . $e($pct) . ' vs 昨日</span>';
};
$money = static fn(float|int|string $v): string => '¥' . number_format((float)$v, 0, '.', '');
?>
<style>
.ob-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 10px; margin-bottom: 12px; }
.ob-card { background: var(--xk-surface); border-radius: 10px; padding: 14px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; }
.ob-card.hero { grid-column: span 2; background: linear-gradient(135deg, var(--xk-primary), var(--xk-primary-hover)); color: #fff; border: none; }
.ob-label { font-size: 12px; color: var(--xk-text-2); margin-bottom: 6px; }
.ob-value { font-size: 26px; font-weight: 800; color: var(--xk-text); font-variant-numeric: tabular-nums; line-height: 1.15; }
.ob-card.hero .ob-value, .ob-card.hero .ob-label { color: #fff; }
.ob-sub { font-size: 11px; opacity: .85; margin-top: 2px; }
.ob-trend { display: inline-block; margin-top: 6px; font-size: 11px; font-weight: 600; }
.ob-up { color: #0e9f6e; } .ob-down { color: #e02424; } .ob-flat { color: #94a3b8; }
.ob-week { width: 100%; border-collapse: collapse; }
.ob-week th, .ob-week td { padding: 8px 10px; font-size: 13px; text-align: right; white-space: nowrap; }
.ob-week th:first-child, .ob-week td:first-child { text-align: left; }
.ob-week thead th { color: var(--xk-text-2); font-weight: 600; border-bottom: 1px solid var(--xk-border); }
.ob-week tbody tr { border-bottom: 1px solid #f1f5f9; }
.ob-date { color: var(--xk-text-2); }
.is-day-card { background: var(--xk-surface); border-radius: 10px; padding: 15px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; margin-bottom: 12px; }
.ob-date-nav { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.ob-date-nav input[type=date] { border: 1px solid var(--xk-border); border-radius: 8px; padding: 6px 10px; font-size: 13px; }
.ob-btn { border: 1px solid var(--xk-border); background: var(--xk-surface); border-radius: 8px; padding: 6px 12px; font-size: 13px; color: var(--xk-text); text-decoration: none; cursor: pointer; }
</style>

<div class="is-day-card">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
    <div class="ob-date-nav">
      <strong style="color:var(--xk-text)"><?= $e($date) ?> 经营简报</strong>
      <a class="ob-btn" href="<?= $e(\App\Tenant\TenantResolver::url('system/dashboard', ['date' => date('Y-m-d', strtotime("$date -1 day"))])) ?>">← 前一日</a>
      <?php if ($date < date('Y-m-d')): ?>
      <a class="ob-btn" href="<?= $e(\App\Tenant\TenantResolver::url('system/dashboard', ['date' => date('Y-m-d', strtotime("$date +1 day"))])) ?>">后一日 →</a>
      <?php endif; ?>
      <a class="ob-btn" href="<?= $e(\App\Tenant\TenantResolver::url('system/dashboard')) ?>">今天</a>
    </div>
    <form method="get" action="<?= $e(\App\Tenant\TenantResolver::formAction()) ?>" class="ob-date-nav">
      <?= \App\Tenant\TenantResolver::formFields('system/dashboard') ?>
      <input type="date" name="date" value="<?= $e($date) ?>" max="<?= $e(date('Y-m-d')) ?>">
      <button type="submit" class="ob-btn">查看</button>
    </form>
  </div>
</div>

<div class="ob-grid">
  <div class="ob-card hero">
    <div class="ob-label">净现金流（实收 − 退款 − 佣金）</div>
    <div class="ob-value"><?= $e($money($cur['net_cash'])) ?></div>
    <div class="ob-sub"><?= $e($money($cur['recharge'])) ?> − <?= $e($money($cur['refund'])) ?> − <?= $e($money($cur['commission'])) ?></div>
    <?= $trendBadge('net_cash') ?>
  </div>
  <div class="ob-card">
    <div class="ob-label">实收（含教材费 <?= $e($money($cur['material_fee'])) ?>）</div>
    <div class="ob-value"><?= $e($money($cur['recharge'])) ?></div>
    <?= $trendBadge('recharge') ?>
  </div>
  <div class="ob-card">
    <div class="ob-label">消课节数（<?= (int)$cur['lesson_count'] ?> 笔）</div>
    <div class="ob-value"><?= $e($fmt($cur['lessons'])) ?></div>
    <?= $trendBadge('lessons') ?>
  </div>
  <div class="ob-card">
    <div class="ob-label">新增学生</div>
    <div class="ob-value"><?= (int)$cur['new_students'] ?></div>
    <?= $trendBadge('new_students') ?>
  </div>
  <div class="ob-card">
    <div class="ob-label">新增报课</div>
    <div class="ob-value"><?= (int)$cur['new_enroll'] ?></div>
    <?= $trendBadge('new_enroll') ?>
  </div>
  <div class="ob-card">
    <div class="ob-label">续费笔数（老生充值）</div>
    <div class="ob-value"><?= (int)$cur['renew_count'] ?></div>
    <?= $trendBadge('renew_count') ?>
  </div>
  <div class="ob-card">
    <div class="ob-label">退款</div>
    <div class="ob-value"><?= $e($money($cur['refund'])) ?></div>
    <?= $trendBadge('refund') ?>
  </div>
</div>

<div class="is-day-card">
  <div class="is-card-title" style="margin-bottom:10px;">近 7 日走势</div>
  <table class="ob-week">
    <thead><tr><th>日期</th><th>净现金流</th><th>实收</th><th>消课节数</th><th>新增学生</th><th>新增报课</th><th>续费</th></tr></thead>
    <tbody>
    <?php foreach ($week as $d): ?>
      <tr<?= $d['date'] === $date ? ' style="background:#f0f5ff"' : '' ?>>
        <td class="ob-date"><?= $e($d['date']) ?><?= $d['date'] === date('Y-m-d') ? '（今天）' : '' ?></td>
        <td><?= $e($money($d['net_cash'])) ?></td>
        <td><?= $e($money($d['recharge'])) ?></td>
        <td><?= $e($fmt($d['lessons'])) ?></td>
        <td><?= (int)$d['new_students'] ?></td>
        <td><?= (int)$d['new_enroll'] ?></td>
        <td><?= (int)$d['renew_count'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="is-day-card">
  <div class="is-card-title" style="margin-bottom:10px;">学员活跃分层（运营报表 P1，2026-12-17）</div>
  <div style="font-size:12px;color:#64748b;margin-bottom:10px;">
    在读学员 <strong style="color:var(--xk-text)"><?= (int)$churn['total'] ?></strong> 人
    <?php if ($churn['never'] > 0): ?>· 从未上课 <strong style="color:#dc2626"><?= (int)$churn['never'] ?></strong> 人<?php endif; ?>
    · 点击分层名称查看对应名单
  </div>
  <?php
  $maxLayer = 1;
  foreach ($churn['layers'] as $l) {
      $maxLayer = max($maxLayer, (int)$l['count']);
  }
  $layerColor = ['active' => '#10b981', 'soft' => '#f59e0b', 'sleep' => '#f97316', 'risk' => '#ef4444', 'lost' => '#94a3b8'];
  ?>
  <?php foreach ($churn['layers'] as $l): ?>
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
    <div style="width:150px;flex-shrink:0;font-size:12px;color:#334155;">
      <?php if ($l['idle_days'] !== null): ?>
      <a href="<?= $e(\App\Tenant\TenantResolver::url('student/idle', ['days' => $l['idle_days']])) ?>" style="color:#1e6bff;text-decoration:none;"><?= $e($l['label']) ?>（<?= $e($l['range']) ?>）</a>
      <?php else: ?>
      <span><?= $e($l['label']) ?>（<?= $e($l['range']) ?>）</span>
      <?php endif; ?>
    </div>
    <div style="flex:1;background:#f1f5f9;border-radius:999px;height:14px;overflow:hidden;">
      <div style="height:100%;width:<?= max(2, (int)round((int)$l['count'] / $maxLayer * 100)) ?>%;background:<?= $layerColor[$l['key']] ?>;border-radius:999px;"></div>
    </div>
    <div style="width:52px;text-align:right;font-size:13px;font-weight:700;color:var(--xk-text);"><?= (int)$l['count'] ?> 人</div>
  </div>
  <?php endforeach; ?>
</div>
<?php admin_layout_footer(); ?>
