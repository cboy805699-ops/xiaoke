<?php
/**
 * 官网订阅续费/升级支付页（迁移自旧 platform/pages/website/checkout.php）：
 * 套餐/周期选择 + 短信验证（smsEnabled 时）+ 微信 NATIVE 二维码 / 支付宝跳转 + 开发环境模拟支付。
 * 变量：$pageTitle,$error,$success,$payResult,$tenant,$tenantSlug,$plan,$planCode,$period,
 *       $amount,$returnAction,$returnUrl,$isUpgrade,$smsEnabled,$csrfField
 */
use App\Payment\PaymentService;

require __DIR__ . '/_site.php';
site_header($pageTitle);
?>
<section style="max-width:680px;margin:0 auto;padding:40px 20px;">
    <h1 style="text-align:center;font-size:26px;margin:0 0 8px;"><?= e($isUpgrade ? '升级套餐' : '订阅续费') ?></h1>
    <?php if ($tenant): ?>
    <p style="text-align:center;color:#6b7a8c;margin:0 0 28px;font-size:14px;">
        机构：<?= e($tenant['name']) ?>（<?= e($tenant['slug']) ?>）
        <?php if (!empty($tenant['expires_at'])): ?>
        · 当前到期：<?= e($tenant['expires_at']) ?>
        <?php endif; ?>
    </p>
    <?php else: ?>
    <p style="text-align:center;color:#6b7a8c;margin:0 0 28px;font-size:14px;">续费/升级订阅</p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
    <div style="background:#fdf0ef;border:1px solid #e74a3b;border-radius:8px;padding:12px 16px;color:#c0392b;font-size:14px;margin-bottom:16px;">
        <?= e($error) ?>
    </div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
    <div style="background:#eafaf3;border:1px solid #1cc88a;border-radius:8px;padding:24px;text-align:center;margin-bottom:20px;">
        <div style="font-size:34px;">✅</div>
        <h2 style="margin:10px 0 8px;font-size:18px;color:#13855c;"><?= e($success) ?></h2>
        <a href="<?= e($returnUrl) ?>"
           style="display:inline-block;margin-top:12px;background:#1cc88a;color:#fff;padding:10px 28px;border-radius:6px;text-decoration:none;font-weight:bold;">
            <?= e($isUpgrade ? '立即使用该功能' : '去登录业务系统') ?>
        </a>
    </div>

    <?php elseif (is_array($payResult) && !empty($payResult['success'])): ?>
    <div style="border:1px solid #e3e8ee;border-radius:10px;padding:28px;text-align:center;">
        <div style="background:#eafaf3;border:1px solid #1cc88a;border-radius:8px;padding:10px 16px;color:#13855c;font-size:14px;margin-bottom:20px;">
            订单已创建：<?= e((string)($payResult['order_no'] ?? '')) ?>
        </div>
        <?php if (($payResult['mode'] ?? '') === 'native' && !empty($payResult['code_url'])): ?>
        <p style="font-size:14px;color:#4a5866;margin:0 0 12px;">请使用微信扫码支付：</p>
        <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&amp;data=<?= urlencode((string)$payResult['code_url']) ?>"
             alt="微信支付二维码" width="200" height="200"
             style="border:1px solid #e3e8ee;border-radius:8px;">
        <?php elseif (($payResult['mode'] ?? '') === 'redirect' && !empty($payResult['pay_url'])): ?>
        <a href="<?= e((string)$payResult['pay_url']) ?>"
           style="display:inline-block;background:#1677ff;color:#fff;padding:10px 28px;border-radius:6px;text-decoration:none;font-weight:bold;">前往支付宝支付</a>
        <?php else: ?>
        <p style="font-size:14px;color:#4a5866;"><?= e((string)($payResult['message'] ?? '请完成支付')) ?></p>
        <?php endif; ?>

        <?php if (getenv('APP_DEBUG') === '1' || getenv('APP_ENV') === 'development'): ?>
        <form method="post" action="<?= e(\App\Tenant\TenantResolver::url('platform/site/checkout')) ?>" style="margin-top:20px;">
            <?= $csrfField ?>
            <input type="hidden" name="order_no" value="<?= e((string)($payResult['order_no'] ?? '')) ?>">
            <input type="hidden" name="tenant" value="<?= e($tenantSlug) ?>">
            <input type="hidden" name="plan" value="<?= e($planCode) ?>">
            <input type="hidden" name="period" value="<?= e($period) ?>">
            <input type="hidden" name="from" value="<?= e($returnAction) ?>">
            <button type="submit" name="simulate_pay" value="1"
                    style="width:100%;background:#858796;color:#fff;border:none;padding:10px;border-radius:6px;font-size:14px;cursor:pointer;">
                模拟支付（开发环境）
            </button>
        </form>
        <?php endif; ?>
    </div>

    <?php else: ?>
    <?php if (!$tenant): ?>
    <div style="background:#fdf0ef;border:1px solid #e74a3b;border-radius:8px;padding:12px 16px;color:#c0392b;font-size:14px;margin-bottom:16px;">
        请通过有效链接访问（需带 tenant 参数）
    </div>
    <?php else: ?>
    <form method="post" action="<?= e(\App\Tenant\TenantResolver::url('platform/site/checkout')) ?>"
          style="border:1px solid #e3e8ee;border-radius:10px;padding:28px;">
        <?= $csrfField ?>
        <input type="hidden" name="tenant" value="<?= e($tenantSlug) ?>">
        <input type="hidden" name="plan" value="<?= e($planCode) ?>">
        <input type="hidden" name="from" value="<?= e($returnAction) ?>">
        <div style="margin-bottom:16px;">
            <label style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;"><?= e($isUpgrade ? '升级至' : '套餐') ?></label>
            <select disabled style="width:100%;box-sizing:border-box;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;background:#f6f8fa;">
                <option><?= e($plan['name'] ?? '') ?> — ¥<?= number_format($amount, 2) ?>/<?= $period === 'yearly' ? '年' : '月' ?></option>
            </select>
        </div>
        <div style="margin-bottom:16px;">
            <label style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;">计费周期</label>
            <select name="period" style="width:100%;box-sizing:border-box;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;">
                <option value="monthly" <?= $period === 'monthly' ? 'selected' : '' ?>>月付 ¥<?= (int)($plan['price_monthly'] ?? 0) ?></option>
                <option value="yearly" <?= $period === 'yearly' ? 'selected' : '' ?>>年付 ¥<?= (int)($plan['price_yearly'] ?? 0) ?></option>
            </select>
        </div>
        <?php if ($smsEnabled): ?>
        <div style="margin-bottom:16px;">
            <label style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;">注册手机号</label>
            <input type="tel" name="phone" required maxlength="11" placeholder="平台注册手机号"
                   style="width:100%;box-sizing:border-box;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;">
        </div>
        <div style="margin-bottom:16px;">
            <label style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;">短信验证码</label>
            <div style="display:flex;gap:10px;">
                <input type="text" name="sms_code" required maxlength="6" placeholder="6 位验证码"
                       style="flex:1;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;">
                <button type="button" id="smsBtn"
                        style="white-space:nowrap;padding:10px 16px;border:1px solid #1cc88a;color:#1cc88a;background:#fff;border-radius:6px;font-size:13px;cursor:pointer;">获取验证码</button>
            </div>
        </div>
        <?php else: ?>
        <p style="font-size:13px;color:#6b7a8c;margin:0 0 16px;">短信验证未开启，将使用机构管理员账号直接创建续费订单。</p>
        <?php endif; ?>
        <div style="margin-bottom:20px;">
            <label style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;">支付方式</label>
            <select name="pay_method" style="width:100%;box-sizing:border-box;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;">
                <option value="wechat">微信支付</option>
                <option value="alipay">支付宝</option>
            </select>
        </div>
        <button type="submit" name="create_order" value="1"
                style="width:100%;background:#1cc88a;color:#fff;border:none;padding:12px;border-radius:6px;font-size:15px;font-weight:bold;cursor:pointer;">
            <?= e($isUpgrade ? '确认升级并支付' : '确认并支付') ?>
        </button>
    </form>
    <?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($smsEnabled && $success === '' && (!is_array($payResult) || empty($payResult['success']))): ?>
<script>
(function () {
    var btn = document.getElementById('smsBtn');
    if (!btn) return;
    var timer = null;
    btn.addEventListener('click', function () {
        var phone = (document.querySelector('input[name="phone"]') || {}).value || '';
        if (!/^1\d{10}$/.test(phone)) { alert('请先填写手机号'); return; }
        btn.disabled = true; btn.textContent = '发送中…';
        var fd = new FormData();
        fd.append('phone', phone);
        fd.append('purpose', 'renew');
        fetch('/v2.php?_r=platform/site/sms-send', { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.debug_code) {
                    alert('开发模式验证码：' + d.debug_code);
                } else {
                    alert(d.message || (d.success ? '已发送' : '发送失败'));
                }
                if (!d.success) { btn.disabled = false; btn.textContent = '获取验证码'; return; }
                var left = 60;
                timer = setInterval(function () {
                    left--; btn.textContent = left + ' 秒后重发';
                    if (left <= 0) { clearInterval(timer); btn.disabled = false; btn.textContent = '获取验证码'; }
                }, 1000);
            })
            .catch(function () { btn.disabled = false; btn.textContent = '获取验证码'; alert('网络错误'); });
    });
})();
</script>
<?php endif; ?>
<?php site_footer();
