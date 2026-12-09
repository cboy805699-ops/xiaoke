<?php
/** @var ?array $course @var array $errors @var array $values @var array $teachers @var string $action */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $course ? '编辑课程' : '新增课程' ?> · 销课云 v2</title>
<style>
body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}
.wrap{max-width:620px;margin:32px auto;padding:0 16px}
h1{font-size:22px;margin:0 0 20px}
.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:22px}
label{display:block;margin-bottom:14px}
label span{display:block;margin-bottom:5px;color:#555}
input,select,textarea{font:inherit;padding:7px 10px;border:1px solid #d1d5db;border-radius:5px;width:100%;box-sizing:border-box}
button{font:inherit;padding:8px 20px;background:var(--xk-link-blue);border:1px solid var(--xk-link-blue);border-radius:5px;color:#fff;cursor:pointer}
a{color:var(--xk-link-blue);text-decoration:none;margin-left:12px}
.err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:10px 12px;border-radius:6px;margin-bottom:14px}
</style>
</head>
<body>
<div class="wrap">
  <h1><?= $course ? '编辑课程' : '新增课程' ?></h1>
  <div class="panel">
    <?php if ($errors !== []): ?>
      <div class="err"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div>
    <?php endif; ?>
    <form method="post" action="<?= e($action) ?>">
      <label><span>课程名称</span><input name="name" value="<?= e($values['name']) ?>" required></label>
      <label><span>课程描述</span><textarea name="description" rows="3"><?= e($values['description']) ?></textarea></label>
      <label><span>课程类型</span>
        <select name="course_type">
          <option value="1" <?= $values['course_type'] === 1 ? 'selected' : '' ?>>常规课程（按课时计价）</option>
          <option value="2" <?= $values['course_type'] === 2 ? 'selected' : '' ?>>活动课程（按套餐计价）</option>
        </select>
      </label>
      <label><span>单价（元/课时，活动课填 0）</span><input type="number" step="0.01" name="price" value="<?= e($values['price']) ?>"></label>
      <label><span>套餐价（元，活动课必填）</span><input type="number" step="0.01" name="package_price" value="<?= e($values['package_price']) ?>"></label>
      <label><span>课时时长（分钟）</span><input type="number" name="duration" min="1" value="<?= e($values['duration']) ?>"></label>
      <label><span>总课时数</span><input type="number" name="total_lessons" min="0" value="<?= e($values['total_lessons']) ?>"></label>
      <label><span>授课老师</span>
        <select name="teacher_id">
          <option value="0">未指定</option>
          <?php foreach ($teachers as $teacher): ?>
            <option value="<?= e($teacher['id']) ?>" <?= (int)$values['teacher_id'] === (int)$teacher['id'] ? 'selected' : '' ?>><?= e($teacher['real_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label><span>老师每节课提成</span><input type="number" step="0.01" name="commission_per_lesson" value="<?= e($values['commission_per_lesson']) ?>"></label>
      <label><span>状态</span>
        <select name="status">
          <option value="1" <?= $values['status'] === 1 ? 'selected' : '' ?>>上架</option>
          <option value="0" <?= $values['status'] === 0 ? 'selected' : '' ?>>下架</option>
        </select>
      </label>
      <button type="submit">保存</button>
      <a href="<?= e(TenantResolver::url('course')) ?>">返回列表</a>
    </form>
  </div>
</div>
</body>
</html>
