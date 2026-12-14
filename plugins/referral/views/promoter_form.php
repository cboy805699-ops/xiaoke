<?php
/** @var array|null $item @var array $errors @var array $values @var string $action */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
$isEdit = $item !== null;
admin_layout_header($isEdit ? '编辑推广人' : '添加推广人', '教务', '', false);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-user-plus"></i><?= $isEdit ? '编辑推广人' : '添加推广人' ?></h1>
  <div class="xk-page-actions">
    <a class="xk-link-btn" href="<?= e($isEdit ? TenantResolver::url('/referral/promoters/detail/' . $item['id']) : TenantResolver::url('/referral/promoters')) ?>">← 返回</a>
    <?php if ($isEdit): ?>
    <a class="xk-btn xk-btn-ghost" href="<?= e(TenantResolver::url('/referral/promoters/detail/' . $item['id'])) ?>">详情</a>
    <?php endif; ?>
  </div>
</div>
<?php if ($isEdit): ?>
<div class="xk-card">
    <div class="xk-list-row">
        <div class="xk-list-main">
            <div class="xk-list-title"><?= e($item['name']) ?> <span class="xk-tag <?= (int)$item['status'] === 1 ? 'xk-tag-success' : 'xk-tag-muted' ?>"><?= (int)$item['status'] === 1 ? '启用' : '禁用' ?></span></div>
            <div class="xk-list-sub">推荐码 <?= e($item['code']) ?> ｜ 推荐 <?= (int)$item['total_referrals'] ?> 人 ｜ 佣金 ¥<?= number_format((float)$item['total_commission'], 2) ?></div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($errors !== []): ?>
<div class="xk-flash error">
    <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
</div>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>">
    <?= \App\Core\Csrf::field() ?>
    <div class="xk-card">
        <div class="xk-card-head"><strong>账号信息</strong></div>
        <div class="xk-form-row">
            <label class="xk-form-label" for="pmUser">用户名 *</label>
            <input class="xk-input" id="pmUser" type="text" name="username" required value="<?= e($values['username']) ?>" placeholder="登录用户名">
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <label class="xk-form-label" for="pmPass">密码 <?= $isEdit ? '（留空不修改）' : '*' ?></label>
            <input class="xk-input" id="pmPass" type="password" name="password"<?= $isEdit ? '' : ' required' ?> placeholder="<?= $isEdit ? '不修改请留空' : '请输入密码' ?>">
        </div>
    </div>

    <div class="xk-card" style="margin-top:14px">
        <div class="xk-card-head"><strong>基本信息</strong></div>
        <div class="xk-form-row">
            <label class="xk-form-label" for="pmName">姓名 *</label>
            <input class="xk-input" id="pmName" type="text" name="name" required value="<?= e($values['name']) ?>">
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <label class="xk-form-label" for="pmPhone">手机号</label>
            <input class="xk-input" id="pmPhone" type="text" name="phone" value="<?= e($values['phone']) ?>" placeholder="11位手机号">
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <label class="xk-form-label" for="pmCode">推荐码</label>
            <input class="xk-input" id="pmCode" type="text" name="code" value="<?= e($values['code']) ?>" placeholder="<?= $isEdit ? '推荐码' : '留空自动生成' ?>">
            <?php if (!$isEdit): ?><span class="xk-muted" style="font-size:12px">留空将自动生成唯一推荐码</span><?php endif; ?>
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <span class="xk-form-label">状态</span>
            <label><input type="radio" name="status" value="1"<?= (int)$values['status'] === 1 ? ' checked' : '' ?>> 启用</label>
            <label><input type="radio" name="status" value="0"<?= (int)$values['status'] === 0 ? ' checked' : '' ?>> 禁用</label>
        </div>
    </div>

    <div class="xk-card" style="margin-top:14px">
        <div class="xk-card-head"><strong>佣金设置</strong></div>
        <div class="xk-form-row">
            <span class="xk-form-label">佣金类型</span>
            <label><input type="radio" name="commission_type" value="1"<?= (int)$values['commission_type'] === 1 ? ' checked' : '' ?>> 固定金额</label>
            <label><input type="radio" name="commission_type" value="2"<?= (int)$values['commission_type'] === 2 ? ' checked' : '' ?>> 按比例</label>
            <label><input type="radio" name="commission_type" value="3"<?= (int)$values['commission_type'] === 3 ? ' checked' : '' ?>> 课时奖励</label>
        </div>
        <div class="xk-form-row js-commission-value" style="margin-top:12px">
            <label class="xk-form-label" for="pmValue">佣金值（元 / %）</label>
            <input class="xk-input" id="pmValue" type="number" name="commission_value" step="0.01" min="0" value="<?= e((string)$values['commission_value']) ?>">
        </div>
        <div class="xk-form-row js-commission-lessons" style="margin-top:12px">
            <label class="xk-form-label" for="pmLessons">课时奖励数</label>
            <input class="xk-input" id="pmLessons" type="number" name="commission_lessons" min="0" value="<?= (int)$values['commission_lessons'] ?>">
            <span class="xk-muted" style="font-size:12px">课时奖励类型时生效</span>
        </div>
    </div>

    <div class="xk-form-row" style="margin-top:14px">
        <button class="xk-btn xk-btn-success" type="submit">保存</button>
        <a class="xk-btn xk-btn-ghost" href="<?= e($isEdit ? TenantResolver::url('/referral/promoters/detail/' . $item['id']) : TenantResolver::url('/referral/promoters')) ?>">取消</a>
    </div>
</form>

<script>
(function () {
    function syncFields() {
        var checked = document.querySelector('input[name="commission_type"]:checked');
        var isLessons = checked && checked.value === '3';
        var valueRow = document.querySelector('.js-commission-value');
        var lessonsRow = document.querySelector('.js-commission-lessons');
        if (valueRow) valueRow.style.display = isLessons ? 'none' : 'flex';
        if (lessonsRow) lessonsRow.style.display = isLessons ? 'flex' : 'none';
    }
    document.querySelectorAll('input[name="commission_type"]').forEach(function (el) {
        el.addEventListener('change', syncFields);
    });
    syncFields();
})();
</script>
<?php admin_layout_footer(); ?>
