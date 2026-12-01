<?php /** @var array|null $item @var array $errors @var array $values @var string $action */
use App\Tenant\TenantResolver;

$isEdit = $item !== null;
?>
<h1><?= $isEdit ? '编辑推广人' : '添加推广人' ?></h1>
<?php if ($isEdit): ?>
<p style="color:#666;">
    <?= e($item['name']) ?>（<?= (int)$item['status'] === 1 ? '启用' : '禁用' ?>）
    ｜ 推荐码 <?= e($item['code']) ?>
    ｜ 推荐 <?= (int)$item['total_referrals'] ?> 人
    ｜ 佣金 ¥<?= number_format((float)$item['total_commission'], 2) ?>
    ｜ <a href="<?= e(TenantResolver::url('/referral/promoters/detail/' . $item['id'])) ?>">详情</a>
</p>
<?php endif; ?>

<?php foreach ($errors as $err): ?><p style="color:#e74a3b;"><b><?= e($err) ?></b></p><?php endforeach; ?>

<form method="post" action="<?= e($action) ?>">
    <div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
        <h3 style="margin-top:0;">账号信息</h3>
        <p><label>用户名 *<br><input type="text" name="username" required value="<?= e($values['username']) ?>" placeholder="登录用户名"></label></p>
        <p><label>密码 <?= $isEdit ? '（留空不修改）' : '*' ?><br>
            <input type="password" name="password"<?= $isEdit ? '' : ' required' ?> placeholder="<?= $isEdit ? '不修改请留空' : '请输入密码' ?>"></label></p>
    </div>

    <div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
        <h3 style="margin-top:0;">基本信息</h3>
        <p><label>姓名 *<br><input type="text" name="name" required value="<?= e($values['name']) ?>"></label></p>
        <p><label>手机号<br><input type="text" name="phone" value="<?= e($values['phone']) ?>" placeholder="11位手机号"></label></p>
        <p><label>推荐码<br><input type="text" name="code" value="<?= e($values['code']) ?>" placeholder="<?= $isEdit ? '推荐码' : '留空自动生成' ?>"></label>
        <?php if (!$isEdit): ?><br><small>留空将自动生成唯一推荐码</small><?php endif; ?></p>
        <p>
            状态：
            <label><input type="radio" name="status" value="1"<?= (int)$values['status'] === 1 ? ' checked' : '' ?>> 启用</label>
            <label><input type="radio" name="status" value="0"<?= (int)$values['status'] === 0 ? ' checked' : '' ?>> 禁用</label>
        </p>
    </div>

    <div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
        <h3 style="margin-top:0;">佣金设置</h3>
        <p>
            佣金类型：
            <label><input type="radio" name="commission_type" value="1"<?= (int)$values['commission_type'] === 1 ? ' checked' : '' ?>> 固定金额</label>
            <label><input type="radio" name="commission_type" value="2"<?= (int)$values['commission_type'] === 2 ? ' checked' : '' ?>> 按比例</label>
            <label><input type="radio" name="commission_type" value="3"<?= (int)$values['commission_type'] === 3 ? ' checked' : '' ?>> 课时奖励</label>
        </p>
        <p><label>佣金值（固定金额元 / 比例%）<br>
            <input type="number" name="commission_value" step="0.01" min="0" value="<?= e((string)$values['commission_value']) ?>"></label>
        <br><small>固定金额（元）或比例（%）</small></p>
        <p><label>课时奖励数<br>
            <input type="number" name="commission_lessons" min="0" value="<?= (int)$values['commission_lessons'] ?>"></label>
        <br><small>被推荐人缴费后奖励的课时数（课时奖励类型时生效）</small></p>
    </div>

    <p>
        <button type="submit">保存</button>
        <a href="<?= e($isEdit ? TenantResolver::url('/referral/promoters/detail/' . $item['id']) : TenantResolver::url('/referral/promoters')) ?>">取消</a>
    </p>
</form>

<script>
(function () {
    function syncFields() {
        var checked = document.querySelector('input[name="commission_type"]:checked');
        var type = checked ? checked.value : '1';
        var valueInput = document.querySelector('input[name="commission_value"]');
        var lessonsInput = document.querySelector('input[name="commission_lessons"]');
        if (valueInput && lessonsInput && valueInput.parentElement && lessonsInput.parentElement) {
            valueInput.parentElement.parentElement.style.display = type === '3' ? 'none' : 'block';
            lessonsInput.parentElement.parentElement.style.display = type === '3' ? 'block' : 'none';
        }
    }
    document.querySelectorAll('input[name="commission_type"]').forEach(function (el) {
        el.addEventListener('change', syncFields);
    });
    syncFields();
})();
</script>
