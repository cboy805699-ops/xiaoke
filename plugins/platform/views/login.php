<h1>平台管理登录</h1>
<p style="color:#666;">请使用超管账号登录控制台（迁移自旧 platform_login，账号密码与旧系统共用 platform_admins 表）。</p>
<?php if (!empty($error)): ?><p style="color:#e74a3b;"><b><?= e($error) ?></b></p><?php endif; ?>
<div style="max-width:360px;margin:40px auto;background:#fff;border:1px solid #ddd;border-radius:8px;padding:28px;">
    <form method="post" action="/v2.php?_r=platform/login">
        <?= $csrfField ?>
        <p>
            <label>账号<br>
                <input type="text" name="username" required autocomplete="username"
                       style="width:100%;box-sizing:border-box;padding:9px 10px;border:1px solid #ccc;border-radius:6px;margin-top:4px;">
            </label>
        </p>
        <p>
            <label>密码<br>
                <input type="password" name="password" required autocomplete="current-password"
                       style="width:100%;box-sizing:border-box;padding:9px 10px;border:1px solid #ccc;border-radius:6px;margin-top:4px;">
            </label>
        </p>
        <button type="submit"
                style="width:100%;padding:11px;background:#4e73df;color:#fff;border:none;border-radius:6px;font-size:15px;font-weight:700;cursor:pointer;">
            登录控制台
        </button>
    </form>
    <p style="margin-top:16px;font-size:13px;">
        <a href="<?= e(\App\Tenant\TenantResolver::legacyUrl('saas_home')) ?>" style="color:#4e73df;">← 返回官网</a>
    </p>
</div>
