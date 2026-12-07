<?php
/** @var array $courses @var array $errors */
use App\Tenant\TenantResolver;
$errors = $errors ?? [];
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务', true); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>提交作业</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:620px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:22px}label{display:block;margin-bottom:14px}label span{display:block;color:#555;margin-bottom:4px}select,textarea,input{font:inherit;padding:7px 10px;border:1px solid #d1d5db;border-radius:5px;width:100%;box-sizing:border-box}button{font:inherit;padding:8px 20px;background:#2563eb;border:1px solid #2563eb;border-radius:5px;color:#fff;cursor:pointer}a{color:#2563eb;text-decoration:none;margin-left:12px}.err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:10px;border-radius:6px;margin-bottom:14px}</style></head><body>
<div class="wrap"><h1>今日作业提交</h1><div class="panel">
<?php if ($errors !== []): ?><div class="err"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e(TenantResolver::url('homework/submit')) ?>">
<label><span>课程</span><select name="course_id" required><option value="0">请选择</option><?php foreach ($courses as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
<label><span>文字说明</span><textarea name="content" rows="5"></textarea></label>
<label><span>图片路径（选填，多个用逗号分隔）</span><input name="images"></label>
<label><span>视频路径（选填，多个用逗号分隔）</span><input name="videos"></label>
<button type="submit">提交</button><a href="<?= e(TenantResolver::url('homework/mine')) ?>">返回</a>
</form></div></div></body></html>
