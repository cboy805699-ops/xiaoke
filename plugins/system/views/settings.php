<?php
/** 系统设置（旧 pages/system_settings.php:97-247；R3-5 长尾视觉还原：
 *  setting-card 基础设置 + share-layout 登录地址/小程序入口双卡 + share-qr-box 码卡）。
 *  功能契约不变：settings-form POST（site_name/footer_copyright/site_logo/remove_logo + CSRF）、
 *  皮肤卡（skin/save POST）为新增功能原样保留、复制/下载二维码 JS 等价移植。
 *  差异备案：页头保存按钮沿用 xk-page-head（form="settings-form"）；页级 CSS 拷贝至
 *  assets/portal/css/pages/system_settings.css（剔除与 admin 顶栏冲突的 .header 规则）。 */
/** @var array $info @var array|null $flash */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('系统设置', '系统', '', false, '/assets/portal/css/pages/system_settings.css?v=pages-1');
admin_layout_flash($flash);
$e = 'htmlspecialchars';
$orgName = (string)$info['tenant_name'];
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-gear"></i>系统设置</h1>
  <div class="xk-page-actions"><button type="submit" form="settings-form" class="xk-btn xk-btn-primary xk-btn-sm"><i class="fa-solid fa-floppy-disk"></i> 保存</button></div>
</div>

<form id="settings-form" method="POST" enctype="multipart/form-data">
    <?= Csrf::field() ?>
    <div class="setting-card">
        <div class="setting-title">基础设置</div>
        <div class="setting-item">
            <label class="setting-label" for="site_name">网站名称</label>
            <input type="text" name="site_name" id="site_name" class="setting-input"
                   value="<?= $e((string)$info['site_name']) ?>"
                   placeholder="例如：XX学校管理系统" required>
            <div class="setting-hint">显示在浏览器标签页、登录页页头和系统内部页头</div>
        </div>
        <div class="setting-item">
            <label class="setting-label">机构 LOGO</label>
            <?php if ((string)$info['site_logo'] !== ''): ?>
            <div class="site-logo-preview">
                <img src="<?= $e((string)$info['site_logo']) ?>" alt="当前 LOGO" id="siteLogoPreview">
            </div>
            <?php else: ?>
            <div class="site-logo-preview" id="siteLogoPreviewWrap" style="display:none">
                <img src="" alt="预览" id="siteLogoPreview">
            </div>
            <?php endif; ?>
            <input type="file" name="site_logo" id="site_logo" accept="image/jpeg,image/png,image/gif,image/webp"
                   class="setting-input" style="height:auto;padding:8px 12px">
            <div class="setting-hint">建议正方形 PNG/JPG，显示在页头与分享二维码中心。上传后点右上角「保存」。</div>
            <?php if ((string)$info['site_logo'] !== ''): ?>
            <label class="setting-hint" style="display:flex;align-items:center;gap:6px;margin-top:8px;cursor:pointer">
                <input type="checkbox" name="remove_logo" value="1"> 清除当前 LOGO
            </label>
            <?php endif; ?>
        </div>
        <div class="setting-item">
            <label class="setting-label" for="footer_copyright">页尾版权信息</label>
            <input type="text" name="footer_copyright" id="footer_copyright" class="setting-input"
                   value="<?= $e((string)$info['footer_copyright']) ?>"
                   placeholder="例如：XX学校">
            <div class="setting-hint">显示在前端页面页尾，如：© 2026 XX学校</div>
        </div>
        <div class="setting-item">
            <label class="setting-label" for="mp_h5_base_url">小程序 H5 地址</label>
            <input type="text" name="mp_h5_base_url" id="mp_h5_base_url" class="setting-input"
                   value="<?= $e((string)($info['mp_h5_base_url'] ?? '')) ?>"
                   placeholder="例如：https://m.example.com">
            <div class="setting-hint">小程序内网页链接使用的对外域名（含 http/https）。留空则使用站点默认地址。</div>
        </div>
        <div class="setting-item">
            <label class="setting-label" for="migration_cutoff">历史迁移截止日</label>
            <input type="date" name="migration_cutoff" id="migration_cutoff" class="setting-input"
                   value="<?= $e((string)($migration_cutoff ?? '')) ?>">
            <div class="setting-hint">旧系统迁移导入的存量充值，按该日（含）之前从「实收/收支趋势/日报」中排除，使经营口径回归真实收款；预收负债与学员余额不受影响。留空表示不排除。</div>
        </div>
    </div>
</form>

<div class="setting-card">
    <div class="setting-title"><i class="fa-solid fa-link"></i> 机构登录地址</div>
    <p class="setting-hint" style="margin-top:0;margin-bottom:14px;color:#666;font-size:13px">
        家长、学员、老师可通过以下链接或二维码登录「<?= $e($orgName) ?>」系统
    </p>
    <div class="share-layout">
        <div>
            <label class="setting-label">登录链接</label>
            <div class="share-url-row">
                <input type="text" class="share-url-input" id="tenantLoginUrl" readonly
                       value="<?= $e((string)$info['login_url']) ?>">
                <button type="button" class="share-copy-btn" onclick="copyTenantLoginUrl()">
                    <i class="fa-solid fa-copy"></i> 复制
                </button>
            </div>
            <div class="share-alt-url">
                快捷入口：<code><?= $e((string)$info['school_entry_url']) ?></code>
                <button type="button" class="share-copy-btn outline" style="height:28px;padding:0 10px;font-size:12px;margin-left:6px"
                        onclick="copyText(<?= json_encode((string)$info['school_entry_url'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, '快捷入口已复制')">复制</button>
            </div>
            <div class="share-tips">
                <i class="fa-solid fa-lightbulb"></i>
                可将链接发送到微信群、公众号菜单，或打印二维码张贴在机构前台，扫码即可进入登录页。
            </div>
        </div>
        <div class="share-qr-box">
            <div class="share-qr-org"><?= $e($orgName) ?></div>
            <div class="share-qr-hint">微信扫码登录</div>
            <img src="<?= $e((string)$info['qr_login_url']) ?>" alt="机构登录二维码" class="share-qr-img" id="tenantQrImg">
            <div class="share-qr-actions">
                <button type="button" class="share-copy-btn" onclick="downloadTenantQr()">
                    <i class="fa-solid fa-download"></i> 保存二维码
                </button>
                <button type="button" class="share-copy-btn outline" onclick="shareTenantLogin()" id="shareBtn">
                    <i class="fa-solid fa-share-nodes"></i> 分享
                </button>
            </div>
        </div>
    </div>
</div>

<?php if (class_exists(\Plugin\skin\Skins::class)): $skinCurrent = \Plugin\skin\Skins::currentKey(); ?>
<div class="setting-card">
    <div class="setting-title"><i class="fa-solid fa-palette"></i> 界面皮肤</div>
    <form method="POST" action="<?= $e(\App\Tenant\TenantResolver::url('skin/save')) ?>">
        <?= Csrf::field() ?>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <?php foreach (\Plugin\skin\Skins::all() as $skinKey => $skin):
                $t = $skin['tokens'];
                [$c1, $c2, $c3, $c4] = $t === []
                    ? ['#1e6bff', '#4e73df', '#1cc88a', '#8b5cf6']
                    : [$t['--xk-primary'], $t['--xk-primary-hover'], $t['--xk-success'], $t['--xk-tone-purple']];
                $checked = $skinKey === $skinCurrent; ?>
            <label style="display:flex;align-items:center;gap:8px;padding:8px 12px;border:2px solid <?= $checked ? 'var(--xk-primary)' : 'var(--xk-border)' ?>;border-radius:10px;cursor:pointer;background:var(--xk-surface)">
                <input type="radio" name="skin" value="<?= $e((string)$skinKey) ?>"<?= $checked ? ' checked' : '' ?>>
                <span style="font-size:13px;font-weight:600"><?= $e((string)$skin['label']) ?></span>
                <span style="display:inline-flex;gap:3px">
          <i style="width:16px;height:11px;border-radius:2px;background:<?= $e($c1) ?>;display:inline-block"></i>
          <i style="width:16px;height:11px;border-radius:2px;background:<?= $e($c2) ?>;display:inline-block"></i>
          <i style="width:16px;height:11px;border-radius:2px;background:<?= $e($c3) ?>;display:inline-block"></i>
          <i style="width:16px;height:11px;border-radius:2px;background:<?= $e($c4) ?>;display:inline-block"></i>
        </span>
            </label>
            <?php endforeach; ?>
        </div>
        <div style="margin-top:12px"><button type="submit" class="xk-btn xk-btn-primary xk-btn-sm"><i class="fa-solid fa-floppy-disk"></i> 保存皮肤</button></div>
    </form>
</div>
<?php endif; ?>

<div class="setting-card">
    <div class="setting-title"><i class="fa-brands fa-weixin"></i> 小程序机构入口</div>
    <p class="setting-hint" style="margin-top:0;margin-bottom:14px;color:#666;font-size:13px">
        总小程序「销课云」内本机构的专属入口。可生成小程序码、转发给好友；朋友圈请保存海报后发布。
        <?php if (!$info['mp_configured']): ?>
        <br><span style="color:#b45309">尚未配置小程序 AppID/Secret 时，下方码为 H5 登录二维码（备用）；配置后将生成正式小程序码。</span>
        <?php endif; ?>
    </p>
    <div class="share-layout">
        <div>
            <label class="setting-label">小程序入口路径</label>
            <div class="share-url-row">
                <input type="text" class="share-url-input" id="mpEntryPath" readonly
                       value="<?= $e((string)$info['mp_path']) ?>">
                <button type="button" class="share-copy-btn"
                        onclick="copyText(document.getElementById('mpEntryPath').value, '小程序路径已复制')">
                    <i class="fa-solid fa-copy"></i> 复制
                </button>
            </div>
            <div class="share-tips">
                <i class="fa-solid fa-lightbulb"></i>
                分享给好友时使用该路径；扫本机构小程序码会自动进入「<?= $e($orgName) ?>」，不会进到其他机构。
            </div>
        </div>
        <div class="share-qr-box">
            <div class="share-qr-org"><?= $e($orgName) ?></div>
            <div class="share-qr-hint"><?= $info['mp_configured'] ? '小程序码' : '登录码（H5 备用）' ?></div>
            <img src="<?= $e((string)$info['qr_mp_url']) ?>" alt="机构小程序码" class="share-qr-img" id="mpQrImg">
            <div class="share-qr-actions">
                <button type="button" class="share-copy-btn" onclick="downloadMpQr()">
                    <i class="fa-solid fa-download"></i> 保存海报码
                </button>
                <?php if (\Plugin\portal\PortalPlugin::canAccessAction('campus_poster')): ?>
                <a href="<?= $e(\Plugin\portal\PortalPlugin::menuUrl('index.php?action=campus_poster')) ?>" class="share-copy-btn outline" style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;">
                    <i class="fa-solid fa-scroll"></i> 编辑招生海报
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function copyText(text, okMsg) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () {
            alert(okMsg || '已复制');
        }).catch(function () {
            fallbackCopy(text, okMsg);
        });
    } else {
        fallbackCopy(text, okMsg);
    }
}
function fallbackCopy(text, okMsg) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    try {
        document.execCommand('copy');
        alert(okMsg || '已复制');
    } catch (e) {
        alert('复制失败，请手动复制');
    }
    document.body.removeChild(ta);
}
function copyTenantLoginUrl() {
    copyText(document.getElementById('tenantLoginUrl').value, '登录链接已复制');
}
function downloadTenantQr() {
    var img = document.getElementById('tenantQrImg');
    var link = document.createElement('a');
    link.href = img.src;
    link.download = <?= json_encode(preg_replace('/[^\p{L}\p{N}]+/u', '-', trim($orgName)) ?: 'login') ?> + '-qrcode.png';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
function shareTenantLogin() {
    var url = document.getElementById('tenantLoginUrl').value;
    var title = <?= json_encode($orgName . ' — 登录入口', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    if (navigator.share) {
        navigator.share({ title: title, text: '扫码或点击链接登录', url: url }).catch(function () {});
    } else {
        copyTenantLoginUrl();
    }
}
function downloadMpQr() {
    var img = document.getElementById('mpQrImg');
    if (!img || !img.src) {
        alert('暂无二维码');
        return;
    }
    var link = document.createElement('a');
    link.href = img.src;
    link.download = <?= json_encode(preg_replace('/[^\p{L}\p{N}]+/u', '-', trim($orgName)) ?: 'mp') ?> + '-mp-qrcode.png';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
(function () {
    var input = document.getElementById('site_logo');
    if (!input) return;
    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) return;
        var img = document.getElementById('siteLogoPreview');
        var wrap = document.getElementById('siteLogoPreviewWrap') || (img && img.parentElement);
        if (!img) return;
        var url = URL.createObjectURL(file);
        img.onload = function () { URL.revokeObjectURL(url); };
        img.src = url;
        if (wrap) wrap.style.display = '';
    });
})();
</script>
<?php admin_layout_footer(); ?>
