<?php
/** @var ?array $student @var array $errors @var array $values @var string $action */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $student ? '编辑学员' : '新增学员' ?> · 销课云 v2</title>
<style>
body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}
.wrap{max-width:620px;margin:32px auto;padding:0 16px}
h1{font-size:22px;margin:0 0 20px}
.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:22px}
label{display:block;margin-bottom:14px}
label span{display:block;margin-bottom:5px;color:#555}
input,select{font:inherit;padding:7px 10px;border:1px solid #d1d5db;border-radius:5px;width:100%;box-sizing:border-box}
button{font:inherit;padding:8px 20px;background:var(--xk-link-blue);border:1px solid var(--xk-link-blue);border-radius:5px;color:#fff;cursor:pointer}
a{color:var(--xk-link-blue);text-decoration:none;margin-left:12px}
.err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:10px 12px;border-radius:6px;margin-bottom:14px}
</style>
</head>
<body>
<div class="wrap">
  <h1><?= $student ? '编辑学员' : '新增学员' ?></h1>
  <div class="panel">
    <?php if ($errors !== []): ?>
      <div class="err"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div>
    <?php endif; ?>
    <form method="post" action="<?= e($action) ?>">
      <label><span>用户名</span>
        <?php if ($student): ?>
          <input value="<?= e($student['username']) ?>" disabled>
        <?php else: ?>
          <input name="username" value="<?= e($values['username']) ?>" required>
        <?php endif; ?>
      </label>
      <label><span>姓名</span><input name="real_name" value="<?= e($values['real_name']) ?>" required></label>
      <label><span>手机号</span><input name="phone" value="<?= e($values['phone']) ?>"></label>
      <label><span>校区 ID</span><input type="number" name="campus_id" min="0" value="<?= e($values['campus_id']) ?>"></label>
      <label><span><?= $student ? '新密码（留空不修改）' : '初始密码（至少 6 位）' ?></span>
        <input type="password" name="password" autocomplete="new-password" <?= $student ? '' : 'required' ?>>
      </label>
      <button type="submit">保存</button>
      <a href="<?= e(TenantResolver::url('student')) ?>">返回列表</a>
    </form>
  </div>
</div>
</body>
</html>
