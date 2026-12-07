<?php
/** @var array $task @var array $errors @var string $action */
use App\Tenant\TenantResolver;
$action = TenantResolver::url('checkin/checkin/' . $task['id']);
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务', true); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>打卡</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:620px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:22px}label{display:block;margin-bottom:14px}label span{display:block;color:#555;margin-bottom:4px}input,textarea{font:inherit;padding:7px 10px;border:1px solid #d1d5db;border-radius:5px;width:100%;box-sizing:border-box}button{font:inherit;padding:8px 20px;background:#2563eb;border:1px solid #2563eb;border-radius:5px;color:#fff;cursor:pointer}a{color:#2563eb;text-decoration:none;margin-left:12px}.err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:10px;border-radius:6px;margin-bottom:14px}</style></head><body>
<div class="wrap"><h1>打卡：<?= e($task['title']) ?></h1><div class="panel">
<p>任务周期：<?= e($task['start_date']) ?> ~ <?= e($task['end_date']) ?></p>
<?php if ($errors !== []): ?><div class="err"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e($action) ?>">
<label><span>打卡日期</span><input type="date" name="checkin_date" value="<?= e(date('Y-m-d')) ?>" min="<?= e($task['start_date']) ?>" max="<?= e($task['end_date']) ?>" required></label>
<label><span>打卡内容</span><textarea name="content" required></textarea></label>
<label><span>图片路径（选填，多个用逗号分隔）</span><input name="image_path"></label>
<button type="submit">提交打卡</button><a href="<?= e(TenantResolver::url('checkin/mine')) ?>">返回</a>
</form></div></div></body></html>
