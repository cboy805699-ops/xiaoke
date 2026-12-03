<?php
/** @var array $rows @var array $teachers @var int $total @var int $page @var int $pages @var string $search */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>学员管理 · 销课云 v2</title>
<style>
body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}
.wrap{max-width:1100px;margin:32px auto;padding:0 16px}
h1{font-size:22px;margin:0 0 20px}
.bar,.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}
.bar form{display:flex;gap:8px;flex-wrap:wrap}
input,select,textarea,button{font:inherit;padding:6px 10px;border:1px solid #d1d5db;border-radius:5px;background:#fff}
button{cursor:pointer;background:#2563eb;border-color:#2563eb;color:#fff}
a{color:#2563eb;text-decoration:none}
table{width:100%;border-collapse:collapse;background:#fff}
th,td{padding:9px 10px;border-bottom:1px solid #eee;text-align:left}
th{background:#fafafa;color:#555}
.tag{display:inline-block;padding:1px 7px;border-radius:10px;background:#eef2ff;color:#3730a3;font-size:12px}
.empty{padding:32px;text-align:center;color:#888}
.pager{margin-top:14px;display:flex;gap:10px;align-items:center}
</style>
</head>
<body>
<div class="wrap">
  <h1>学员管理 <span class="tag">插件：student</span></h1>
  <div class="bar">
    <form method="get" action="<?= e(TenantResolver::url('student')) ?>">
      <input type="text" name="search" value="<?= e($search) ?>" placeholder="姓名 / 手机号 / 用户名">
      <button type="submit">搜索</button>
      <a href="<?= e(TenantResolver::url('student/create')) ?>" style="line-height:34px">+ 新增学员</a>
    </form>
  </div>
  <div class="panel" style="padding:0;overflow:hidden">
    <?php if ($rows === []): ?>
      <div class="empty">暂无学员数据</div>
    <?php else: ?>
    <table>
      <thead><tr><th>ID</th><th>姓名</th><th>用户名</th><th>手机号</th><th>剩余课时</th><th>关联老师/课程</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td><?= e($row['id']) ?></td>
          <td><?= e($row['real_name']) ?></td>
          <td><?= e($row['username']) ?></td>
          <td><?= e($row['phone'] ?: '—') ?></td>
          <td><?= e($row['remaining']) ?></td>
          <td><?= e(implode('、', array_slice($teachers[$row['id']] ?? [], 0, 2)) ?: '—') ?></td>
          <td><?= (int)$row['status'] === 1 ? '正常' : '禁用' ?></td>
          <td>
            <a href="<?= e(TenantResolver::url('student/detail/' . $row['id'])) ?>">详情</a>
            <a href="<?= e(TenantResolver::url('student/edit/' . $row['id'])) ?>">编辑</a>
            <a href="<?= e(TenantResolver::url('student/delete/' . $row['id'])) ?>" onclick="return confirm('确定删除该学员？')">删除</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
  <div class="pager">
    <span>共 <?= e($total) ?> 条 · 第 <?= e($page) ?>/<?= e($pages) ?> 页</span>
    <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('student', ['page' => $page - 1, 'search' => $search])) ?>">上一页</a><?php endif; ?>
    <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('student', ['page' => $page + 1, 'search' => $search])) ?>">下一页</a><?php endif; ?>
  </div>
</div>
</body>
</html>
