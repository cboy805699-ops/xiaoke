<?php
/** 新增/编辑校区（旧 pages/campus_edit.php） */
/** @var array $campus */
/** @var int $id */
/** @var array $admins */
/** @var bool $can_add */
/** @var string $error */
/** @var array|null $flash */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$base = \App\Tenant\TenantResolver::url('system/campus/edit', $id > 0 ? ['id' => $id] : []);
admin_layout_header($id > 0 ? '编辑校区' : '新增分校', '系统',
    \App\Tenant\TenantResolver::url('system/campus'));
admin_layout_flash($flash);
if ($error !== ''): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
<?php if (!$can_add && $id <= 0): ?><div class="flash error">当前套餐不允许开设分校</div><?php endif; ?>
<div class="panel" style="max-width:680px">
  <form method="POST" action="<?= e($base) ?>">
    <?= Csrf::field() ?>
    <div class="row"><label style="width:120px">校区名称 <b style="color:red">*</b></label><input name="name" value="<?= e($campus['name'] ?? '') ?>" required></div>
    <div class="row"><label style="width:120px">校区标识</label><input name="code" value="<?= e($campus['code'] ?? '') ?>" <?= (int)($campus['is_head'] ?? 0) === 1 ? 'readonly' : '' ?> placeholder="留空自动生成"></div>
    <div class="row"><label style="width:120px">地址</label><input name="address" value="<?= e($campus['address'] ?? '') ?>" style="width:65%"></div>
    <div class="row"><label style="width:120px">电话</label><input name="phone" value="<?= e($campus['phone'] ?? '') ?>"></div>
    <div class="row"><label style="width:120px">状态</label><select name="status">
      <option value="1" <?= (int)($campus['status'] ?? 1) === 1 ? 'selected' : '' ?>>启用</option>
      <option value="0" <?= (int)($campus['status'] ?? 1) === 0 ? 'selected' : '' ?>>停用</option></select></div>
    <div class="row"><label style="width:120px">排序</label><input name="sort_order" type="number" value="<?= (int)($campus['sort_order'] ?? 10) ?>" style="width:100px"></div>
    <div class="row"><label style="width:120px">时段容纳人数</label><input name="class_time_max_students" type="number" min="0" value="<?= (int)($campus['class_time_max_students'] ?? 50) ?>" style="width:110px"><span class="muted">0 = 不限；保存后同步到本机构全部上课时段</span></div>
    <div style="margin-top:12px"><button type="submit">保存校区</button></div>
  </form>
</div>
<?php if ($id > 0): ?>
<div class="panel">
  <strong>校区管理员</strong>
  <form method="POST" action="<?= e($base) ?>" class="row" style="margin-top:10px"><?= Csrf::field() ?>
    <input type="hidden" name="create_admin" value="1">
    <input name="admin_username" placeholder="登录账号" required><input name="admin_real_name" placeholder="姓名" required>
    <input name="admin_phone" placeholder="手机号"><input name="admin_password" type="password" placeholder="初始密码（≥6位）" required>
    <button type="submit">添加管理员</button>
  </form>
  <table style="margin-top:12px"><thead><tr><th>账号</th><th>姓名</th><th>手机号</th><th>状态</th><th>操作</th></tr></thead><tbody>
  <?php foreach ($admins as $a): ?>
    <tr><td><?= e($a['username']) ?></td><td><?= e($a['real_name']) ?></td><td><?= e($a['phone']) ?></td>
      <td><?= (int)$a['status'] === 1 ? '启用' : '停用' ?></td><td>
      <form method="POST" action="<?= e($base) ?>"><?= Csrf::field() ?>
        <input type="hidden" name="toggle_admin" value="1"><input type="hidden" name="admin_user_id" value="<?= (int)$a['id'] ?>">
        <button type="submit" class="gray"><?= (int)$a['status'] === 1 ? '停用' : '启用' ?></button></form></td></tr>
  <?php endforeach; ?></tbody></table>
</div>
<?php endif; ?>
<?php admin_layout_footer(); ?>
