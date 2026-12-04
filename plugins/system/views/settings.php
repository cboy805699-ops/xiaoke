<?php
/** 系统设置（旧 pages/system_settings.php；信息结构与旧版对齐，能力口径不变） */
/** @var array $info */
/** @var array|null $flash */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('系统设置', '系统');
admin_layout_flash($flash);
?>
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;flex-wrap:wrap;gap:10px">
  <h2 style="margin:0;font-size:20px">系统设置</h2>
  <button type="submit" form="settings-form">保存</button>
</div>

<div class="panel">
  <form id="settings-form" method="POST" enctype="multipart/form-data">
    <?= Csrf::field() ?>
    <h3 style="margin-top:0">基础设置</h3>
    <div class="row">
      <label style="width:100px">网站名称</label>
      <input name="site_name" value="<?= e($info['site_name']) ?>" required>
      <span class="muted" style="font-size:12px">显示在浏览器标签页、登录页页头和系统内部页头</span>
    </div>
    <div class="row">
      <label style="width:100px">页尾版权</label>
      <input name="footer_copyright" value="<?= e($info['footer_copyright']) ?>">
      <span class="muted" style="font-size:12px">显示在前端页面页尾，如：© 2026 XX学校</span>
    </div>
    <div class="row">
      <label style="width:100px">站点 LOGO</label>
      <?php if ($info['site_logo'] !== ''): ?><img src="<?= e($info['site_logo']) ?>" alt="LOGO" style="max-height:48px;max-width:180px;vertical-align:middle"> <?php endif; ?>
      <input type="file" name="site_logo" accept="image/*">
      <span class="muted" style="font-size:12px">建议正方形 PNG/JPG，显示在页头与分享二维码中心</span>
    </div>
    <label class="muted" style="display:flex;align-items:center;gap:6px;font-size:12px;margin:-2px 0 12px 110px;cursor:pointer">
      <input type="checkbox" name="remove_logo" value="1"> 清除当前 LOGO
    </label>
    <button type="submit">保存设置</button>
  </form>
</div>

<div class="panel">
  <h3>机构登录地址</h3>
  <p class="muted" style="font-size:13px;margin-top:0">家长、学员、老师可通过以下链接或二维码登录「<?= e($info['tenant_name']) ?>」系统</p>
  <div class="row">
    <label style="width:100px">登录链接</label>
    <input id="loginUrl" value="<?= e($info['login_url']) ?>" style="width:60%" readonly>
    <button type="button" class="gray" onclick="copy('loginUrl')">复制</button>
  </div>
  <div class="row">
    <label style="width:100px">机构登录码</label>
    <img src="<?= e($info['qr_login_url']) ?>" alt="机构登录码" width="160" height="160" loading="lazy">
    <span class="muted">扫码直达登录页</span>
  </div>
  <div class="row">
    <label style="width:100px">学校入口</label>
    <input id="entryUrl" value="<?= e($info['school_entry_url']) ?>" style="width:60%" readonly>
    <button type="button" class="gray" onclick="copy('entryUrl')">复制</button>
  </div>
</div>

<div class="panel">
  <h3>小程序机构入口</h3>
  <p class="muted">路径：<code><?= e($info['mp_path']) ?></code>　状态：<?= $info['mp_configured'] ? '已配置' : '未配置' ?></p>
  <div class="row"><img src="<?= e($info['qr_mp_url']) ?>" alt="小程序码" width="200" height="200" loading="lazy"><span class="muted">小程序码，学员微信扫码进入</span></div>
</div>
<script>function copy(id){const el=document.getElementById(id);el.select();document.execCommand('copy');}</script>
<?php admin_layout_footer(); ?>
