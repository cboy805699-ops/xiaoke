<?php
/**
 * 官网注册页（迁移自旧 platform/pages/website/register.php）：
 * 手机号 + 密码 + 机构名 + 套餐单选（+ 短信验证码，仅 smsEnabled 时），
 * POST 提交至本页，成功态展示机构 slug 与登录引导。
 * 变量：$pageTitle, $plans, $planCode, $error, $success, $slug, $smsEnabled, $csrfField
 */
require __DIR__ . '/_site.php';
site_header($pageTitle);
?>
<section style="max-width:680px;margin:0 auto;padding:40px 20px;">
    <h1 style="text-align:center;font-size:26px;margin:0 0 8px;">注册开通机构</h1>
    <p style="text-align:center;color:#6b7a8c;margin:0 0 28px;font-size:14px;">注册即享 14 天全功能免费试用</p>

    <?php if ($success !== ''): ?>
    <div style="background:#eafaf3;border:1px solid #1cc88a;border-radius:8px;padding:24px;text-align:center;margin-bottom:20px;">
        <div style="font-size:34px;">🎉</div>
        <h2 style="margin:10px 0 8px;font-size:18px;color:#13855c;"><?= e($success) ?></h2>
        <?php if ($slug !== ''): ?>
        <p style="margin:0 0 6px;font-size:14px;color:#4a5866;">机构标识：<code style="background:#fff;padding:2px 8px;border-radius:4px;border:1px solid #e3e8ee;"><?= e($slug) ?></code></p>
        <?php endif; ?>
        <a href="<?= e(\App\Tenant\TenantResolver::legacyUrl('login')) ?>"
           style="display:inline-block;margin-top:12px;background:#1cc88a;color:#fff;padding:10px 28px;border-radius:6px;text-decoration:none;font-weight:bold;">前往机构后台登录</a>
    </div>
    <?php else: ?>

    <?php if ($error !== ''): ?>
    <div style="background:#fdf0ef;border:1px solid #e74a3b;border-radius:8px;padding:12px 16px;color:#c0392b;font-size:14px;margin-bottom:16px;">
        <?= e($error) ?>
    </div>
    <?php endif; ?>

    <form method="post" action="/v2.php?_r=platform/site/register"
          style="border:1px solid #e3e8ee;border-radius:10px;padding:28px;">
        <?= $csrfField /*Csrf::field() 输出的隐藏域，含转义后的 token*/ ?>
        <div style="margin-bottom:16px;">
            <label style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;">手机号（登录账号）</label>
            <input type="tel" name="phone" required maxlength="11" placeholder="11 位手机号"
                   style="width:100%;box-sizing:border-box;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;">
        </div>
        <?php if ($smsEnabled): ?>
        <div style="margin-bottom:16px;">
            <label style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;">短信验证码</label>
            <div style="display:flex;gap:10px;">
                <input type="text" name="sms_code" required maxlength="6" placeholder="6 位验证码"
                       style="flex:1;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;">
                <button type="button" id="smsBtn"
                        style="white-space:nowrap;padding:10px 16px;border:1px solid #1cc88a;color:#1cc88a;background:#fff;border-radius:6px;font-size:13px;cursor:pointer;">获取验证码</button>
            </div>
        </div>
        <?php endif; ?>
        <div style="margin-bottom:16px;">
            <label style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;">登录密码</label>
            <input type="password" name="password" required minlength="6" placeholder="至少 6 位"
                   style="width:100%;box-sizing:border-box;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;">
        </div>
        <div style="margin-bottom:20px;">
            <label style="display:block;font-size:13px;color:#4a5866;margin-bottom:6px;">机构名称</label>
            <input type="text" name="org_name" required maxlength="50" placeholder="如：百佳艺术培训中心"
                   style="width:100%;box-sizing:border-box;padding:10px;border:1px solid #d6dde5;border-radius:6px;font-size:14px;">
        </div>
        <div style="margin-bottom:20px;">
            <div style="font-size:13px;color:#4a5866;margin-bottom:8px;">选择套餐</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;">
                <?php foreach ($plans as $p): ?>
                <label style="display:block;border:1px solid <?= $p['code'] === $planCode ? '#1cc88a;background:#eafaf3' : '#d6dde5' ?>;border-radius:8px;padding:12px;cursor:pointer;font-size:13px;">
                    <input type="radio" name="plan" value="<?= e($p['code']) ?>" <?= $p['code'] === $planCode ? 'checked' : '' ?>
                           style="margin-right:6px;vertical-align:middle;">
                    <strong><?= e($p['name']) ?></strong>
                    <div style="margin-top:4px;color:#6b7a8c;">¥<?= (int)$p['price_monthly'] ?>/月 · 年付 ¥<?= (int)$p['price_yearly'] ?></div>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
        <button type="submit"
                style="width:100%;background:#1cc88a;color:#fff;border:none;padding:12px;border-radius:6px;font-size:15px;font-weight:bold;cursor:pointer;">注册开通</button>
        <p style="text-align:center;font-size:12px;color:#6b7a8c;margin:14px 0 0;">
            已有账号？<a href="<?= e(\App\Tenant\TenantResolver::legacyUrl('login')) ?>" style="color:#1cc88a;text-decoration:none;">直接登录</a>
        </p>
    </form>
    <?php endif; ?>
</section>

<?php if ($smsEnabled && $success === ''): ?>
<script>
(function () {
    var btn = document.getElementById('smsBtn');
    if (!btn) return;
    var timer = null;
    btn.addEventListener('click', function () {
        var phone = (document.querySelector('input[name="phone"]') || {}).value || '';
        if (!/^1\d{10}$/.test(phone)) { alert('请先输入正确的手机号'); return; }
        btn.disabled = true; btn.textContent = '发送中…';
        fetch('/v2.php?_r=platform/site/sms-send', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'phone=' + encodeURIComponent(phone)
        }).then(function (r) { return r.json(); }).then(function (d) {
            alert(d.message || (d.success ? '发送成功' : '发送失败'));
            var left = 60;
            timer = setInterval(function () {
                left--; btn.textContent = left + ' 秒后重发';
                if (left <= 0) { clearInterval(timer); btn.disabled = false; btn.textContent = '获取验证码'; }
            }, 1000);
        }).catch(function () {
            btn.disabled = false; btn.textContent = '获取验证码';
        });
    });
})();
</script>
<?php endif; ?>
<?php site_footer();
