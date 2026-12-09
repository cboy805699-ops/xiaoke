<?php
/** @var array $record @var string $action */
use App\Tenant\TenantResolver;
$action = TenantResolver::url('checkin/review/' . $record['id']);
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>点评打卡</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:620px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:22px}label{display:block;margin-bottom:14px}label span{display:block;color:#555;margin-bottom:4px}input,textarea,select{font:inherit;padding:7px 10px;border:1px solid #d1d5db;border-radius:5px;width:100%;box-sizing:border-box}button{font:inherit;padding:8px 20px;background:var(--xk-link-blue);border:1px solid var(--xk-link-blue);border-radius:5px;color:#fff;cursor:pointer}a{color:var(--xk-link-blue);text-decoration:none;margin-left:12px}</style></head><body>
<div class="wrap"><h1>点评打卡记录 #<?= e($record['id']) ?></h1><div class="panel">
<p>学生：<?= e($record['student_name'] ?: $record['student_id']) ?> · 日期：<?= e($record['checkin_date']) ?></p>
<p>内容：<?= e($record['content']) ?></p>
<form method="post" action="<?= e($action) ?>">
<label><span>评级</span><select name="rating">
<option value="0" <?= (int)$record['rating'] === 0 ? 'selected' : '' ?>>待点评</option>
<option value="2" <?= (int)$record['rating'] === 2 ? 'selected' : '' ?>>好</option>
<option value="3" <?= (int)$record['rating'] === 3 ? 'selected' : '' ?>>优秀</option>
</select></label>
<label><span>评分（0-100）</span><input type="number" name="score" min="0" max="100" value="<?= e($record['score'] ?? 0) ?>"></label>
<label><span>点评</span><textarea name="comment"><?= e($record['comment'] ?? '') ?></textarea></label>
<button type="submit">保存点评</button><a href="<?= e(TenantResolver::url('checkin/records/' . $record['task_id'])) ?>">返回</a>
</form></div></div></body></html>
