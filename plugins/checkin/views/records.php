<?php
/** @var array $task @var array $rows */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>打卡记录 · 销课云 v2</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:1080px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}table{width:100%;border-collapse:collapse}th,td{padding:9px;border-bottom:1px solid #eee;text-align:left;vertical-align:top}th{background:#fafafa}a{color:var(--xk-link-blue);text-decoration:none}.empty{padding:28px;text-align:center;color:#888}</style></head><body>
<div class="wrap"><h1>打卡记录：<?= e($task['title']) ?></h1>
<div class="panel"><a href="<?= e(TenantResolver::url('checkin')) ?>">返回任务列表</a></div>
<div class="panel" style="padding:0;overflow:hidden">
<?php if ($rows === []): ?><div class="empty">暂无打卡记录</div><?php else: ?>
<table><thead><tr><th>ID</th><th>学生</th><th>日期</th><th>内容</th><th>图片</th><th>评级</th><th>评分</th><th>点评</th><th>操作</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<td><?= e($r['id']) ?></td><td><?= e($r['student_name'] ?: $r['student_id']) ?></td>
<td><?= e($r['checkin_date']) ?></td><td><?= e(mb_strimwidth((string)$r['content'], 0, 60, '…')) ?></td>
<td><?= e($r['image_path'] ?: '—') ?></td>
<td><?= [0 => '待点评', 2 => '好', 3 => '优秀'][(int)$r['rating']] ?? '待点评' ?></td>
<td><?= e($r['score'] ?? '—') ?></td>
<td><?= e(mb_strimwidth((string)($r['comment'] ?? ''), 0, 60, '…') ?: '—') ?></td>
<td><a href="<?= e(TenantResolver::url('checkin/review/' . $r['id'])) ?>">点评</a></td>
</tr><?php endforeach; ?></tbody></table><?php endif; ?></div></div></body></html>
