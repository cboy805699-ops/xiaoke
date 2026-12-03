<?php
/** 校区管理（旧 pages/campus_list.php） */
/** @var array $data */
/** @var array|null $flash */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

admin_layout_header('校区管理', '系统');
admin_layout_flash($flash);
if (!$data['can_add']): ?>
  <div class="flash error"><?= !empty($data['limits']['allow_branches'])
    ? '分校已达上限 ' . (int)$data['limits']['max_branches'] . ' 个'
    : '当前套餐不支持开设分校' ?></div>
<?php endif; ?>
<div class="panel row">
  <?php if ($data['can_add']): ?><a href="<?= e(\App\Tenant\TenantResolver::url('system/campus/edit')) ?>"><button type="button">+ 新增分校</button></a><?php endif; ?>
  <span class="muted">共 <?= count($data['campuses']) ?> 个校区 · 总校 ID <?= (int)$data['head_id'] ?></span>
</div>
<div class="grid">
<?php foreach ($data['campuses'] as $c): ?>
  <div class="panel">
    <strong><?= (int)$c['is_head'] === 1 ? '总校' : '分校' ?> · <?= e($c['name']) ?></strong>
    <p class="muted">标识：<code><?= e($c['code']) ?></code>　状态：<?= (int)$c['status'] === 1 ? '启用' : '停用' ?></p>
    <p>地址：<?= e($c['address'] ?? '-') ?>　电话：<?= e($c['phone'] ?? '-') ?></p>
    <p>时段容纳：<?= (int)($c['class_time_max_students'] ?? 0) > 0 ? (int)$c['class_time_max_students'] . ' 人' : '不限' ?></p>
    <p>管理员：<?php
      $names = [];
      foreach ($data['admins'] as $a) if ((int)($a['campus_id'] ?? 0) === (int)$c['id']) $names[] = $a['real_name'];
      echo $names ? e(implode('、', $names)) : '<span class="muted">未设置</span>';
    ?></p>
    <div class="row">
      <a href="<?= e(\App\Tenant\TenantResolver::url('system/campus/edit', ['id' => $c['id']])) ?>"><button type="button" class="gray">编辑</button></a>
      <a href="<?= e(\App\Tenant\TenantResolver::url('system/campus/switch', ['id' => $c['id'], 'return' => 'campus'])) ?>"><button type="button" class="gray">切换</button></a>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php admin_layout_footer(); ?>
