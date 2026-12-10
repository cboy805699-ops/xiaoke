<?php
/**
 * 打卡记录列表（R3-4c 接入设计系统：xk-page-head 白卡 + xk-card/xk-table）。
 * 旧版无独立同功能页（记录散在 checkin_task_detail 学生列表内），随新版路由
 * /records/{id} 保留功能契约：任务名回显、按日期倒序、评级/评分/点评/点评入口。
 *
 * @var array $task @var array $rows
 */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('打卡记录', '教务', TenantResolver::url('checkin'));
$e = 'htmlspecialchars';
?>
<div class="xk-card xk-card-flush">
  <div class="xk-card-head"><i class="fa-solid fa-list-check" style="color:var(--xk-primary)"></i><?= $e($task['title']) ?> · 打卡记录</div>
<?php if ($rows === []): ?>
  <div class="xk-empty"><i class="fa-solid fa-calendar-xmark xk-empty-icon"></i>暂无打卡记录</div>
<?php else: ?>
  <table class="xk-table">
    <thead><tr><th>学生</th><th>日期</th><th>内容</th><th>图片</th><th>评级</th><th>评分</th><th>点评</th><th>操作</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
    <td><?= $e($r['student_name'] ?: ('学员#' . $r['student_id'])) ?><?= (int)($r['is_makeup'] ?? 0) === 1 ? ' <span class="xk-tag xk-tag-muted">补卡</span>' : '' ?></td>
    <td><?= $e($r['checkin_date']) ?></td>
    <td><?= $e(mb_strimwidth((string)$r['content'], 0, 60, '…')) ?></td>
    <td><?php foreach (['image_path', 'image_path2', 'image_path3'] as $col): if (!empty($r[$col])): ?><a href="<?= $e($r[$col]) ?>" target="_blank">图</a> <?php endif; endforeach; ?></td>
    <td><?php $rating = (int)($r['rating'] ?? 0); if ($rating === 3): ?><span class="xk-tag xk-tag-success">优秀</span><?php elseif ($rating === 2): ?><span class="xk-tag">好</span><?php else: ?><span class="xk-tag xk-tag-muted">待点评</span><?php endif; ?></td>
    <td><?= $e((string)($r['score'] ?? '—')) ?></td>
    <td><?= $e(mb_strimwidth((string)($r['comment'] ?? ''), 0, 60, '…') ?: '—') ?></td>
    <td><a class="xk-link-btn" href="<?= $e(TenantResolver::url('checkin/review/' . $r['id'])) ?>">点评</a></td>
</tr><?php endforeach; ?></tbody></table>
<?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
