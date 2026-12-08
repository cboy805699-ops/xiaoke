<?php
/**
 * 我的打卡任务（进行中 / 历史任务双卡 · 学员简版 R2-E0 接入设计系统）。
 * 功能零改动：任务标题、周期、已打卡计数、进度条、「去打卡」「查看详情」入口、空态文案全保留。
 *
 * @var array $active @var array $history
 */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('我的打卡任务', '学员', '', false);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-calendar-check" style="color:var(--xk-primary)"></i>我的打卡任务</h1>
</div>

<div class="xk-card">
  <div class="xk-card-head"><i class="fa-solid fa-play" style="color:var(--xk-primary)"></i>进行中</div>
<?php if ($active === []): ?>
  <div class="xk-empty">暂无进行中的打卡任务</div>
<?php endif; ?>
<?php foreach ($active as $t): ?>
  <div class="xk-list-row">
    <div class="xk-list-main">
      <div class="xk-list-title"><?= e($t['title']) ?> <span class="xk-tag xk-tag-success">进行中</span></div>
      <div class="xk-list-sub"><?= e($t['start_date']) ?> ~ <?= e($t['end_date']) ?>；已打卡 <?= (int)$t['my_checkin_count'] ?> / <?= (int)$t['days'] ?> 天</div>
      <div style="height:6px;background:var(--xk-border);border-radius:3px;margin-top:6px;max-width:220px"><i style="display:block;height:100%;background:var(--xk-primary);border-radius:3px;width:<?= min(100, (int)$t['days'] > 0 ? (int)($t['my_checkin_count'] / (int)$t['days'] * 100) : 0) ?>%"></i></div>
    </div>
    <div class="xk-list-actions"><a class="xk-btn xk-btn-primary xk-btn-sm" href="<?= e(TenantResolver::url('checkin/checkin/' . $t['id'])) ?>">去打卡</a></div>
  </div>
<?php endforeach; ?>
</div>

<div class="xk-card">
  <div class="xk-card-head"><i class="fa-solid fa-clock-rotate-left" style="color:var(--xk-text-2)"></i>历史任务</div>
<?php if ($history === []): ?>
  <div class="xk-empty">暂无历史打卡</div>
<?php endif; ?>
<?php foreach ($history as $t): ?>
  <div class="xk-list-row">
    <div class="xk-list-main">
      <div class="xk-list-title"><?= e($t['title']) ?></div>
      <div class="xk-list-sub"><?= e($t['start_date']) ?> ~ <?= e($t['end_date']) ?>；已打卡 <?= (int)$t['my_checkin_count'] ?> 天</div>
    </div>
    <div class="xk-list-actions"><a class="xk-link-btn" href="<?= e(TenantResolver::url('checkin/mine')) ?>">查看详情</a></div>
  </div>
<?php endforeach; ?>
</div>

<?php admin_layout_student_footer_nav(); echo '</div></body></html>';
