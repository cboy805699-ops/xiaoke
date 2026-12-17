<?php
/** @var array $rows @var array $courses @var int $courseId @var string $status @var array $stats */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>作业管理 · 销课云 v2</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:1100px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}form{display:flex;gap:8px;align-items:center;flex-wrap:wrap}select,input{font:inherit;padding:6px 8px;border:1px solid #d1d5db;border-radius:5px}button{font:inherit;padding:6px 14px;background:var(--xk-link-blue);border:1px solid var(--xk-link-blue);border-radius:5px;color:#fff;cursor:pointer}table{width:100%;border-collapse:collapse}th,td{padding:9px;border-bottom:1px solid #eee;text-align:left;vertical-align:top}th{background:#fafafa}a{color:var(--xk-link-blue);text-decoration:none;margin-right:8px}.empty{padding:28px;text-align:center;color:#888}.bkt-clip{max-width:9em;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}@media (max-width:720px){.bkt-clip{max-width:6em}table a{margin-right:4px}table th:last-child,table td:last-child{position:sticky;right:0;background:#fff;box-shadow:-6px 0 8px -6px rgba(0,0,0,.15)}}</style></head><body>
<div class="wrap"><h1>作业管理</h1>
<div class="panel" style="display:flex;gap:28px"><div><b style="font-size:20px"><?= (int)($stats['total'] ?? 0) ?></b><br><span style="color:#64748b;font-size:12px">总提交</span></div><div><b style="font-size:20px"><?= (int)($stats['pending'] ?? 0) ?></b><br><span style="color:#64748b;font-size:12px">待点评</span></div><div><b style="font-size:20px"><?= (int)($stats['reviewed'] ?? 0) ?></b><br><span style="color:#64748b;font-size:12px">已点评</span></div></div>
<div class="panel"><form method="get" action="<?= e(TenantResolver::formAction()) ?>">
<?= TenantResolver::formFields('homework') ?>
<select name="course_id"><option value="0">全部课程</option><?php foreach ($courses as $c): ?><option value="<?= e($c['id']) ?>" <?= (int)$courseId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
<select name="status"><option value="">全部状态</option><option value="0" <?= $status === '0' ? 'selected' : '' ?>>待点评</option><option value="1" <?= $status === '1' ? 'selected' : '' ?>>已点评</option></select>
<button type="submit">筛选</button><a href="<?= e(TenantResolver::url('homework/mine')) ?>">我的作业</a>
</form></div>
<div class="panel" style="padding:0;overflow:hidden">
<?php if ($rows === []): ?><div class="empty">暂无作业提交</div><?php else: ?>
<div class="tbl-scroll"><!-- 手机端横向滚动兜底（.tbl-scroll 全局 overflow-x:auto；.panel 的 overflow:hidden 不再裁死表格） -->
<table><thead><tr><th data-mhide>ID</th><th>学生</th><th>课程</th><th>提交时间</th><th>内容</th><th>状态</th><th data-mhide>积分</th><th>操作</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<td><?= e($r['id']) ?></td><td><div class="bkt-clip"><?= e($r['student_name'] ?: $r['student_id']) ?></div></td><td><div class="bkt-clip"><?= e($r['course_name'] ?: '—') ?></div></td>
<td><?= e($r['submitted_at']) ?></td><td><div class="bkt-clip"><?= e(mb_strimwidth((string)$r['content'], 0, 50, '…')) ?></div></td>
<td><?= (int)$r['status'] === 1 ? '已点评' : '待点评' ?></td><td><?= e($r['points'] ?? 0) ?></td>
<td><a href="<?= e(TenantResolver::url('homework/review/' . $r['id'])) ?>">点评</a><a href="<?= e(TenantResolver::url('homework/delete/' . $r['id'], ['_csrf' => \App\Core\Csrf::token()])) ?>" onclick="return confirm('删除该提交及点评记录？')">删除</a></td>
</tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div></div></body></html>
