<?php
/** 校区管理（旧 pages/campus_list.php） */
/** @var array $data */
/** @var array|null $flash */
require_once __DIR__ . '/../../portal/views/_admin_layout.php';

/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 css/campus_list.css token 化等价实现
   （页内 scoped）；cl-* 卡片列表形态回退，「切换」为新版增量入口保留。 */
admin_layout_header('校区管理', '系统', '', false);
admin_layout_flash($flash);
$e = 'htmlspecialchars';
?>
<style>
/* 旧 css/campus_list.css token 化等价实现 */
.cl-limit-tip { display: inline-flex; align-items: center; gap: 6px; margin: 0 0 12px; padding: 10px 12px; background: #fff8e6; border: 1px solid #f6d365; border-radius: 10px; color: #b8860b; font-size: 13px; }
.cl-list { display: flex; flex-direction: column; gap: 12px; }
.cl-card { display: flex; align-items: center; gap: 12px; background: var(--xk-surface); border-radius: 10px; padding: 14px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; }
.cl-icon { width: 44px; height: 44px; border-radius: 12px; background: var(--xk-hover-soft); color: var(--xk-primary-hover); display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
.cl-icon.is-head { background: #e8f8f0; color: #169a6a; }
.cl-body { flex: 1; min-width: 0; }
.cl-name { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; font-size: 15px; font-weight: 700; color: var(--xk-text); margin-bottom: 6px; line-height: 1.3; }
.cl-tag { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; line-height: 1.4; }
.cl-tag.head { background: #e8f8f0; color: #169a6a; }
.cl-tag.branch { background: var(--xk-hover-soft); color: var(--xk-primary-hover); }
.cl-tag.off { background: #f1f5f9; color: #94a3b8; }
.cl-meta { display: flex; flex-wrap: wrap; gap: 6px 14px; font-size: 12px; color: #94a3b8; }
.cl-meta span { display: inline-flex; align-items: center; gap: 4px; }
.cl-meta i { color: var(--xk-primary-hover); font-size: 11px; }
.cl-meta.cl-admin-meta { color: #6b7385; }
.cl-meta.cl-admin-meta em { font-style: normal; color: #a4abc0; }
.cl-action { flex-shrink: 0; padding: 8px 14px; border-radius: 8px; background: #f8f9fa; border: 1px solid #e3e6ea; color: var(--xk-primary-hover); font-size: 13px; font-weight: 600; text-decoration: none; }
.cl-action:hover { background: var(--xk-hover-soft); border-color: var(--xk-hover-border); text-decoration: none; }
.cl-tip { margin-top: 14px; padding: 12px 14px; background: var(--xk-surface); border-radius: 10px; border: 1px solid #eef0f3; font-size: 12px; color: #64748b; line-height: 1.6; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04); }
.cl-tip i { color: var(--xk-primary-hover); margin-right: 4px; }
</style>
<div class="page-title-box">
  <div class="page-title-row">
    <div class="page-title"><i class="fa-solid fa-building"></i>校区管理</div>
    <?php if ($data['can_add']): ?>
    <div class="page-title-actions">
      <a href="<?= $e(\App\Tenant\TenantResolver::url('system/campus/edit')) ?>" class="xk-btn xk-btn-success xk-btn-sm"><i class="fa-solid fa-plus"></i> 新增分校</a>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php if (!$data['can_add']): ?>
<div class="cl-limit-tip"><i class="fa-solid fa-circle-info"></i>
  <?= !empty($data['limits']['allow_branches']) ? '分校已达上限 ' . (int)$data['limits']['max_branches'] . ' 个' : '当前套餐不支持开设分校' ?>
</div>
<?php endif; ?>
<?php if ($data['campuses'] === []): ?>
  <div class="panel" style="text-align:center;padding:48px 20px;color:#94a3b8">
    <i class="fa-solid fa-location-dot" style="display:block;font-size:40px;color:#c7d2fe;margin-bottom:12px"></i>
    <p>暂无校区，请先添加总校或分校</p>
  </div>
<?php else: ?>
<div class="cl-list">
<?php foreach ($data['campuses'] as $c): ?>
  <article class="cl-card">
    <div class="cl-icon <?= (int)$c['is_head'] === 1 ? 'is-head' : '' ?>">
      <i class="fa-solid fa-<?= (int)$c['is_head'] === 1 ? 'building-columns' : 'map-pin' ?>"></i>
    </div>
    <div class="cl-body">
      <div class="cl-name">
        <?= $e($c['name']) ?>
        <?php if ((int)$c['is_head'] === 1): ?><span class="cl-tag head">总校</span>
        <?php else: ?><span class="cl-tag branch">分校</span><?php endif; ?>
        <?php if ((int)$c['status'] !== 1): ?><span class="cl-tag off">停用</span><?php endif; ?>
      </div>
      <div class="cl-meta">
        <span><i class="fa-solid fa-hashtag"></i><?= $e($c['code']) ?></span>
        <span><i class="fa-solid fa-phone"></i><?= $e($c['phone'] ?? '-') ?></span>
        <?php $cap = (int)($c['class_time_max_students'] ?? 0); ?>
        <span><i class="fa-solid fa-users"></i>时段容纳 <?= $cap > 0 ? $cap . ' 人' : '不限' ?></span>
      </div>
      <div class="cl-meta cl-admin-meta">
        <?php $names = [];
        foreach ($data['admins'] as $a) if ((int)($a['campus_id'] ?? 0) === (int)$c['id']) $names[] = (string)($a['real_name'] ?: '#' . $a['id']); ?>
        <span><i class="fa-solid fa-user-shield"></i>
          <?= $names ? $e('校区管理员：' . implode('、', $names)) : '<em>暂未设置校区管理员</em>' ?>
        </span>
      </div>
    </div>
    <a class="cl-action" href="<?= $e(\App\Tenant\TenantResolver::url('system/campus/edit', ['id' => $c['id']])) ?>">编辑</a>
    <a class="cl-action" href="<?= $e(\App\Tenant\TenantResolver::url('system/campus/switch', ['id' => $c['id'], 'return' => 'campus'])) ?>">切换</a>
  </article>
<?php endforeach; ?>
</div>
<?php endif; ?>
<div class="cl-tip">
  <i class="fa-solid fa-circle-info"></i>
  总校教务可在顶部切换「全部校区」或指定分校；学生、老师归属某一分校后，仅在该分校范围内管理。
  <?php if (!empty($data['limits']['allow_branches'])): ?>
  <br>套餐允许开设分校，已用 <?= (int)$data['limits']['current_branches'] ?> / <?= (int)$data['limits']['max_branches'] ?> 个名额。
  <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
