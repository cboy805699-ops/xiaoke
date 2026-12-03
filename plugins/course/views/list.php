<?php
/** @var array $rows */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>课程管理 · 销课云 v2</title>
<style>
body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}
.wrap{max-width:1100px;margin:32px auto;padding:0 16px}
h1{font-size:22px;margin:0 0 20px}
.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}
a{color:#2563eb;text-decoration:none}
table{width:100%;border-collapse:collapse;background:#fff}
th,td{padding:9px 10px;border-bottom:1px solid #eee;text-align:left}
th{background:#fafafa;color:#555}
.empty{padding:32px;text-align:center;color:#888}
.tag{display:inline-block;padding:1px 7px;border-radius:10px;background:#eef2ff;color:#3730a3;font-size:12px}
</style>
</head>
<body>
<div class="wrap">
  <h1>课程管理 <span class="tag">插件：course</span></h1>
  <div class="panel">
    <a href="<?= e(TenantResolver::url('course/create')) ?>">+ 新增课程</a> ·
    <a href="<?= e(TenantResolver::url('course/renewal/edit')) ?>">+ 新增续费包</a> ·
    <a href="<?= e(TenantResolver::url('course/records')) ?>">消课记录</a> ·
    <a href="<?= e(TenantResolver::url('course/record-add')) ?>">消课录入</a> ·
    <a href="<?= e(TenantResolver::url('course/recharge')) ?>">学生充值</a> ·
    <a href="<?= e(TenantResolver::url('course/class-times')) ?>">上课时间</a> ·
    <a href="<?= e(TenantResolver::url('course/hour-backup')) ?>">课时备份</a>
  </div>
  <?php if (!empty($packages)): ?>
  <div class="panel">
    <strong>续费包</strong>
    <table>
      <thead><tr><th>ID</th><th>名称</th><th>关联课程</th><th>课时</th><th>价格</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
      <?php foreach ($packages as $pkg): ?>
        <tr>
          <td><?= e($pkg['id']) ?></td>
          <td><?= e($pkg['name']) ?></td>
          <td><?= e($pkg['course_name'] ?: ('#' . $pkg['course_id'])) ?></td>
          <td><?= e($pkg['lessons']) ?></td>
          <td>¥<?= e($pkg['price']) ?></td>
          <td><?= (int)$pkg['status'] === 1 ? '启用' : '禁用' ?></td>
          <td>
            <a href="<?= e(TenantResolver::url('course/renewal/edit/' . $pkg['id'])) ?>">编辑</a>
            <form method="post" action="<?= e(TenantResolver::url('course/renewal/delete/' . $pkg['id'])) ?>" style="display:inline" onsubmit="return confirm('确定删除该续费包？')">
              <input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">
              <button type="submit" style="background:#dc2626;border-color:#dc2626;color:#fff;border:1px solid;border-radius:5px;padding:2px 8px;cursor:pointer">删除</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <div class="panel" style="padding:0;overflow:hidden">
    <?php if ($rows === []): ?>
      <div class="empty">暂无课程数据</div>
    <?php else: ?>
    <table>
      <thead><tr><th>ID</th><th>课程名称</th><th>类型</th><th>价格</th><th>课时</th><th>老师</th><th>学员数</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td><?= e($row['id']) ?></td>
          <td><?= e($row['name']) ?></td>
          <td><?= (int)$row['course_type'] === 2 ? '活动' : '常规' ?></td>
          <td><?= (int)$row['course_type'] === 2 ? '¥' . e($row['package_price']) : '¥' . e($row['price']) ?></td>
          <td><?= e($row['total_lessons']) ?></td>
          <td><?= e($row['teacher_name'] ?: '—') ?></td>
          <td><?= e($row['student_count']) ?></td>
          <td><?= (int)$row['status'] === 1 ? '上架' : '下架' ?></td>
          <td>
            <a href="<?= e(TenantResolver::url('course/edit/' . $row['id'])) ?>">编辑</a>
            <a href="<?= e(TenantResolver::url('course/delete/' . $row['id'])) ?>" onclick="return confirm('确定删除该课程？')">删除</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
