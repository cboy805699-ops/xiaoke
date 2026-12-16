<?php
/** 添加/编辑老师（旧 pages/teacher_edit.php:96-189；R3-5 长尾视觉还原：te-* 白卡表单）。
 *  功能契约不变：POST 回当前路由（system/teachers/edit[/id]，与旧版同页提交一致；
 *  username/real_name/password/password_confirm/phone/email/status + CSRF），
 *  编辑态用户名只读；页级 CSS 拷贝至 assets/portal/css/pages/。 */
/** @var array|null $teacher */
/** @var string $error */
/** @var array|null $flash */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$backUrl = \App\Tenant\TenantResolver::url('system/teachers');
admin_layout_header($teacher ? '编辑老师' : '添加老师', '系统', '', false, '/assets/portal/css/pages/teacher_edit.css?v=1');
admin_layout_flash($flash);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-user-tie"></i><?= e($teacher ? '编辑老师' : '添加老师') ?></h1>
  <div class="xk-page-actions">
    <a href="<?= e($backUrl) ?>" class="xk-btn xk-btn-ghost xk-btn-sm"><i class="fa-solid fa-arrow-left"></i> 返回</a>
  </div>
</div>

<div class="te-page">
    <?php if ($error !== ''): ?>
    <div class="te-alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="teacherForm">
        <?= Csrf::field() ?>
        <div class="te-card">
            <div class="te-card-title">
                <span>老师信息</span>
                <?php if ($teacher): ?>
                <span class="te-badge<?= (int)($teacher['status'] ?? 1) === 1 ? '' : ' is-off' ?>">
                    <?= (int)($teacher['status'] ?? 1) === 1 ? '启用中' : '已禁用' ?>
                </span>
                <?php else: ?>
                <span class="te-badge">新建</span>
                <?php endif; ?>
            </div>

            <?php if ($teacher): ?>
            <div class="te-field">
                <label class="te-label">用户名</label>
                <div class="te-readonly"><?= e((string)$teacher['username']) ?></div>
                <input type="hidden" name="username" value="<?= e((string)$teacher['username']) ?>">
                <span class="te-hint">用户名不可修改</span>
            </div>
            <?php else: ?>
            <div class="te-field">
                <label class="te-label" for="te_username">用户名 *</label>
                <input type="text" class="te-input" id="te_username" name="username" placeholder="请输入用户名" required>
            </div>
            <?php endif; ?>

            <div class="te-field">
                <label class="te-label" for="te_name">真实姓名 *</label>
                <input type="text" class="te-input" id="te_name" name="real_name" value="<?= e((string)($teacher['real_name'] ?? '')) ?>" placeholder="请输入真实姓名" required>
            </div>

            <div class="te-field">
                <label class="te-label" for="te_phone">手机号码</label>
                <input type="tel" class="te-input" id="te_phone" name="phone" value="<?= e((string)($teacher['phone'] ?? '')) ?>" placeholder="请输入手机号码">
            </div>

            <div class="te-field">
                <label class="te-label" for="te_email">邮箱</label>
                <input type="email" class="te-input" id="te_email" name="email" value="<?= e((string)($teacher['email'] ?? '')) ?>" placeholder="请输入邮箱">
            </div>

            <?php if (!$teacher): ?>
            <div class="te-field">
                <label class="te-label" for="te_password">初始密码 *</label>
                <input type="password" class="te-input" id="te_password" name="password" placeholder="请输入初始密码" required>
            </div>
            <div class="te-field">
                <label class="te-label" for="te_password2">确认密码 *</label>
                <input type="password" class="te-input" id="te_password2" name="password_confirm" placeholder="请再次输入密码" required>
            </div>
            <?php else: ?>
            <div class="te-field">
                <label class="te-label" for="te_password">新密码</label>
                <input type="password" class="te-input" id="te_password" name="password" placeholder="留空则不修改">
            </div>
            <div class="te-field">
                <label class="te-label" for="te_password2">确认密码</label>
                <input type="password" class="te-input" id="te_password2" name="password_confirm" placeholder="请再次输入新密码">
            </div>
            <?php endif; ?>

            <div class="te-field">
                <label class="te-label" for="te_category">任教类别</label>
                <select class="te-select" id="te_category" name="category_id">
                    <option value="0"<?= (int)($teacher['category_id'] ?? 0) === 0 ? ' selected' : '' ?>>未分类</option>
                    <?php foreach (($categoryOptions ?? []) as $c): ?>
                    <option value="<?= (int)$c['id'] ?>"<?= (int)($teacher['category_id'] ?? 0) === (int)$c['id'] ? ' selected' : '' ?>><?= e((string)$c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="te-field">
                <label class="te-label" for="te_status">状态</label>
                <select class="te-select" id="te_status" name="status">
                    <option value="1" <?= (int)($teacher['status'] ?? 1) === 1 ? 'selected' : '' ?>>启用</option>
                    <option value="0" <?= (int)($teacher['status'] ?? 1) === 0 ? 'selected' : '' ?>>禁用</option>
                </select>
            </div>
        </div>

        <div class="te-footer">
            <a href="<?= e($backUrl) ?>" class="te-btn-back">返回</a>
            <button type="submit" class="te-btn-save"><i class="fa-solid fa-check"></i> 保存</button>
        </div>
    </form>
</div>
<?php admin_layout_footer(); ?>
