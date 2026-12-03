<?php
/**
 * 平台统一上传存储设置（迁移自旧 platform/pages/admin/upload_settings.php）：
 * 本地/七牛/腾讯 COS 三选 + 密钥加密保存（留空不修改）+ 云上传连通性测试。
 * 变量：$pageTitle,$active,$error,$success,$settings,$csrfField
 */
require __DIR__ . '/_layout.php';
platform_layout_header($pageTitle, $active);

$st = (string)($settings['storage_type'] ?? STORAGE_TYPE_LOCAL);
?>
<?php if ($error): ?><div style="background:#fdf0ef;border:1px solid #e74a3b;border-radius:8px;padding:12px 16px;color:#c0392b;margin-bottom:16px;white-space:pre-wrap;"><?= e($error) ?></div><?php endif; ?>
<?php if ($success): ?><div style="background:#eafaf3;border:1px solid #1cc88a;border-radius:8px;padding:12px 16px;color:#13855c;margin-bottom:16px;white-space:pre-wrap;"><?= e($success) ?></div><?php endif; ?>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;">
    <div style="padding:16px 20px;color:#64748b;font-size:13px;line-height:1.6;">
        此处为<strong>平台统一</strong>文件存储配置，所有机构共用。机构后台不再单独设置上传方式。<br>
        华北-河北请选择 <strong>z1</strong>。保存后请点「测试云上传」确认；若机构上传仍显示 <code>uploads/...</code>，说明云推送失败并已回退本地。
    </div>
</div>

<form method="POST" action="/v2.php?_r=platform/upload-settings">
    <?= $csrfField ?>
    <input type="hidden" name="form_action" value="save">

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">存储方式</h2></div>
        <div style="padding:14px 20px;display:flex;gap:16px;flex-wrap:wrap;">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;">
                <input type="radio" name="storage_type" value="<?= e(STORAGE_TYPE_LOCAL) ?>" <?= $st === STORAGE_TYPE_LOCAL ? 'checked' : '' ?> onchange="toggleUploadCfg()">
                本地磁盘
            </label>
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;">
                <input type="radio" name="storage_type" value="<?= e(STORAGE_TYPE_QINIU) ?>" <?= $st === STORAGE_TYPE_QINIU ? 'checked' : '' ?> onchange="toggleUploadCfg()">
                七牛云
            </label>
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;">
                <input type="radio" name="storage_type" value="<?= e(STORAGE_TYPE_TENCENT) ?>" <?= $st === STORAGE_TYPE_TENCENT ? 'checked' : '' ?> onchange="toggleUploadCfg()">
                腾讯云 COS
            </label>
        </div>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;<?= $st === STORAGE_TYPE_QINIU ? '' : 'display:none' ?>" id="qiniu_config">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">七牛云</h2></div>
        <div style="padding:16px 20px;">
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">Access Key</label>
                <input type="text" name="qiniu_access_key" value="<?= e((string)($settings['qiniu_access_key'] ?? '')) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">Secret Key（留空表示不修改）</label>
                <input type="password" name="qiniu_secret_key" value="" autocomplete="new-password" placeholder="已保存则可不填" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">Bucket</label>
                <input type="text" name="qiniu_bucket" value="<?= e((string)($settings['qiniu_bucket'] ?? '')) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">所在地（存储区域）*</label>
                <?php $qnRegion = (string)($settings['qiniu_region'] ?? 'z0'); ?>
                <select name="qiniu_region" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;">
                    <option value="z0" <?= $qnRegion === 'z0' ? 'selected' : '' ?>>华东-浙江（z0）</option>
                    <option value="cn-east-2" <?= $qnRegion === 'cn-east-2' ? 'selected' : '' ?>>华东-浙江2（cn-east-2）</option>
                    <option value="z1" <?= $qnRegion === 'z1' ? 'selected' : '' ?>>华北-河北（z1）</option>
                    <option value="z2" <?= $qnRegion === 'z2' ? 'selected' : '' ?>>华南-广东（z2）</option>
                    <option value="na0" <?= $qnRegion === 'na0' ? 'selected' : '' ?>>北美（na0）</option>
                    <option value="as0" <?= $qnRegion === 'as0' ? 'selected' : '' ?>>亚太-新加坡（as0）</option>
                </select>
                <div style="margin-top:6px;font-size:12px;color:#94a3b8;">须与七牛控制台该 Bucket 的「所在地」一致，否则上传会失败。</div>
            </div>
            <div><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">访问域名</label>
                <input type="text" name="qiniu_domain" value="<?= e((string)($settings['qiniu_domain'] ?? '')) ?>" placeholder="如 https://cdn.example.com" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
        </div>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;<?= $st === STORAGE_TYPE_TENCENT ? '' : 'display:none' ?>" id="tencent_config">
        <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">腾讯云 COS</h2></div>
        <div style="padding:16px 20px;">
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">Secret ID</label>
                <input type="text" name="tencent_secret_id" value="<?= e((string)($settings['tencent_secret_id'] ?? '')) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">Secret Key（留空表示不修改）</label>
                <input type="password" name="tencent_secret_key" value="" autocomplete="new-password" placeholder="已保存则可不填" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">Bucket</label>
                <input type="text" name="tencent_bucket" value="<?= e((string)($settings['tencent_bucket'] ?? '')) ?>" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">所在地（Region）*</label>
                <input type="text" name="tencent_region" value="<?= e((string)($settings['tencent_region'] ?? '')) ?>" placeholder="如 ap-guangzhou、ap-shanghai" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;">
                <div style="margin-top:6px;font-size:12px;color:#94a3b8;">与 COS 控制台存储桶所属地域一致。</div></div>
            <div><label style="display:block;font-size:13px;color:#4a5866;margin-bottom:4px;">访问域名</label>
                <input type="text" name="tencent_domain" value="<?= e((string)($settings['tencent_domain'] ?? '')) ?>" placeholder="如 https://cdn.example.com" style="width:100%;box-sizing:border-box;padding:9px;border:1px solid #d6dde5;border-radius:6px;"></div>
        </div>
    </div>

    <div style="margin-bottom:24px;">
        <button type="submit" style="background:#1cc88a;color:#fff;border:none;padding:10px 24px;border-radius:6px;font-size:14px;font-weight:bold;cursor:pointer;">保存</button>
    </div>
</form>

<?php if ($st === STORAGE_TYPE_QINIU || $st === STORAGE_TYPE_TENCENT): ?>
<form method="POST" action="/v2.php?_r=platform/upload-settings" style="margin-bottom:40px;">
    <?= $csrfField ?>
    <input type="hidden" name="form_action" value="test_upload">
    <button type="submit" style="background:#fff;color:#4a5866;border:1px solid #d6dde5;padding:9px 18px;border-radius:6px;font-size:13px;cursor:pointer;">测试云上传</button>
    <a href="/v2.php?_r=platform/cloud-migrate" style="display:inline-block;margin-left:12px;background:#fff;color:#4e73df;border:1px solid #d6dde5;padding:9px 18px;border-radius:6px;font-size:13px;text-decoration:none;">存量文件迁移到云</a>
</form>
<?php endif; ?>

<script>
function toggleUploadCfg() {
  var v = document.querySelector('input[name="storage_type"]:checked').value;
  document.getElementById('qiniu_config').style.display = v === '<?= e(STORAGE_TYPE_QINIU) ?>' ? '' : 'none';
  document.getElementById('tencent_config').style.display = v === '<?= e(STORAGE_TYPE_TENCENT) ?>' ? '' : 'none';
}
</script>
<?php platform_layout_footer();
