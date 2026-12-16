<?php
/** 类别添加/编辑（2026-12-16 新功能）：沿用老师编辑 te-* 白卡表单。 */
/** @var array|null $category @var string $error @var array|null $flash */
use App\Core\Csrf;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$backUrl = TenantResolver::url('system/categories');
admin_layout_header($category ? '编辑类别' : '添加类别', '系统', '', false, '/assets/portal/css/pages/teacher_edit.css?v=1');
admin_layout_flash($flash);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-tag"></i><?= e($category ? '编辑类别' : '添加类别') ?></h1>
  <div class="xk-page-actions">
    <a href="<?= e($backUrl) ?>" class="xk-btn xk-btn-ghost xk-btn-sm"><i class="fa-solid fa-arrow-left"></i> 返回</a>
  </div>
</div>

<div class="te-page">
    <?php if ($error !== ''): ?>
    <div class="te-alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <?= Csrf::field() ?>
        <div class="te-card">
            <div class="te-card-title">
                <span>类别信息</span>
                <?php if ($category): ?>
                <span class="te-badge<?= (int)($category['status'] ?? 1) === 1 ? '' : ' is-off' ?>">
                    <?= (int)($category['status'] ?? 1) === 1 ? '启用中' : '已停用' ?>
                </span>
                <?php else: ?>
                <span class="te-badge">新建</span>
                <?php endif; ?>
            </div>

            <div class="te-field">
                <label class="te-label" for="cat_name">类别名称 *</label>
                <input type="text" class="te-input" id="cat_name" name="name" value="<?= e((string)($category['name'] ?? '')) ?>" placeholder="如：书法 / 美术 / 音乐" required maxlength="50">
            </div>

            <div class="te-field">
                <label class="te-label" for="cat_sort">排序（越小越靠前）</label>
                <input type="number" class="te-input" id="cat_sort" name="sort_order" value="<?= (int)($category['sort_order'] ?? 0) ?>">
            </div>

            <div class="te-field">
                <label class="te-label" for="cat_status">状态</label>
                <select class="te-select" id="cat_status" name="status">
                    <option value="1" <?= (int)($category['status'] ?? 1) === 1 ? 'selected' : '' ?>>启用</option>
                    <option value="0" <?= (int)($category['status'] ?? 1) === 0 ? 'selected' : '' ?>>停用</option>
                </select>
                <span class="te-hint">停用后新建老师/课程不再可选，历史归属仍显示</span>
            </div>
        </div>

        <div class="te-footer">
            <a href="<?= e($backUrl) ?>" class="te-btn-back">返回</a>
            <button type="submit" class="te-btn-save"><i class="fa-solid fa-check"></i> 保存</button>
        </div>
    </form>
</div>
<?php admin_layout_footer(); ?>
