<?php
/** 添加/编辑老师（旧 pages/teacher_edit.php） */
/** @var array|null $teacher */
/** @var string $error */
/** @var array|null $flash */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header($teacher ? '编辑老师' : '添加老师', '系统',
    \App\Tenant\TenantResolver::url('system/teachers'));
admin_layout_flash($flash);
if ($error !== ''): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
<div class="panel" style="max-width:620px">
  <form method="POST">
    <?= Csrf::field() ?>
    <div class="row"><label style="width:100px">用户名 <b style="color:red">*</b></label>
      <?php if ($teacher): ?><input value="<?= e($teacher['username']) ?>" readonly><input type="hidden" name="username" value="<?= e($teacher['username']) ?>">
      <?php else: ?><input name="username" required placeholder="登录账号"><?php endif; ?></div>
    <div class="row"><label style="width:100px">真实姓名 <b style="color:red">*</b></label><input name="real_name" value="<?= e($teacher['real_name'] ?? '') ?>" required></div>
    <div class="row"><label style="width:100px">密码</label><input type="password" name="password" placeholder="<?= $teacher ? '留空不改' : '初始密码' ?>" <?= $teacher ? '' : 'required' ?>></div>
    <div class="row"><label style="width:100px">确认密码</label><input type="password" name="password_confirm" placeholder="再次输入密码"></div>
    <div class="row"><label style="width:100px">手机号</label><input name="phone" value="<?= e($teacher['phone'] ?? '') ?>" placeholder="11 位手机号"></div>
    <div class="row"><label style="width:100px">邮箱</label><input name="email" value="<?= e($teacher['email'] ?? '') ?>"></div>
    <div class="row"><label style="width:100px">状态</label><select name="status">
      <option value="1" <?= (int)($teacher['status'] ?? 1) === 1 ? 'selected' : '' ?>>启用</option>
      <option value="0" <?= (int)($teacher['status'] ?? 1) === 0 ? 'selected' : '' ?>>停用</option></select></div>
    <button type="submit">保存</button>
  </form>
</div>
<?php admin_layout_footer(); ?>
