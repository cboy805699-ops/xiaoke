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
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 css/menu_list.css token 化等价实现
   （页内 scoped，先例 copybook/views/form.php）；tab/预览/表单/行操作对齐旧 ml-* 形态。 */
admin_layout_header('菜单管理', '系统');
admin_layout_flash($flash);
if ($error !== ''): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
<style>
/* 旧 css/menu_list.css token 化等价实现 */
.ml-tab-nav { display: flex; gap: 10px; margin: 0 0 12px; }
.ml-tab-item { flex: 1; display: flex; align-items: center; justify-content: center; gap: 8px; padding: 13px 10px; background: var(--xk-surface); border-radius: 10px; text-decoration: none; color: var(--xk-text-2); font-size: 14px; box-shadow: var(--xk-shadow); border: 1px solid var(--xk-border); }
.ml-tab-item.active { background: var(--xk-primary-hover); color: #fff; font-weight: 600; border-color: var(--xk-primary-hover); }
.ml-preview-card { margin: 0 0 12px; padding: 14px; background: var(--xk-surface); border-radius: 12px; box-shadow: var(--xk-shadow); border: 1px solid var(--xk-border); }
.ml-preview-title { font-size: 13px; color: var(--xk-text-2); margin-bottom: 10px; font-weight: 600; }
.ml-preview-title i { color: var(--xk-primary); margin-right: 6px; }
.ml-preview-nav { position: relative; border-radius: 10px; overflow: hidden; box-shadow: inset 0 0 0 1px #eef0f3; }
.ml-preview-nav .footer-item { pointer-events: none; color: var(--xk-text-2); }
.ml-preview-empty { margin: 0; font-size: 13px; color: var(--xk-text-3); text-align: center; padding: 18px 10px; background: #f8f9fa; border-radius: 8px; }
.ml-card { margin: 0 0 12px; padding: 16px; background: var(--xk-surface); border-radius: 12px; box-shadow: var(--xk-shadow); border: 1px solid var(--xk-border); }
.ml-card-title { font-size: 15px; font-weight: 700; color: var(--xk-text); padding-bottom: 12px; margin-bottom: 14px; border-bottom: 1px solid #f0f2f5; }
.ml-card-title i { color: var(--xk-primary); margin-right: 6px; }
.ml-form-row { display: flex; gap: 12px; flex-wrap: wrap; }
.ml-field { margin-bottom: 14px; flex: 1; min-width: 180px; }
.ml-field-sm { flex: 0 0 100px; }
.ml-field label { display: block; font-size: 13px; color: var(--xk-text-2); margin-bottom: 6px; font-weight: 500; }
.ml-field input[type="text"], .ml-field input[type="number"], .ml-field select { width: 100%; height: 40px; padding: 0 12px; border: 1px solid #e3e6ea; border-radius: 8px; font-size: 14px; background: var(--xk-surface); box-sizing: border-box; }
.ml-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 10px 18px; border: 1px solid #e3e6ea; border-radius: 8px; background: #f8f9fa; color: #555; font-size: 14px; cursor: pointer; text-decoration: none; }
.ml-btn.primary { background: linear-gradient(135deg, var(--xk-primary-hover), var(--xk-brand-deep)); border-color: transparent; color: #fff; }
.ml-action-btn { padding: 6px 10px; border: 1px solid #e3e6ea; border-radius: 6px; background: var(--xk-surface); color: #555; font-size: 12px; cursor: pointer; white-space: nowrap; }
.ml-action-btn:hover { background: var(--xk-hover-soft); color: var(--xk-primary); }
.ml-action-btn.danger:hover { background: #fdecea; color: var(--xk-danger); }
</style>
<div class="ml-tab-nav">
  <a href="<?= e(\App\Tenant\TenantResolver::url('system/menus', ['tab' => 'student'])) ?>" class="ml-tab-item <?= $tab === 'student' ? 'active' : '' ?>"><i class="fa-solid fa-graduation-cap"></i> 学生端菜单</a>
  <a href="<?= e(\App\Tenant\TenantResolver::url('system/menus', ['tab' => 'admin'])) ?>" class="ml-tab-item <?= $tab === 'admin' ? 'active' : '' ?>"><i class="fa-solid fa-gear"></i> 管理端菜单</a>
</div>
<div class="ml-preview-card">
  <div class="ml-preview-title"><i class="fa-solid fa-mobile-screen"></i> <?= $tab === 'admin' ? '管理端' : '学生端' ?>底部预览</div>
  <?php if ($preview === []): ?>
  <p class="ml-preview-empty">暂无显示的菜单项，添加或显示菜单后将在此预览</p>
  <?php else: ?>
  <nav class="footer-nav ml-preview-nav" style="position:relative">
    <?php foreach ($preview as $m): ?>
    <div class="footer-item"><i class="<?= e($m['icon'] ?: 'fa-solid fa-circle') ?>"></i><span><?= e($m['name']) ?></span></div>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
</div>
<div class="ml-card">
  <div class="ml-card-title"><i class="fa-solid fa-list"></i> <?= $tab === 'admin' ? '管理端' : '学生端' ?>菜单列表</div>
  <div class="tbl-scroll">
  <table style="margin-top:10px">
      <thead><tr><th>排序</th><th>名称</th><th>图标</th><th>实际打开地址</th><th>显示</th><th>操作</th></tr></thead>
      <tbody>
      <?php foreach ($menus as $m): ?>
        <tr>
          <td><input form="ml-sort-form" name="sort_orders[<?= (int)$m['id'] ?>]" value="<?= (int)$m['sort_order'] ?>" style="width:60px"></td>
          <td><?= e($m['name']) ?></td><td><code><?= e($m['icon']) ?></code></td>
          <td style="word-break:break-all;font-size:12px"><?= e($m['route'] ?? $m['url']) ?></td>
          <td><?= !empty($m['is_visible']) ? '是' : '否' ?></td>
          <td>
            <form method="POST" action="<?= e($base) ?>" style="display:inline"><?= Csrf::field() ?>
              <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <input type="hidden" name="is_visible" value="<?= !empty($m['is_visible']) ? 0 : 1 ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">
              <button type="submit" class="ml-action-btn"><?= !empty($m['is_visible']) ? '隐藏' : '显示' ?></button></form>
            <form method="POST" action="<?= e($base) ?>" style="display:inline"><?= Csrf::field() ?>
              <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">
              <button type="submit" class="ml-action-btn danger">删除</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
    <p class="muted" style="margin-top:10px;font-size:12px">链接列与新增下拉框均显示新程序实际打开地址；菜单底层标识由系统维护，无需手动填写。</p>
    <!-- 行内显隐/删除为独立 form；排序 input 经 form 属性关联本 form，
         避免 form 嵌套被浏览器提前闭表单致"保存排序"失效（旧版此处为 type=button+JS） -->
    <form id="ml-sort-form" method="POST" action="<?= e($base) ?>">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="sort"><input type="hidden" name="tab" value="<?= e($tab) ?>">
      <div style="margin-top:10px"><button type="submit" class="ml-btn primary"><i class="fa-solid fa-save"></i> 保存排序</button></div>
    </form>
</div>
<div class="ml-card">
  <div class="ml-card-title"><i class="fa-solid fa-plus"></i> 新增<?= $tab === 'admin' ? '管理端' : '学生端' ?>菜单</div>
  <form method="POST" action="<?= e($base) ?>" style="margin-top:10px">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="add"><input type="hidden" name="role_type" value="<?= $tab === 'admin' ? 2 : 1 ?>">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="ml-form-row">
      <div class="ml-field"><label>菜单名称</label><input type="text" name="name" placeholder="如：首页" required></div>
      <div class="ml-field"><label>图标 class</label><input type="text" name="icon" placeholder="fa-solid fa-home" value="fa-solid fa-home"></div>
      <div class="ml-field ml-field-sm"><label>排序</label><input type="number" name="sort_order" value="10"></div>
    </div>
    <div class="ml-form-row">
      <div class="ml-field"><label>链接页面</label><select name="url" required><option value="">请选择链接页面</option><?php foreach ($options as $g): ?>
        <optgroup label="<?= e($g['group']) ?>"><?php foreach ($g['items'] as $opt): ?>
          <option value="<?= e($opt['value']) ?>"><?= e($opt['route'] . ' · ' . $opt['name']) ?></option>
        <?php endforeach; ?></optgroup>
      <?php endforeach; ?></select></div>
    </div>
    <div><button type="submit" class="ml-btn primary"><i class="fa-solid fa-plus"></i> 添加菜单</button></div>
  </form>
  <p class="muted" style="margin-top:12px">可选图标：<?php foreach ($presets as $icon => $label): ?><code><?= e($icon) ?></code>(<?= e($label) ?>) <?php endforeach; ?></p>
</div>
<div class="ml-card">
  <form method="POST" action="<?= e($base) ?>" style="display:flex;align-items:center;gap:14px;flex-wrap:wrap"><?= Csrf::field() ?>
    <input type="hidden" name="action" value="restore_default"><input type="hidden" name="tab" value="<?= e($tab) ?>">
    <button type="submit" class="ml-btn"><i class="fa-solid fa-rotate-left"></i> 恢复默认菜单（<?= count($defaults) ?> 项）</button>
    <span class="muted">当前可见菜单预览：<?php foreach ($preview as $m) echo e($m['name']) . ' / '; ?></span>
  </form>
</div>
<?php admin_layout_footer(); ?>
