<?php
/**
 * 平台设置页（迁移自旧 platform/pages/admin/settings.php）：
 * 数据库备份/下载 + 微信支付/支付宝/短信/小程序配置 16 key。
 * 变量：$pageTitle,$active,$error,$success,$cfg,$backups,$dbName,$csrfField,$csrfToken
 */
require __DIR__ . '/_layout.php';
platform_layout_header($pageTitle, $active);
?>
<?php if ($error): ?><div style="background:#fdf0ef;border:1px solid #e74a3b;border-radius:8px;padding:12px 16px;color:#c0392b;margin-bottom:16px;"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div style="background:#eafaf3;border:1px solid #1cc88a;border-radius:8px;padding:12px 16px;color:#13855c;margin-bottom:16px;"><?= e($success) ?></div><?php endif; ?>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:20px;">
    <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">数据库备份</h2></div>
    <div style="padding:18px 20px;">
        <p style="margin:0 0 14px;font-size:13px;color:#64748b;line-height:1.6;">
            导出当前库「<?= e($dbName) ?>」的完整结构与数据（.sql）。文件保存在服务器
            <code style="background:#f1f5f9;padding:2px 6px;border-radius:4px;">data/backups/</code>
            （外网不可直接访问），并自动下载到本地。最多保留最近 20 份。
        </p>
        <form method="POST" action="/v2.php?_r=platform/settings" style="margin-bottom:18px;"
              onsubmit="return confirm('确认立即备份完整数据库？大库可能需要几十秒。');">
            <?= $csrfField ?>
            <input type="hidden" name="form_action" value="db_backup">
            <button type="submit" style="background:#4e73df;color:#fff;border:none;padding:9px 18px;border-radius:6px;font-size:13px;cursor:pointer;">立即备份并下载</button>
        </form>

        <?php if (empty($backups)): ?>
        <p style="margin:0;font-size:13px;color:#94a3b8;">暂无历史备份</p>
        <?php else: ?>
        <table style="width:100%;border-collapse:collapse;font-size:13px;">
            <thead><tr style="background:#f8fafc;text-align:left;">
                <th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">文件名</th>
                <th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">大小</th>
                <th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">时间</th>
                <th style="padding:8px 12px;border-bottom:1px solid #e3e8ee;">操作</th>
            </tr></thead>
            <tbody>
            <?php foreach ($backups as $b): ?>
            <tr>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><code><?= e($b['filename']) ?></code></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e(\App\Support\DatabaseBackup::formatSize((int)$b['size'])) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;"><?= e($b['mtime_text']) ?></td>
                <td style="padding:8px 12px;border-bottom:1px solid #f1f5f9;">
                    <a style="color:#4e73df;text-decoration:none;"
                       href="/v2.php?_r=platform/settings&download=<?= rawurlencode($b['filename']) ?>&_csrf=<?= rawurlencode($csrfToken) ?>">下载</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<form method="POST" action="/v2.php?_r=platform/settings">
    <input type="hidden" name="form_action" value="save_settings">
    <?= $csrfField ?>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">微信支付</h2></div>
        <div style="padding:16px 20px;">
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">AppID</label>
                <input type="text" name="wechat_pay_appid" value="<?= e($cfg['wechat_pay_appid']) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">商户号 MchID</label>
                <input type="text" name="wechat_pay_mchid" value="<?= e($cfg['wechat_pay_mchid']) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">API 密钥</label>
                <input type="text" name="wechat_pay_key" value="<?= e($cfg['wechat_pay_key']) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">回调 URL（留空使用默认）</label>
                <input type="text" name="wechat_pay_notify_url" value="<?= e($cfg['wechat_pay_notify_url']) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
        </div>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">支付宝</h2></div>
        <div style="padding:16px 20px;">
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">App ID</label>
                <input type="text" name="alipay_app_id" value="<?= e($cfg['alipay_app_id']) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">应用私钥</label>
                <textarea name="alipay_private_key" rows="4" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;font-family:monospace;"><?= e($cfg['alipay_private_key']) ?></textarea></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">支付宝公钥</label>
                <textarea name="alipay_public_key" rows="4" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;font-family:monospace;"><?= e($cfg['alipay_public_key']) ?></textarea></div>
            <div><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">回调 URL</label>
                <input type="text" name="alipay_notify_url" value="<?= e($cfg['alipay_notify_url']) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
        </div>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">短信（阿里云）</h2></div>
        <div style="padding:16px 20px;">
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">服务商</label>
                <select name="sms_provider" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;">
                    <option value="dev" <?= $cfg['sms_provider'] === 'dev' ? 'selected' : '' ?>>开发模式（仅写日志）</option>
                    <option value="aliyun" <?= $cfg['sms_provider'] === 'aliyun' ? 'selected' : '' ?>>阿里云短信</option>
                </select></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">AccessKey</label>
                <input type="text" name="sms_access_key" value="<?= e($cfg['sms_access_key']) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">AccessSecret</label>
                <input type="text" name="sms_access_secret" value="<?= e($cfg['sms_access_secret']) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">签名</label>
                <input type="text" name="sms_sign_name" value="<?= e($cfg['sms_sign_name']) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">模板 Code</label>
                <input type="text" name="sms_template_code" value="<?= e($cfg['sms_template_code']) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
        </div>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">微信小程序（总壳）</h2></div>
        <div style="padding:16px 20px;">
            <p style="margin:0 0 12px;font-size:13px;color:#64748b;">用于生成机构专属小程序码。业务仍走 H5 web-view，需在微信公众平台配置 request / business 域名。</p>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">小程序 AppID</label>
                <input type="text" name="mp_appid" value="<?= e($cfg['mp_appid']) ?>" placeholder="wx……" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">小程序 AppSecret</label>
                <input type="text" name="mp_secret" value="<?= e($cfg['mp_secret']) ?>" placeholder="请妥善保管" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">小程序码环境</label>
                <select name="mp_env_version" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;">
                    <option value="release" <?= $cfg['mp_env_version'] === 'release' ? 'selected' : '' ?>>正式版 release</option>
                    <option value="trial" <?= $cfg['mp_env_version'] === 'trial' ? 'selected' : '' ?>>体验版 trial</option>
                    <option value="develop" <?= $cfg['mp_env_version'] === 'develop' ? 'selected' : '' ?>>开发版 develop</option>
                </select></div>
        </div>
    </div>

    <button type="submit" style="background:#1cc88a;color:#fff;border:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:bold;cursor:pointer;margin-bottom:40px;">保存配置</button>
</form>
<?php platform_layout_footer();
