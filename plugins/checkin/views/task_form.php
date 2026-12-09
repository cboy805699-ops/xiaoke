<?php
/** @var ?array $task @var array $errors @var array $values @var array $students @var string $action */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title><?= $task ? '编辑' : '新建' ?>打卡任务</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:680px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:22px}label{display:block;margin-bottom:13px}label span{display:block;color:#555;margin-bottom:4px}input,textarea,select{font:inherit;padding:7px 10px;border:1px solid #d1d5db;border-radius:5px;width:100%;box-sizing:border-box}textarea{min-height:70px}button{font:inherit;padding:8px 20px;background:var(--xk-link-blue);border:1px solid var(--xk-link-blue);border-radius:5px;color:#fff;cursor:pointer}a{color:var(--xk-link-blue);text-decoration:none;margin-left:12px}.err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:10px;border-radius:6px;margin-bottom:14px}.stu{display:inline-block;margin:2px 12px 2px 0}</style></head><body>
<div class="wrap"><h1><?= $task ? '编辑' : '新建' ?>打卡任务</h1><div class="panel">
<?php if ($errors !== []): ?><div class="err"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e($action) ?>">
<label><span>任务标题</span><input name="title" value="<?= e($values['title']) ?>" required></label>
<label><span>任务描述</span><textarea name="description"><?= e($values['description']) ?></textarea></label>
<label><span>打卡天数</span><input type="number" name="days" min="1" value="<?= e($values['days']) ?>"></label>
<label><span>开始日期</span><input type="date" name="start_date" value="<?= e($values['start_date']) ?>" required></label>
<label><span>结束日期</span><input type="date" name="end_date" value="<?= e($values['end_date']) ?>" required></label>
<label><span>参与学生（勾选）</span>
<?php $selected = array_map('intval', explode(',', $values['participants'])); ?>
<?php foreach ($students as $s): ?><span class="stu"><input type="checkbox" name="participants[]" value="<?= e($s['id']) ?>" style="width:auto" <?= in_array((int)$s['id'], $selected, true) ? 'checked' : '' ?>> <?= e($s['real_name'] ?: $s['username']) ?></span><?php endforeach; ?>
</label>
<label><span>封面图路径（选填）</span><input name="cover_image" value="<?= e($values['cover_image']) ?>"></label>
<label><span>示例视频路径（选填）</span><input name="example_video" value="<?= e($values['example_video']) ?>"></label>
<button type="submit">保存</button><a href="<?= e(TenantResolver::url('checkin')) ?>">返回</a>
</form></div></div></body></html>
