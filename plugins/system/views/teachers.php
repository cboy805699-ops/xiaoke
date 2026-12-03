<?php
/** 老师管理（旧 pages/teacher_list.php） */
/** @var array $data */
/** @var string $search */
/** @var array|null $flash */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$base = \App\Tenant\TenantResolver::url('system/teachers');
admin_layout_header('老师管理', '系统');
admin_layout_flash($flash);
?>
<div class="panel row">
  <form method="GET" class="row">
    <input type="hidden" name="_r" value="system/teachers">
    <input name="search" value="<?= e($search) ?>" placeholder="搜索姓名、手机号或用户名">
    <button type="submit">搜索</button>
    <?php if ($search !== ''): ?><a href="<?= e($base) ?>">清除搜索</a><?php endif; ?>
  </form>
  <a href="<?= e(\App\Tenant\TenantResolver::url('system/teachers/edit')) ?>"><button type="button">+ 添加老师</button></a>
</div>
<div class="panel">
  <table>
    <thead><tr><th>姓名</th><th>用户名</th><th>手机号</th><th>邮箱</th><th>状态</th><th>入职时间</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($data['rows'] as $t): ?>
      <tr>
        <td><?= e($t['real_name']) ?></td><td><?= e($t['username']) ?></td><td><?= e($t['phone']) ?></td><td><?= e($t['email']) ?></td>
        <td><?= (int)$t['status'] === 1 ? '启用' : '停用' ?></td><td><?= e($t['created_at']) ?></td>
        <td>
          <a href="<?= e(\App\Tenant\TenantResolver::url('system/teachers/edit', ['id' => $t['id']])) ?>">编辑</a>
          <form method="POST" action="<?= e($base) ?>" style="display:inline"><?= Csrf::field() ?>
            <input type="hidden" name="delete_id" value="<?= (int)$t['id'] ?>"><button type="submit" class="danger">删除</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$data['rows']): ?><tr><td colspan="7" class="muted"><?= $search !== '' ? '未找到匹配的老师' : '暂无老师数据' ?></td></tr><?php endif; ?>
    </tbody>
  </table>
  <p class="muted">共 <?= (int)$data['total'] ?> 人 · 第 <?= (int)$data['page'] ?>/<?= (int)$data['pages'] ?> 页</p>
</div>
<?php admin_layout_footer(); ?>
