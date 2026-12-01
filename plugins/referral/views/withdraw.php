<?php /** @var float $balance @var bool $cashMode @var string $error @var string $realName @var array $old */
use App\Tenant\TenantResolver;
?>
<h1>申请提现</h1>
<p><a href="<?= e(TenantResolver::url('/referral/withdraw-list')) ?>">我的提现</a> ｜ <a href="<?= e(TenantResolver::url('/referral/commissions')) ?>">奖励明细</a></p>

<?php if ($error !== ''): ?><p style="color:#e74a3b;"><b><?= e($error) ?></b></p><?php endif; ?>

<div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
    <div style="color:#666;">可提现余额</div>
    <div style="font-size:28px;font-weight:700;color:#1cc88a;">¥<?= number_format($balance, 2) ?></div>
    <p style="color:#888;font-size:13px;">线下转账：提交申请 → 管理员审核 → 线下打款 → 上传凭证完结。申请提交后金额会先冻结，拒绝时退回余额。</p>
</div>

<?php if (!$cashMode): ?>
<p style="color:#f6c23e;">当前佣金为课时奖励模式，无法申请现金提现。</p>
<?php else: ?>
<form method="post" action="<?= e(TenantResolver::url('/referral/withdraw')) ?>">
    <p>
        <label>提现金额（元）*<br>
            <input type="number" name="amount" step="0.01" min="1" max="<?= e((string)$balance) ?>" required value="<?= e($old['amount']) ?>">
        </label>
    </p>
    <p>
        <label>收款方式 *<br>
            <select name="payee_channel" required>
                <?php foreach (['支付宝', '微信', '银行卡', '其他'] as $opt): ?>
                <option value="<?= e($opt) ?>"<?= $old['payee_channel'] === $opt || ($old['payee_channel'] === '' && $opt === '支付宝') ? ' selected' : '' ?>><?= e($opt) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </p>
    <p>
        <label>收款人姓名 *<br>
            <input type="text" name="payee_name" maxlength="50" required value="<?= e($old['payee_name'] !== '' ? $old['payee_name'] : $realName) ?>">
        </label>
    </p>
    <p>
        <label>收款账号 *<br>
            <input type="text" name="payee_account" maxlength="100" required placeholder="手机号 / 账号 / 银行卡号" value="<?= e($old['payee_account']) ?>">
        </label>
    </p>
    <p>
        <label>备注<br>
            <textarea name="apply_remark" maxlength="255" rows="2"><?= e($old['apply_remark']) ?></textarea>
        </label>
    </p>
    <p><button type="submit">提交提现申请</button></p>
</form>
<?php endif; ?>
