<?php
/** @var float $balance @var bool $cashMode @var string $error @var string $realName @var array $old */
use App\Tenant\TenantResolver;

require __DIR__ . '/../../portal/views/_layout.php';
portal_layout_header('申请提现', 'page-referral', '/assets/portal/css/referral-pages.css?v=20261207');
?>
<div class="rf-page">
    <section class="rf-hero">
        <div class="rf-hero-label"><i class="fa-solid fa-money-bill-transfer"></i> 可提现余额</div>
        <div class="rf-hero-value">¥<?= number_format($balance, 2) ?></div>
        <div class="rf-hero-sub">线下转账：提交申请 → 管理员审核 → 线下打款 → 上传凭证完结。申请提交后金额会先冻结，拒绝时退回余额。</div>
        <div class="rf-actions">
            <a class="rf-btn rf-btn-ghost" href="<?= e(TenantResolver::url('/referral/withdraw-list')) ?>">我的提现</a>
            <a class="rf-btn rf-btn-ghost" href="<?= e(TenantResolver::url('/referral/commissions')) ?>">奖励明细</a>
        </div>
    </section>

    <section class="rf-section">
        <?php if ($error !== ''): ?>
        <div class="rf-alert"><i class="fa-solid fa-circle-exclamation"></i> <?= e($error) ?></div>
        <?php endif; ?>

        <?php if (!$cashMode): ?>
        <div class="rf-card rf-empty"><i class="fa-regular fa-clock"></i><p>当前佣金为课时奖励模式，无法申请现金提现。</p></div>
        <?php else: ?>
        <h2 class="rf-section-title"><i class="fa-solid fa-file-signature"></i> 提现信息</h2>
        <form class="rf-card rf-form" method="post" action="<?= e(TenantResolver::url('/referral/withdraw')) ?>">
            <label class="rf-field">
                <span>提现金额（元）*</span>
                <input class="rf-input" type="number" name="amount" step="0.01" min="1" max="<?= e((string)$balance) ?>" required value="<?= e($old['amount']) ?>">
            </label>
            <label class="rf-field">
                <span>收款方式 *</span>
                <select class="rf-input" name="payee_channel" required>
                    <?php foreach (['支付宝', '微信', '银行卡', '其他'] as $opt): ?>
                    <option value="<?= e($opt) ?>"<?= $old['payee_channel'] === $opt || ($old['payee_channel'] === '' && $opt === '支付宝') ? ' selected' : '' ?>><?= e($opt) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="rf-field">
                <span>收款人姓名 *</span>
                <input class="rf-input" type="text" name="payee_name" maxlength="50" required value="<?= e($old['payee_name'] !== '' ? $old['payee_name'] : $realName) ?>">
            </label>
            <label class="rf-field">
                <span>收款账号 *</span>
                <input class="rf-input" type="text" name="payee_account" maxlength="100" required placeholder="手机号 / 账号 / 银行卡号" value="<?= e($old['payee_account']) ?>">
            </label>
            <label class="rf-field">
                <span>备注</span>
                <textarea class="rf-input" name="apply_remark" maxlength="255" rows="2"><?= e($old['apply_remark']) ?></textarea>
            </label>
            <button class="rf-btn rf-btn-block" type="submit">提交提现申请</button>
        </form>
        <?php endif; ?>
    </section>
</div>
<?php portal_layout_footer('referral'); ?>
