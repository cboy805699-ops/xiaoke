<?php
/**
 * 我的作业（学员简版 · R2-E0 接入设计系统：xk-page-head/xk-card/xk-table，学员底栏）。
 * 功能零改动：字段、入口（今日提交 / 查看详情对话 / 修改）、空态文案全保留。
 *
 * @var array $rows
 */
use App\Tenant\TenantResolver;
use Plugin\course\CourseStudentService;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* DF-012（css-batch-dev 2026-12-09）：页级 CSS 补挂旧 css/pages/homework_list.css
   （剔除 .header 系块避免与 R3-0 顶栏冲突）；页面 DOM 为 E0 设计系统等价实现，功能零改动。 */
admin_layout_header('我的作业', '学员', '', false, '/assets/portal/css/pages/homework_list.css?v=pages-1');
$flash = CourseStudentService::flashGet();
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-book-open" style="color:var(--xk-primary)"></i>我的作业</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-primary xk-btn-sm" href="<?= e(TenantResolver::url('homework/submit')) ?>"><i class="fa-solid fa-plus"></i>今日提交</a>
  </div>
</div>

<?php admin_layout_flash($flash); ?>
<div class="xk-card xk-card-flush">
<?php if ($rows === []): ?>
  <div class="xk-empty"><i class="fa-solid fa-inbox xk-empty-icon"></i>暂无提交记录</div>
<?php else: ?>
  <table class="xk-table">
    <thead><tr><th>课程</th><th>提交时间</th><th>内容</th><th>状态</th><th>操作</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
    <td><?= e($r['course_name'] ?: '—') ?></td><td><?= e($r['submitted_at']) ?></td>
    <td><?= e(mb_strimwidth((string)$r['content'], 0, 60, '…')) ?></td>
    <td><?php if ((int)$r['status'] === 1): ?><span class="xk-tag xk-tag-success">已点评</span><?php else: ?><span class="xk-tag xk-tag-muted">待点评</span><?php endif; ?></td>
    <td style="white-space:nowrap"><a href="<?= e(TenantResolver::url('homework/chat/' . (int)$r['id'])) ?>">查看详情/对话</a><?php if ((int)$r['status'] !== 1): ?><a href="<?= e(TenantResolver::url('homework/edit/' . (int)$r['id'])) ?>" style="margin-left:8px">修改</a><?php endif; ?></td>
</tr><?php endforeach; ?></tbody></table>
<?php endif; ?>
</div>

<?php admin_layout_student_footer_nav(); echo '</div></body></html>';
