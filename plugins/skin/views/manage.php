<?php
/** 界面皮肤切换页（skin 插件；7 张预览卡，选中即单选，POST skin/save） */
/** @var array $skins @var string $current @var array|null $flash */
use App\Core\Csrf;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('界面皮肤', '系统', '', false);
admin_layout_flash($flash);
/** 预览卡小色板：主色 / 主色深 / 成功绿 / 分类紫 */
$swatch = static function (array $skin): array {
    $t = $skin['tokens'];
    return $t === []
        ? ['#1e6bff', '#4e73df', '#1cc88a', '#8b5cf6']
        : [$t['--xk-primary'], $t['--xk-primary-hover'], $t['--xk-success'], $t['--xk-tone-purple']];
};
?>
<style>
  .skin-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px; }
  .skin-card { display: block; border: 2px solid var(--xk-border); border-radius: var(--xk-radius-sm); padding: 12px; cursor: pointer; transition: border-color .15s, box-shadow .15s; background: var(--xk-surface); }
  .skin-card:hover { border-color: var(--xk-hover-border); }
  .skin-card.is-current { border-color: var(--xk-primary); box-shadow: var(--xk-focus-ring); }
  .skin-card input { margin-right: 6px; accent-color: var(--xk-primary-hover); }
  .skin-card .skin-name { font-weight: 700; font-size: 13px; }
  .skin-card .skin-desc { display: block; color: var(--xk-text-2); font-size: 11px; margin-top: 2px; line-height: 1.4; }
  .skin-card .skin-swatch { display: flex; gap: 4px; margin-top: 8px; }
  .skin-card .skin-swatch i { width: 22px; height: 14px; border-radius: 3px; display: inline-block; border: 1px solid rgba(15, 23, 42, .08); }
  .skin-card.is-current .skin-name::after { content: '（当前）'; color: var(--xk-primary); font-size: 11px; font-weight: 600; }
</style>

<div class="xk-page-head">
  <h1><i class="fa-solid fa-palette"></i>界面皮肤</h1>
</div>

<div class="xk-card">
  <div class="xk-card-head" style="margin:-16px -16px 16px"><i class="fa-solid fa-palette"></i>选择皮肤</div>
  <p class="xk-muted" style="font-size:13px;margin-top:0">切换后对教务后台与学员端整体配色生效；底部四色分类色条与装饰渐变保持不变。</p>
  <form method="POST" action="<?= e(TenantResolver::url('skin/save')) ?>">
    <?= \App\Core\Csrf::field() ?>
    <?= Csrf::field() ?>
    <div class="skin-grid">
      <?php foreach ($skins as $key => $skin): ?>
      <label class="skin-card<?= $key === $current ? ' is-current' : '' ?>">
        <span><input type="radio" name="skin" value="<?= e($key) ?>"<?= $key === $current ? ' checked' : '' ?>><span class="skin-name"><?= e((string)$skin['label']) ?></span></span>
        <span class="skin-desc"><?= e((string)$skin['desc']) ?></span>
        <span class="skin-swatch"><?php foreach ($swatch($skin) as $c): ?><i style="background:<?= e($c) ?>"></i><?php endforeach; ?></span>
      </label>
      <?php endforeach; ?>
    </div>
    <div style="margin-top:14px"><button type="submit" class="xk-btn xk-btn-primary"><i class="fa-solid fa-floppy-disk"></i> 保存皮肤</button></div>
  </form>
</div>
<?php admin_layout_footer(); ?>
