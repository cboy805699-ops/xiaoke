<?php
/** 菜单管理（旧 pages/menu_list.php）：学生端/管理端两 tab，六子操作 */
/** @var string $tab */
/** @var array $menus */
/** @var array $options */
/** @var array $preview */
/** @var array $presets */
/** @var array $defaults */
/** @var string $error */
/** @var array|null $flash */
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$base = \App\Tenant\TenantResolver::url('system/menus', ['tab' => $tab]);
admin_layout_header('菜单管理', '系统');
admin_layout_flash($flash);
if ($error !== ''): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
<div class="panel row">
  <a href="<?= e(\App\Tenant\TenantResolver::url('system/menus', ['tab' => 'student'])) ?>">学生端</a>
  <a href="<?= e(\App\Tenant\TenantResolver::url('system/menus', ['tab' => 'admin'])) ?>">管理端</a>
</div>
<div class="panel">
  <strong>菜单列表</strong>
  <form method="POST" action="<?= e($base) ?>">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="sort"><input type="hidden" name="tab" value="<?= e($tab) ?>">
    <table style="margin-top:10px">
      <thead><tr><th>排序</th><th>名称</th><th>图标</th><th>链接</th><th>显示</th><th>操作</th></tr></thead>
      <tbody>
      <?php foreach ($menus as $m): ?>
        <tr>
          <td><input name="sort_orders[<?= (int)$m['id'] ?>]" value="<?= (int)$m['sort_order'] ?>" style="width:60px"></td>
          <td><?= e($m['name']) ?></td><td><code><?= e($m['icon']) ?></code></td>
          <td style="word-break:break-all;font-size:12px"><?= e($m['url']) ?></td>
          <td><?= !empty($m['is_visible']) ? '是' : '否' ?></td>
          <td>
            <form method="POST" action="<?= e($base) ?>" style="display:inline"><?= Csrf::field() ?>
              <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <input type="hidden" name="is_visible" value="<?= !empty($m['is_visible']) ? 0 : 1 ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">
              <button type="submit" class="gray"><?= !empty($m['is_visible']) ? '隐藏' : '显示' ?></button></form>
            <form method="POST" action="<?= e($base) ?>" style="display:inline"><?= Csrf::field() ?>
              <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">
              <button type="submit" class="danger">删除</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <div style="margin-top:10px"><button type="submit">保存排序</button></div>
  </form>
</div>
<div class="panel">
  <strong>新增菜单</strong>
  <form method="POST" action="<?= e($base) ?>" style="margin-top:10px">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="add"><input type="hidden" name="role_type" value="<?= $tab === 'admin' ? 2 : 1 ?>">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="row"><input name="name" placeholder="菜单名称" required><input name="icon" placeholder="图标 class" value="fa-solid fa-home">
      <input name="sort_order" type="number" value="10" style="width:90px"></div>
    <div class="row"><select name="url" style="width:70%"><?php foreach ($options as $opt): ?>
      <option value="<?= e(is_array($opt) ? ($opt['url'] ?? '') : $opt) ?>"><?= e(is_array($opt) ? ($opt['name'] ?? $opt['url'] ?? '') : $opt) ?></option>
    <?php endforeach; ?></select><input name="url" placeholder="或输入 index.php?action=... / https://" style="width:70%"></div>
    <button type="submit">添加</button>
  </form>
  <p class="muted" style="margin-top:12px">可选图标：<?php foreach ($presets as $icon => $label): ?><code><?= e($icon) ?></code>(<?= e($label) ?>) <?php endforeach; ?></p>
</div>
<div class="panel">
  <form method="POST" action="<?= e($base) ?>"><?= Csrf::field() ?>
    <input type="hidden" name="action" value="restore_default"><input type="hidden" name="tab" value="<?= e($tab) ?>">
    <button type="submit" class="gray">恢复默认菜单（<?= count($defaults) ?> 项）</button></form>
  <p class="muted">当前可见菜单预览：<?php foreach ($preview as $m) echo e($m['name']) . ' / '; ?></p>
</div>
<?php admin_layout_footer(); ?>
