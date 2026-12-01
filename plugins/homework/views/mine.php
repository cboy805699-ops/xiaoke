<?php
/** @var array $rows */
use App\Tenant\TenantResolver;
?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>我的作业</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:900px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}table{width:100%;border-collapse:collapse}th,td{padding:9px;border-bottom:1px solid #eee;text-align:left}th{background:#fafafa}a{color:#2563eb;text-decoration:none}.empty{padding:28px;text-align:center;color:#888}</style></head><body>
<div class="wrap"><h1>我的作业</h1>
<div class="panel"><a href="<?= e(TenantResolver::url('homework/submit')) ?>">+ 今日提交</a></div>
<div class="panel" style="padding:0;overflow:hidden">
<?php if ($rows === []): ?><div class="empty">暂无提交记录</div><?php else: ?>
<table><thead><tr><th>ID</th><th>课程</th><th>提交时间</th><th>内容</th><th>状态</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<td><?= e($r['id']) ?></td><td><?= e($r['course_name'] ?: '—') ?></td><td><?= e($r['submitted_at']) ?></td>
<td><?= e(mb_strimwidth((string)$r['content'], 0, 60, '…')) ?></td>
<td><?= (int)$r['status'] === 1 ? '已点评' : '待点评' ?></td>
</tr><?php endforeach; ?></tbody></table><?php endif; ?></div></div></body></html>
