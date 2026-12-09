<?php
/** @var array $task @var array $rows @var string|null $statDate @var string $filter */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>打卡对账 · 销课云 v2</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:1200px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}table{width:100%;border-collapse:collapse;font-size:13px}th,td{padding:8px;border-bottom:1px solid #eee;text-align:center}th{background:#fafafa}th:first-child,td:first-child{text-align:left}a{color:var(--xk-link-blue);text-decoration:none}.tag{display:inline-block;padding:2px 8px;border-radius:10px;background:#dcfce7;color:#166534;font-size:12px}.empty{padding:28px;text-align:center;color:#888}.filters{display:flex;gap:8px;margin-bottom:12px}.filters a{padding:5px 12px;border:1px solid #e2e8f0;border-radius:14px;color:#334155}.filters a.on{background:#eff6ff;border-color:#93c5fd;color:#1d4ed8}button{padding:7px 14px;background:var(--xk-link-blue);color:#fff;border:none;border-radius:5px;cursor:pointer}</style></head><body>
<div class="wrap">
<h1>打卡对账：<?= e($task['title']) ?></h1>
<?php admin_layout_flash(\Plugin\course\CourseStudentService::flashGet() /* DF-008：旧 checkin_task_detail 渲染 flash 提示 */); ?>
<div class="panel">
    <p>基准日：<b><?= e($statDate ?? '历史口径') ?></b>；任务期：<?= e($task['start_date']) ?> ~ <?= e($task['end_date']) ?></p>
    <form method="post" action="<?= e(TenantResolver::url('checkin/notify-unchecked/' . $task['id'])) ?>" onsubmit="return confirm('确认向基准日未打卡的学生发送提醒？')">
        <?= \App\Core\Csrf::field() ?>
        <button type="submit">催打卡（当日未打卡）</button>
    </form>
</div>
<div class="panel">
<div class="filters">
    <?php foreach (['all' => '全部', 'checked' => '已打卡', 'unchecked' => '未打卡', 'review' => '待点评'] as $key => $label): ?>
        <a class="<?= $filter === $key ? 'on' : '' ?>" href="<?= e(TenantResolver::url('checkin/detail/' . $task['id'], ['filter' => $key])) ?>"><?= $label ?></a>
    <?php endforeach; ?>
</div>
<?php if ($rows === []): ?><div class="empty">暂无对账数据</div><?php else: ?>
<table><thead><tr><th>学生</th><th>打卡数</th><th>优秀</th><th>良好</th><th>已点评</th><th>已评分</th><th>未评分</th><th>今日打卡</th><th>今日已评</th><th>最近打卡</th><th>操作</th></tr></thead><tbody>
<?php foreach ($rows as $row): $sid = (int)($row['student_id'] ?? 0); ?>
<tr data-status="<?= !empty($row['checked_today']) ? 'checked' : 'unchecked' ?>" data-review="<?= !empty($row['unrated_count']) ? 'review' : '' ?>">
<td><?= e($row['student_name'] ?? ('学员#' . $sid)) ?></td>
<td><?= (int)($row['checkin_count'] ?? 0) ?></td>
<td><?= (int)($row['excellent_count'] ?? 0) ?></td>
<td><?= (int)($row['good_count'] ?? 0) ?></td>
<td><?= (int)($row['replied_count'] ?? 0) ?></td>
<td><?= (int)($row['rated_count'] ?? 0) ?></td>
<td><?= (int)($row['unrated_count'] ?? 0) ?></td>
<td><?= (int)($row['checked_today'] ?? 0) ?></td>
<td><?= (int)($row['rated_today'] ?? 0) ?></td>
<td><?= e($row['last_checkin_at'] ?? '-') ?></td>
<td><a href="<?= e(TenantResolver::url('checkin/student-records/' . $sid, ['task_id' => $task['id']])) ?>">查看记录</a></td>
</tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
</div>
<p><a href="<?= e(TenantResolver::url('checkin')) ?>">返回任务列表</a></p>
</div>
<script>
(function () {
    var filter = <?= json_encode($filter) ?>;
    if (filter === 'all') return;
    document.querySelectorAll('.panel table tbody tr').forEach(function (tr) {
        var match = filter === 'review'
            ? tr.getAttribute('data-review') === 'review'
            : tr.getAttribute('data-status') === filter;
        tr.style.display = match ? '' : 'none';
    });
})();
</script>
</body></html>
