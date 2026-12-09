<?php
/**
 * 管理后台首页（R3-0B 还原旧 pages/index.php:951-1188 宫格结构）：
 * admin-section 包 4 张 admin-card，卡头 tone（blue/green/purple/red）+ 卡头图标 + 4×14 竖条，
 * 网格 admin-actions 4 列（≤360px 3 列），项 admin-action-item 图标 38×38 圆形蓝底。
 * 入口 URL 由 PortalPlugin::menuUrl 统一映射；$groups 顺序/过滤以控制器为准，视图不改。
 * 视觉值全部落 assets/portal/css/admin.css 的 body.admin-backend 作用域（本文件无内联样式）。
 * @var array<string,array<int,array{href:string,icon:string,label:string,sub:string}>> $groups
 */
require_once __DIR__ . '/_admin_layout.php';

admin_layout_header('管理后台', '教务');
?>
<div class="admin-section">
<?php foreach ($groups as $name => $items): ?>
<?php
    // 卡头 tone + 卡头图标映射（EXEC R3-0B §2.3-4；卡序与 AdminHomeController::GROUPS 一致）
    $tone = $name === '辅助教学' ? 'green' : ($name === '学校风采' ? 'purple' : ($name === '运营推广' ? 'red' : 'blue'));
    $headIcon = ['blue' => 'fa-cog', 'green' => 'fa-chalkboard-teacher', 'purple' => 'fa-school', 'red' => 'fa-bullhorn'][$tone];
?>
<div class="admin-card">
  <div class="admin-card-header <?= $tone ?>"><i class="fa-solid <?= $headIcon ?>"></i><?= e($name) ?></div>
  <div class="admin-actions">
    <?php foreach ($items as $item): ?>
    <a class="admin-action-item" href="<?= e($item['href']) ?>">
      <i class="fa-solid <?= e($item['icon']) ?>"></i>
      <span><?= e($item['label']) ?></span>
      <?php if ($item['sub'] !== ''): ?><small><?= e($item['sub']) ?></small><?php endif; ?>
      <?php if (!empty($item['badge'])): // 角标红字预置：控制器透传 badge 后才渲染（E1 数据缺口不在本批） ?>
      <span class="admin-action-badge" role="link" tabindex="0"
            data-goto="<?= e((string)($item['badge']['goto'] ?? '')) ?>"><?= e((string)($item['badge']['text'] ?? '')) ?></span>
      <?php endif; ?>
    </a>
    <?php endforeach; ?>
  </div>
</div>
<?php endforeach; ?>
</div>
<?php admin_layout_footer(); ?>
