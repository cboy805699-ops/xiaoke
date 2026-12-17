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
use \Plugin\course\CourseRecordService as R;
/* 金额整数显示（2026-12-16 用户要求）：千分位保留，不带小数 */
$money = static function ($v): string { return number_format((float)$v, 0, '.', ''); };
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
.is-chart-wrap { position: relative; width: 100%; max-width: 900px; margin: 0 auto; }
.is-canvas { width: 100%; height: 300px; }
@media (max-width: 480px) { .is-chart-wrap { max-width: 100%; } .is-canvas { height: 240px; } }
/* 图卡头部：标题 + 图型/风格切换 */
.is-chart-hd { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
.is-chart-tools { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
.is-type-tabs { display: inline-flex; background: #f2f4f8; border-radius: 999px; padding: 3px; gap: 2px; }
.is-type-tab { border: none; background: transparent; padding: 4px 13px; border-radius: 999px; font-size: 12px; font-weight: 600; color: #64748b; cursor: pointer; }
.is-type-tab.is-on { background: var(--xk-primary); color: #fff; box-shadow: 0 1px 4px rgba(78,115,223,.35); }
/* 风格切换器（xk-charts.js 渲染） */
.xkc-switcher { display: inline-flex; background: #f2f4f8; border-radius: 999px; padding: 3px; gap: 2px; }
.xkc-sw { display: inline-flex; align-items: center; gap: 5px; border: none; background: transparent; padding: 4px 11px; border-radius: 999px; font-size: 12px; font-weight: 600; color: #64748b; cursor: pointer; }
.xkc-sw-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.xkc-sw.is-on { background: #fff; color: var(--xk-text); box-shadow: 0 1px 4px rgba(0,0,0,.12); }
/* 深空风格整卡换肤 */
.is-chart-card.is-dark { background: linear-gradient(160deg,#171e2e 0%,#101624 100%); border-color: #232c42; }
.is-chart-card.is-dark .is-card-title { color: #e8edf7; }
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
<?php /* 阶段4 分校区对比（2026-12-17）：仅总校长视角渲染，分校页面源码无此区块 */ ?>
<?php if (\Plugin\system\CampusScope::mayViewAll() && count($breakdown['rows']) > 1): ?>
<div class="is-record-card" style="border-left:4px solid var(--xk-primary);">
  <div class="is-card-title"><i class="fa-solid fa-building-columns" style="color:var(--xk-primary);margin-right:6px;"></i>分校区对比（<?= $e($stats['start']) ?> ~ <?= $e($stats['end']) ?>）</div>
  <table>
    <thead><tr><th>校区</th><th class="num">新增报名</th><th class="num">实收</th><th class="num">退费</th><th class="num">课耗课时</th><th class="num">课耗金额</th><th class="num">消课人数</th></tr></thead>
    <tbody>
    <?php foreach ($breakdown['rows'] as $r): ?>
      <tr>
        <td><?= $e($r['name']) ?><?= (int)$r['campus_id'] === (int)$breakdown['head_id'] ? ' <span style="font-size:11px;color:#64748b;">（总校）</span>' : '' ?></td>
        <td class="num"><?= (int)$r['new_enroll'] ?></td>
        <td class="num">¥<?= $e(number_format((float)$r['recharge'], 0, '.', '')) ?></td>
        <td class="num">¥<?= $e(number_format((float)$r['refund'], 0, '.', '')) ?></td>
        <td class="num"><?= $e((string)number_format((float)$r['consume_hours'], 1, '.', '')) ?></td>
        <td class="num">¥<?= $e(number_format((float)$r['consume_amount'], 0, '.', '')) ?></td>
        <td class="num"><?= (int)$r['students'] ?></td>
      </tr>
    <?php endforeach; ?>
      <tr style="font-weight:700;">
        <td>合计</td>
        <td class="num"><?= (int)$breakdown['total']['new_enroll'] ?></td>
        <td class="num">¥<?= $e(number_format((float)$breakdown['total']['recharge'], 0, '.', '')) ?></td>
        <td class="num">¥<?= $e(number_format((float)$breakdown['total']['refund'], 0, '.', '')) ?></td>
        <td class="num"><?= $e((string)number_format((float)$breakdown['total']['consume_hours'], 1, '.', '')) ?></td>
        <td class="num">¥<?= $e(number_format((float)$breakdown['total']['consume_amount'], 0, '.', '')) ?></td>
        <td class="num"><?= (int)$breakdown['total']['students'] ?></td>
      </tr>
    </tbody>
  </table>
</div>
<?php endif; ?>
<div class="is-record-card" id="isPrepaidCard" style="border-left:4px solid #f59e0b;">
  <div style="display:flex;justify-content:space-between;align-items:baseline;flex-wrap:wrap;gap:8px;">
    <div class="is-card-title" style="margin-bottom:0;"><i class="fa-solid fa-scale-balanced" style="color:#f59e0b;margin-right:6px;"></i>预收负债（已收未消，还不是你的钱）</div>
    <div style="font-size:12px;color:var(--xk-text-2)">本月课耗消耗负债 <b style="color:var(--xk-text)">¥<?= $e(number_format((float)$prepaid['month_consume'], 0, '.', '')) ?></b></div>
  </div>
  <div style="display:flex;gap:24px;flex-wrap:wrap;margin-top:10px;">
    <div><div style="font-size:12px;color:var(--xk-text-2)">负债金额（充值加权单价法）</div><div style="font-size:24px;font-weight:800;color:var(--xk-text)">¥<?= $e(number_format((float)$prepaid['total_amount'], 0, '.', '')) ?></div></div>
    <div><div style="font-size:12px;color:var(--xk-text-2)">剩余课时</div><div style="font-size:24px;font-weight:800;color:var(--xk-text)"><?= $e((string)number_format((float)$prepaid['total_hours'], 1, '.', '')) ?> 节</div></div>
  </div>
  <?php if (!empty($prepaid['items'])): ?>
  <table style="margin-top:10px;"><thead><tr><th>课程</th><th class="num">剩余课时</th><th class="num">加权单价</th><th class="num">负债金额</th></tr></thead><tbody>
    <?php foreach (array_slice($prepaid['items'], 0, 6) as $it): ?>
    <tr><td><?= $e($it['course_name']) ?></td>
      <td class="num"><?= $e((string)$it['remain_hours']) ?></td>
      <td class="num"><?= $e((string)$it['unit_price']) ?></td>
      <td class="num">¥<?= $e(number_format((float)$it['liability'], 0, '.', '')) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
  <?php if (count($prepaid['items']) > 6): ?><p class="muted" style="font-size:12px;margin-top:6px;">仅展示负债前 6 门课程</p><?php endif; ?>
  <?php endif; ?>
</div>
<div class="is-stats-card">
  <div class="is-stats-value">¥<?= $e($money($stats['net_income'])) ?></div>
  <?php if (!empty($stats['migration_cutoff']) && (float)($stats['migration_amount'] ?? 0) > 0): ?>
  <div class="is-stat-label" style="color:#d97706">已排除历史迁移充值 ¥<?= $e($money($stats['migration_amount'])) ?>（截止 <?= $e((string)$stats['migration_cutoff']) ?>）</div>
  <?php endif; ?>
  <div class="is-stats-label">净收入 <?= $e($stats['start']) ?> 至 <?= $e($stats['end']) ?></div>
  <div class="is-stats-row">
    <div class="is-stat-item"><div class="is-stat-value"><?= count($stats['recharges']) ?>次</div><div class="is-stat-label">充值次数</div></div>
    <div class="is-stat-item"><div class="is-stat-value">¥<?= $e($money($stats['total_amount'])) ?></div><div class="is-stat-label">实收总额</div></div>
    <div class="is-stat-item"><div class="is-stat-value">¥<?= $e($money($stats['total_refund'])) ?></div><div class="is-stat-label">退费金额</div></div>
    <div class="is-stat-item"><div class="is-stat-value">¥<?= $e($money($stats['total_commission'])) ?></div><div class="is-stat-label">推荐佣金</div></div>
  </div>
</div>
<div class="is-record-card is-chart-card" id="isTrendCard">
  <div class="is-chart-hd">
    <div class="is-card-title" style="margin-bottom:0;"><i class="fa-solid fa-chart-column" style="color:var(--xk-primary-hover);margin-right:6px;"></i>收支趋势<?= (int)$stats['course_id'] > 0 ? ' · 按所选课程' : '' ?></div>
    <div class="is-chart-tools">
      <div class="is-type-tabs" id="isPeriodTabs">
        <button type="button" class="is-type-tab is-on" data-period="months">月度</button>
        <button type="button" class="is-type-tab" data-period="quarters">季度</button>
        <button type="button" class="is-type-tab" data-period="years">年度</button>
      </div>
      <div class="is-type-tabs" id="isTypeTabs">
        <button type="button" class="is-type-tab is-on" data-type="barline">柱线</button>
        <button type="button" class="is-type-tab" data-type="area">面积</button>
        <button type="button" class="is-type-tab" data-type="donut">占比</button>
      </div>
      <div id="isStyleSwitcher"></div>
    </div>
  </div>
  <div class="is-chart-wrap"><div id="isTrendChart" class="is-canvas"></div></div>
</div>
<div class="is-record-card">
  <div class="is-card-title">充值记录（<?= count($stats['recharges']) ?>）</div>
  <table><thead><tr><th>日期</th><th>学员</th><th>课程</th><th class="num">课时</th><th class="num">金额</th><th data-mhide>操作人</th></tr></thead><tbody>
  <?php foreach ($stats['recharges'] as $r): ?>
    <tr><td><?= $e($r['created_at']) ?></td><td><?= $e($r['student_name']) ?></td><td><?= $e($r['course_name']) ?></td>
      <td class="num"><?= $e(R::hours((float)$r['hours'])) ?></td><td class="num"><?= $e($money($r['amount'])) ?></td><td><?= $e($r['operator_name'] ?? '') ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<div class="is-record-card">
  <div class="is-card-title">退费记录（<?= count($stats['refunds']) ?>）</div>
  <table><thead><tr><th>日期</th><th>学员</th><th>课程</th><th class="num">金额</th></tr></thead><tbody>
  <?php foreach ($stats['refunds'] as $r): ?>
    <tr><td><?= $e($r['created_at']) ?></td><td><?= $e($r['student_name']) ?></td><td><?= $e($r['course_name']) ?></td><td class="num"><?= $e($money($r['amount'])) ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<div class="is-record-card">
  <div class="is-card-title">推荐佣金支出（<?= count($stats['commissions']) ?>）</div>
  <p class="muted">注：旧版统计口径仅含推荐佣金，推广人佣金未单独统计。</p>
  <table><thead><tr><th>日期</th><th>推荐人</th><th>类型</th><th class="num">金额</th></tr></thead><tbody>
  <?php foreach ($stats['commissions'] as $c): ?>
    <tr><td><?= $e($c['created_at']) ?></td><td><?= $e($c['referrer_name']) ?></td><td><?= $e($c['type_name']) ?></td><td class="num"><?= $e($money($c['amount'])) ?></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<script src="/assets/portal/js/vendor/echarts.min.js"></script>
<script src="/assets/portal/js/xk-charts.js"></script>
<script>
(function () {
    var trends = <?= json_encode($trends, JSON_UNESCAPED_UNICODE) ?>;
    if (typeof echarts === 'undefined' || !trends) return;
    var el = document.getElementById('isTrendChart');
    var card = document.getElementById('isTrendCard');
    var chart = echarts.init(el);
    var period = 'months';   // months | quarters | years
    var type = 'barline';    // barline | area | donut

    var moneyTip = { valueFormatter: function (v) { return v == null ? '—' : '¥' + Number(v).toLocaleString('zh-CN', { maximumFractionDigits: 0 }); } };

    // 三种周期统一成 {label, recharge, refund, commission, net} 序列
    function series() {
        var rows = trends[period] || [];
        return rows.map(function (r) {
            var label;
            if (period === 'months') label = r.ym.slice(2).replace('-', '.') + '月';
            else if (period === 'quarters') label = r.qk.slice(2);   // 26Q1
            else label = r.y;
            return { label: label, recharge: r.recharge, refund: r.refund, commission: r.commission, consume: r.consume, net: r.net };
        });
    }

    function render(styleName) {
        var t = XkCharts.tokens(styleName);
        if (card) card.classList.toggle('is-dark', !!t.dark);
        var rows = series();
        var labels = rows.map(function (r) { return r.label; });
        var opt;

        if (type === 'donut') {
            var donut = rows.filter(function (r) { return r.recharge > 0; })
                .map(function (r) { return { name: r.label, value: Math.round(r.recharge) }; });
            if (!donut.length) donut = [{ name: '暂无数据', value: 0 }];
            opt = {
                color: [t.primary, t.success, t.warn, t.danger, t.primaryEnd, t.successEnd, t.warnEnd, t.dangerEnd, '#9b8cff', '#63c7ff', '#f28cb1', '#8fd3a8'],
                tooltip: Object.assign({ trigger: 'item', confine: true }, moneyTip, {
                    formatter: function (p2) { return p2.name + '<br/>实收 <b>¥' + Number(p2.value).toLocaleString('zh-CN') + '</b>（' + p2.percent + '%）'; }
                }),
                legend: Object.assign({}, XkCharts.legend(t), { type: 'scroll', bottom: 0, top: 'auto' }),
                series: [{
                    type: 'pie', radius: ['46%', '72%'], center: ['50%', '44%'],
                    itemStyle: { borderRadius: 6, borderColor: t.dark ? '#141b2b' : '#fff', borderWidth: 2 },
                    label: { show: false }, emphasis: { scaleSize: 6 },
                    data: donut
                }],
                graphic: [{
                    type: 'text', left: 'center', top: '40%', style: {
                        text: ({ months: '近12月', quarters: '近8季', years: '历年' })[period] + '实收',
                        fill: t.muted, fontSize: 12, fontFamily: XkCharts.font()
                    }
                }]
            };
        } else if (type === 'area') {
            opt = {
                backgroundColor: 'transparent', textStyle: { color: t.text, fontFamily: XkCharts.font() },
                tooltip: Object.assign(XkCharts.tooltip(t, false), moneyTip, { axisPointer: { type: 'line' } }),
                legend: XkCharts.legend(t), grid: XkCharts.grid(),
                xAxis: XkCharts.axisX(t, labels),
                yAxis: XkCharts.axisY(t, true),
                series: [
                    { name: '实收', type: 'line', smooth: true, symbol: 'circle', symbolSize: 6, data: rows.map(function (r) { return r.recharge; }),
                      lineStyle: { width: 3, color: t.primary }, itemStyle: { color: t.primary },
                      areaStyle: { color: XkCharts.gradArea(t.primarySoft, 'rgba(120,140,220,0)') } },
                    { name: '净收入', type: 'line', smooth: true, symbol: 'circle', symbolSize: 6, data: rows.map(function (r) { return r.net; }),
                      lineStyle: { width: 3, color: t.success }, itemStyle: { color: t.success },
                      areaStyle: { color: XkCharts.gradArea('rgba(46,214,168,0.30)', 'rgba(46,214,168,0)') } },
                    { name: '课耗', type: 'line', smooth: true, symbol: 'circle', symbolSize: 5, data: rows.map(function (r) { return r.consume; }),
                      lineStyle: { width: 2.5, color: t.primarySoft, type: 'dashed' }, itemStyle: { color: t.primarySoft } }
                ]
            };
        } else {
            var barMax = period === 'years' ? 46 : (period === 'quarters' ? 32 : 20);
            opt = {
                backgroundColor: 'transparent', textStyle: { color: t.text, fontFamily: XkCharts.font() },
                tooltip: Object.assign(XkCharts.tooltip(t, false), moneyTip),
                legend: XkCharts.legend(t), grid: XkCharts.grid(),
                xAxis: XkCharts.axisX(t, labels),
                yAxis: XkCharts.axisY(t, true),
                series: [
                    { name: '实收', type: 'bar', stack: 'in', barMaxWidth: barMax, itemStyle: { borderRadius: [4, 4, 0, 0] },
                      data: rows.map(function (r) { return r.recharge; }),
                      color: XkCharts.gradV(t.primaryEnd, t.primary) },
                    { name: '退费', type: 'bar', barMaxWidth: barMax, itemStyle: { borderRadius: [4, 4, 0, 0] },
                      data: rows.map(function (r) { return r.refund; }),
                      color: XkCharts.gradV(t.dangerEnd, t.danger) },
                    { name: '佣金', type: 'bar', barMaxWidth: barMax, itemStyle: { borderRadius: [4, 4, 0, 0] },
                      data: rows.map(function (r) { return r.commission; }),
                      color: XkCharts.gradV(t.warnEnd, t.warn) },
                    { name: '课耗', type: 'bar', barMaxWidth: barMax, itemStyle: { borderRadius: [4, 4, 0, 0] },
                      data: rows.map(function (r) { return r.consume; }),
                      color: XkCharts.gradV(t.primarySoft, 'rgba(120,140,220,0.45)') },
                    { name: '净收入', type: 'line', smooth: true, symbol: 'circle', symbolSize: 6, z: 5,
                      data: rows.map(function (r) { return r.net; }),
                      lineStyle: { width: 3, color: t.success, shadowColor: t.success, shadowBlur: t.dark ? 12 : 0 },
                      itemStyle: { color: t.success } }
                ]
            };
        }
        chart.setOption(opt, true);
    }

    // 周期切换
    document.getElementById('isPeriodTabs').addEventListener('click', function (e) {
        var b = e.target.closest('.is-type-tab');
        if (!b) return;
        period = b.getAttribute('data-period');
        this.querySelectorAll('.is-type-tab').forEach(function (x) { x.classList.toggle('is-on', x === b); });
        render(XkCharts.current());
    });
    // 图型切换
    document.getElementById('isTypeTabs').addEventListener('click', function (e) {
        var b = e.target.closest('.is-type-tab');
        if (!b) return;
        type = b.getAttribute('data-type');
        this.querySelectorAll('.is-type-tab').forEach(function (x) { x.classList.toggle('is-on', x === b); });
        render(XkCharts.current());
    });
    // 风格切换（全站记忆）
    XkCharts.mountSwitcher(document.getElementById('isStyleSwitcher'), render);
    window.addEventListener('resize', function () { chart.resize(); });
    render(XkCharts.current());
})();
</script>
<?php admin_layout_footer(); ?>
