<?php
/**
 * 我的打卡任务（学员简版 · R2-E0 接入设计系统：xk-page-head/xk-card/xk-table，学员底栏）。
 * 功能零改动：字段（ID/任务/周期/我的打卡数/状态）、「去打卡」「返回任务管理」入口、空态文案全保留。
 *
 * @var array $rows
 */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* DF-013（css-batch-dev 2026-12-09）：标题按旧版回退为「打卡任务」（pm 口径），
   页级 CSS 拷贝挂载旧 css/checkin_task_student.css（cts-* 前缀，无选择器冲突）。 */
admin_layout_header('打卡任务', '学员', '', false, '/assets/portal/css/checkin_task_student.css?v=20261211s');
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-calendar-check" style="color:var(--xk-primary)"></i>打卡任务</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-sm" href="<?= e(TenantResolver::url('checkin')) ?>">返回任务管理</a>
  </div>
</div>

<div class="xk-card xk-card-flush">
<?php if ($rows === []): ?>
  <div class="xk-empty"><i class="fa-solid fa-calendar-xmark xk-empty-icon"></i>暂无参与的打卡任务</div>
<?php else: ?>
  <table class="xk-table">
    <thead><tr><th>ID</th><th>任务</th><th>周期</th><th>我的打卡数</th><th>状态</th><th>操作</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
    <td><?= e($r['id']) ?></td><td><?= e($r['title']) ?></td>
    <td><?= e($r['start_date']) ?> ~ <?= e($r['end_date']) ?></td>
    <td><?= e($r['my_count']) ?></td>
    <td><?php if ((int)$r['status'] === 1): ?><span class="xk-tag xk-tag-success">进行中</span><?php else: ?><span class="xk-tag xk-tag-muted">已结束</span><?php endif; ?></td>
    <td><a href="<?= e(TenantResolver::url('checkin/checkin/' . $r['id'])) ?>">去打卡</a></td>
</tr><?php endforeach; ?></tbody></table>
<?php endif; ?>
</div>

<?php admin_layout_student_footer_nav(); echo '</div></body></html>';
