<?php
/**
 * 管理后台首页（对齐旧 pages/index.php）：基础功能 / 辅助教学 / 学校风采宫格。
 * 入口 URL 由 PortalPlugin::menuUrl 统一映射，全部指向新框架页面。
 * @var array<string,array<int,array{href:string,icon:string,label:string,sub:string}>> $groups
 */
require_once __DIR__ . '/_admin_layout.php';

admin_layout_header('管理后台', '教务');
?>
<style>
.xk-admin-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
@media(max-width:720px){.xk-admin-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
.xk-admin-card{background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:12px 14px;margin-bottom:14px}
.xk-admin-card h3{margin:0 0 10px;font-size:15px;display:flex;align-items:center;gap:8px;color:#1f2937}
.xk-admin-card h3::before{content:'';width:4px;height:14px;border-radius:2px;background:#4e73df}
.xk-admin-card.green h3::before{background:#1cc88a}.xk-admin-card.purple h3::before{background:#8b5cf6}
.xk-admin-card.red h3::before{background:#f97316}
.xk-admin-item{display:flex;flex-direction:column;align-items:center;gap:6px;padding:10px 4px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;text-decoration:none;color:#1f2937;font-size:13px;text-align:center}
.xk-admin-item:hover{background:#eef2ff;border-color:#c7d2fe}
.xk-admin-item i{width:38px;height:38px;display:flex;align-items:center;justify-content:center;background:#eef2ff;color:#4e73df;border-radius:10px;font-size:17px}
.xk-admin-item small{color:#64748b;font-size:10px;line-height:1.2}
</style>

<?php foreach ($groups as $name => $items): ?>
<?php $tone = $name === '辅助教学' ? 'green' : ($name === '学校风采' ? 'purple' : ($name === '运营推广' ? 'red' : '')); ?>
<div class="xk-admin-card <?= $tone ?>">
  <h3><?= e($name) ?></h3>
  <div class="xk-admin-grid">
    <?php foreach ($items as $item): ?>
    <a class="xk-admin-item" href="<?= e($item['href']) ?>">
      <i class="fa-solid <?= e($item['icon']) ?>"></i>
      <span><?= e($item['label']) ?></span>
      <?php if ($item['sub'] !== ''): ?><small><?= e($item['sub']) ?></small><?php endif; ?>
    </a>
    <?php endforeach; ?>
  </div>
</div>
<?php endforeach; ?>
<?php admin_layout_footer(); ?>
