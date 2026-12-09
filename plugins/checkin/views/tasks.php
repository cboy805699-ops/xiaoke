<?php
/** @var array $rows */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>打卡任务 · 销课云 v2</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:1080px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}table{width:100%;border-collapse:collapse}th,td{padding:9px;border-bottom:1px solid #eee;text-align:left}th{background:#fafafa}a{color:var(--xk-link-blue);text-decoration:none;margin-right:8px}.empty{padding:28px;text-align:center;color:#888}</style></head><body>
<div class="wrap"><h1>打卡任务</h1>
<?php admin_layout_flash(\Plugin\course\CourseStudentService::flashGet() /* DF-007/008：旧列表页渲染 flash 提示 */); ?>
<div class="panel"><a href="<?= e(TenantResolver::url('checkin/create')) ?>">+ 新建任务</a> <a href="<?= e(TenantResolver::url('checkin/mine')) ?>">我的打卡</a></div>
<div class="panel" style="padding:0;overflow:hidden">
<?php if ($rows === []): ?><div class="empty">暂无打卡任务</div><?php else: ?>
<table><thead><tr><th>ID</th><th>标题</th><th>周期</th><th>天数</th><th>参与人数</th><th>打卡数</th><th>状态</th><th>补卡</th><th>操作</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<td><?= e($r['id']) ?></td><td><?= e($r['title']) ?></td>
<td><?= e($r['start_date']) ?> ~ <?= e($r['end_date']) ?></td>
<td><?= e($r['days']) ?></td><td><?= e($r['student_count']) ?></td><td><?= e($r['record_count']) ?></td>
<td><?= (int)$r['status'] === 1 ? '进行中' : '已结束' ?></td>
<td><form method="post" action="<?= e(TenantResolver::url('checkin/toggle-makeup/' . $r['id'])) ?>" style="margin:0"><?= \App\Core\Csrf::field() ?><input type="hidden" name="allow_makeup" value="<?= (int)($r['allow_makeup'] ?? 1) === 1 ? 0 : 1 ?>"><label style="white-space:nowrap"><input type="checkbox" <?= (int)($r['allow_makeup'] ?? 1) === 1 ? 'checked' : '' ?> onchange="this.form.submit()"> 允许学员补卡</label></form></td>
<td><a href="<?= e(TenantResolver::url('checkin/edit/' . $r['id'])) ?>">编辑</a><a href="<?= e(TenantResolver::url('checkin/records/' . $r['id'])) ?>">记录</a><?php if ((int)$r['status'] === 1): ?><a href="<?= e(TenantResolver::url('checkin/end/' . $r['id'])) ?>">结束</a><?php endif; ?><a href="<?= e(TenantResolver::url('checkin/delete/' . $r['id'])) ?>" onclick="return confirm('删除任务将同时删除全部打卡记录，确定？')">删除</a></td>
</tr><?php endforeach; ?></tbody></table><?php endif; ?></div></div></body></html>
