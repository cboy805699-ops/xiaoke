<?php
/** @var array $sub @var array $errors */
use App\Tenant\TenantResolver;
$errors = $errors ?? [];
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>点评作业</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:620px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:22px}label{display:block;margin-bottom:14px}label span{display:block;color:#555;margin-bottom:4px}textarea,input{font:inherit;padding:7px 10px;border:1px solid #d1d5db;border-radius:5px;width:100%;box-sizing:border-box}button{font:inherit;padding:8px 20px;background:var(--xk-link-blue);border:1px solid var(--xk-link-blue);border-radius:5px;color:#fff;cursor:pointer}a{color:var(--xk-link-blue);text-decoration:none;margin-left:12px}.err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:10px;border-radius:6px;margin-bottom:14px}</style></head><body>
<div class="wrap"><h1>点评作业 #<?= e($sub['id']) ?></h1><div class="panel">
<p>学生：<?= e($sub['student_name'] ?: $sub['student_id']) ?> · 课程：<?= e($sub['course_name'] ?: '—') ?> · 提交：<?= e($sub['submitted_at']) ?></p>
<p>内容：<?= nl2br(e($sub['content'])) ?></p>
<?php if ($errors !== []): ?><div class="err"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e(TenantResolver::url('homework/review/' . $sub['id'])) ?>">
    <?= \App\Core\Csrf::field() ?>
<label><span>点评内容</span><textarea name="content" rows="5" required></textarea></label>
<label><span>奖励积分（0-100，同一提交只计一次）</span><input type="number" name="points" min="0" max="100" value="0"></label>
<button type="submit">保存点评</button><a href="<?= e(TenantResolver::url('homework')) ?>">返回</a>
</form></div></div></body></html>
