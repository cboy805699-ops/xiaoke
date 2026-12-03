<?php
/** 系统设置（旧 pages/system_settings.php） */
/** @var array $info */
/** @var array|null $flash */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('系统设置', '系统');
admin_layout_flash($flash);
?>
<div class="panel">
  <form method="POST" enctype="multipart/form-data">
    <?= Csrf::field() ?>
    <div class="row"><label style="width:100px">网站名称</label><input name="site_name" value="<?= e($info['site_name']) ?>" required></div>
    <div class="row"><label style="width:100px">页尾版权</label><input name="footer_copyright" value="<?= e($info['footer_copyright']) ?>"></div>
    <div class="row"><label style="width:100px">站点 LOGO</label>
      <?php if ($info['site_logo'] !== ''): ?><img src="<?= e($info['site_logo']) ?>" alt="LOGO" style="max-height:48px;max-width:180px;vertical-align:middle"> <?php endif; ?>
      <input type="file" name="site_logo" accept="image/*">
      <label><input type="checkbox" name="remove_logo" value="1"> 移除当前 LOGO</label>
    </div>
    <button type="submit">保存设置</button>
  </form>
</div>

<div class="panel">
  <h3>机构登录地址</h3>
  <div class="row"><input id="loginUrl" value="<?= e($info['login_url']) ?>" style="width:70%" readonly><button type="button" class="gray" onclick="copy('loginUrl')">复制</button></div>
  <div class="row"><img src="<?= e($info['qr_login_url']) ?>" alt="机构登录码" width="160" height="160" loading="lazy"><span class="muted">机构登录码 · 扫码直达登录页</span></div>
  <div class="row"><input id="entryUrl" value="<?= e($info['school_entry_url']) ?>" style="width:70%" readonly><button type="button" class="gray" onclick="copy('entryUrl')">复制</button></div>
</div>

<div class="panel">
  <h3>小程序机构入口</h3>
  <p class="muted">路径：<code><?= e($info['mp_path']) ?></code>　状态：<?= $info['mp_configured'] ? '已配置' : '未配置' ?></p>
  <div class="row"><img src="<?= e($info['qr_mp_url']) ?>" alt="小程序码" width="200" height="200" loading="lazy"><span class="muted">小程序码，学员微信扫码进入</span></div>
</div>
<script>function copy(id){const el=document.getElementById(id);el.select();document.execCommand('copy');}</script>
<?php admin_layout_footer(); ?>
