<?php
/** 系统设置（旧 pages/system_settings.php；信息结构与旧版对齐，UI 设计系统第二批） */
/** @var array $info @var array|null $flash */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('系统设置', '系统', '', false);
admin_layout_flash($flash);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-gear"></i>系统设置</h1>
  <div class="xk-page-actions"><button type="submit" form="settings-form" class="xk-btn xk-btn-primary xk-btn-sm"><i class="fa-solid fa-floppy-disk"></i> 保存</button></div>
</div>

<div class="xk-card">
  <form id="settings-form" method="POST" enctype="multipart/form-data">
    <?= Csrf::field() ?>
    <div class="xk-card-head" style="margin:-16px -16px 16px"><i class="fa-solid fa-sliders"></i>基础设置</div>
    <div class="xk-row">
      <label class="xk-form-label">网站名称</label>
      <input name="site_name" class="xk-input" style="width:320px" value="<?= e((string)$info['site_name']) ?>" required>
      <span class="xk-muted" style="font-size:12px">显示在浏览器标签页、登录页页头和系统内部页头</span>
    </div>
    <div class="xk-row">
      <label class="xk-form-label">页尾版权</label>
      <input name="footer_copyright" class="xk-input" style="width:320px" value="<?= e((string)$info['footer_copyright']) ?>">
      <span class="xk-muted" style="font-size:12px">显示在前端页面页尾，如：© 2026 XX学校</span>
    </div>
    <div class="xk-row">
      <label class="xk-form-label">站点 LOGO</label>
      <?php if ($info['site_logo'] !== ''): ?><img src="<?= e((string)$info['site_logo']) ?>" alt="LOGO" style="max-height:48px;max-width:180px;vertical-align:middle"> <?php endif; ?>
      <input type="file" name="site_logo" accept="image/*">
      <span class="xk-muted" style="font-size:12px">建议正方形 PNG/JPG，显示在页头与分享二维码中心</span>
    </div>
    <label class="xk-muted" style="display:flex;align-items:center;gap:6px;font-size:12px;margin:0 0 12px 100px;cursor:pointer">
      <input type="checkbox" name="remove_logo" value="1"> 清除当前 LOGO
    </label>
    <button type="submit" class="xk-btn xk-btn-primary"><i class="fa-solid fa-floppy-disk"></i> 保存设置</button>
  </form>
</div>

<div class="xk-card">
  <div class="xk-card-head" style="margin:-16px -16px 16px"><i class="fa-solid fa-link"></i>机构登录地址</div>
  <p class="xk-muted" style="font-size:13px;margin-top:0">家长、学员、老师可通过以下链接或二维码登录「<?= e((string)$info['tenant_name']) ?>」系统</p>
  <div class="xk-row">
    <label class="xk-form-label">登录链接</label>
    <input id="loginUrl" class="xk-input" value="<?= e((string)$info['login_url']) ?>" style="width:60%" readonly>
    <button type="button" class="xk-btn xk-btn-ghost xk-btn-sm" onclick="copy('loginUrl')">复制</button>
  </div>
  <div class="xk-row">
    <label class="xk-form-label">机构登录码</label>
    <img src="<?= e((string)$info['qr_login_url']) ?>" alt="机构登录码" width="160" height="160" loading="lazy">
    <span class="xk-muted">扫码直达登录页</span>
  </div>
  <div class="xk-row">
    <label class="xk-form-label">学校入口</label>
    <input id="entryUrl" class="xk-input" value="<?= e((string)$info['school_entry_url']) ?>" style="width:60%" readonly>
    <button type="button" class="xk-btn xk-btn-ghost xk-btn-sm" onclick="copy('entryUrl')">复制</button>
  </div>
</div>

<?php if (class_exists(\Plugin\skin\Skins::class)): $skinCurrent = \Plugin\skin\Skins::currentKey(); ?>
<div class="xk-card">
  <div class="xk-card-head" style="margin:-16px -16px 16px"><i class="fa-solid fa-palette"></i>界面皮肤</div>
  <form method="POST" action="<?= e(\App\Tenant\TenantResolver::url('skin/save')) ?>">
    <?= Csrf::field() ?>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <?php foreach (\Plugin\skin\Skins::all() as $skinKey => $skin):
          $t = $skin['tokens'];
          [$c1, $c2, $c3, $c4] = $t === []
              ? ['#1e6bff', '#4e73df', '#1cc88a', '#8b5cf6']
              : [$t['--xk-primary'], $t['--xk-primary-hover'], $t['--xk-success'], $t['--xk-tone-purple']];
          $checked = $skinKey === $skinCurrent; ?>
      <label style="display:flex;align-items:center;gap:8px;padding:8px 12px;border:2px solid <?= $checked ? 'var(--xk-primary)' : 'var(--xk-border)' ?>;border-radius:10px;cursor:pointer;background:var(--xk-surface)">
        <input type="radio" name="skin" value="<?= e((string)$skinKey) ?>"<?= $checked ? ' checked' : '' ?>>
        <span style="font-size:13px;font-weight:600"><?= e((string)$skin['label']) ?></span>
        <span style="display:inline-flex;gap:3px">
          <i style="width:16px;height:11px;border-radius:2px;background:<?= e($c1) ?>;display:inline-block"></i>
          <i style="width:16px;height:11px;border-radius:2px;background:<?= e($c2) ?>;display:inline-block"></i>
          <i style="width:16px;height:11px;border-radius:2px;background:<?= e($c3) ?>;display:inline-block"></i>
          <i style="width:16px;height:11px;border-radius:2px;background:<?= e($c4) ?>;display:inline-block"></i>
        </span>
      </label>
      <?php endforeach; ?>
    </div>
    <div style="margin-top:12px"><button type="submit" class="xk-btn xk-btn-primary xk-btn-sm"><i class="fa-solid fa-floppy-disk"></i> 保存皮肤</button></div>
  </form>
</div>
<?php endif; ?>

<div class="xk-card">
  <div class="xk-card-head" style="margin:-16px -16px 16px"><i class="fa-brands fa-weixin"></i>小程序机构入口</div>
  <p class="xk-muted">路径：<code><?= e((string)$info['mp_path']) ?></code>　状态：<?= $info['mp_configured'] ? '已配置' : '未配置' ?></p>
  <div class="xk-row"><img src="<?= e((string)$info['qr_mp_url']) ?>" alt="小程序码" width="200" height="200" loading="lazy"><span class="xk-muted">小程序码，学员微信扫码进入</span></div>
</div>
<script>function copy(id){const el=document.getElementById(id);el.select();document.execCommand('copy');}</script>
<?php admin_layout_footer(); ?>
