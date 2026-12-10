<?php
/**
 * DF-006：租户端「上传设置」指路存根（逐字复刻旧 pages/upload_settings.php:1-30）。
 * 机构端已取消独立上传设置，真实配置在平台后台（旧 platform/pages/admin/upload_settings.php，
 * 已迁至 plugins/platform/PlatformPlugin.php:92-93），本页仅指路，无表单、无写操作。
 */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('上传设置', '系统', '', false);
$e = 'htmlspecialchars';
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-cloud"></i>上传设置</div>
    </div>
</div>

<div class="form-card" style="margin:15px;padding:24px;background:#fff;border-radius:10px">
    <p style="margin:0 0 12px;color:#334155;line-height:1.7">
        文件存储（本地 / 七牛云 / 腾讯云）已改为<strong>平台统一设置</strong>，各机构不再单独配置。
    </p>
    <p style="margin:0;color:#64748b;font-size:13px;line-height:1.6">
        请使用平台管理员账号登录平台后台 →「上传设置」进行配置。
    </p>
    <p style="margin:16px 0 0">
        <a class="btn btn-primary" href="<?= $e(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=index'), ENT_QUOTES, 'UTF-8') ?>">返回管理首页</a>
    </p>
</div>

<?php admin_layout_footer(); ?>
