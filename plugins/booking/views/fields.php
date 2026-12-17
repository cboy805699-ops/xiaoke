<?php
/**
 * 预约表单管理（旧 pages/booking_form_list.php 逐项复刻 · PARITY-R1 §1.1 批次 D）。
 * 结构对齐旧版：页头（标题 + 右上「+」新建）→ 表单字段列表卡（排序数字输入 / 类型徽标 +
 * field_name + 必填标 / 启停徽标 / 行内启停 POST（无 confirm）、编辑、删除 POST + confirm
 * 「确定删除？」/ 底部「保存排序」整表 form）→ 最近预约记录卡（最近 5 条 +「查看全部」）。
 * 行内启停与保存排序为本批补回的真缺口（R1-D3）；写操作均 POST+CSRF。
 *
 * @var array $rows @var array $recent
 */
use App\Auth\Session;
use App\Core\Csrf;
use App\Tenant\TenantResolver;
use Plugin\booking\controllers\BookingController;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$flash = Session::get('flash');
if ($flash !== null) {
    Session::forget('flash');
}
admin_layout_header('预约表单管理', '教务', '', false);
?>
<style>
.bkf-card{background:var(--xk-card-bg,#fff);border-radius:16px;padding:18px 16px;margin-top:12px;border:1px solid var(--xk-border,#e5e7eb)}
.bkf-card-head{display:flex;align-items:center;gap:8px;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid var(--xk-border,#f0f2f7);font-size:15px;font-weight:600;color:var(--xk-text,#333)}
.bkf-card-head i{color:var(--xk-primary)}
.bkf-card-head .bkf-all{margin-left:auto;font-size:13px;font-weight:400;color:var(--xk-info);text-decoration:none}
.bkf-item{display:flex;align-items:center;gap:12px;padding:12px 4px;border-bottom:1px solid var(--xk-border,#f0f2f7);flex-wrap:wrap}
.bkf-item:last-child{border-bottom:none}
.bkf-sort{flex-shrink:0}
.bkf-sort input{width:64px;border:1px solid #e4e8f0;border-radius:8px;padding:7px 8px;font-size:13px;text-align:center;outline:none}
.bkf-sort input:focus{border-color:var(--xk-primary);box-shadow:0 0 0 3px rgba(78,115,223,.1)}
.bkf-info{flex:1;min-width:160px}
.bkf-label{font-size:14px;font-weight:500;color:var(--xk-text,#333)}
.bkf-meta{display:flex;align-items:center;gap:8px;margin-top:4px;flex-wrap:wrap}
.bkf-type-badge{display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:999px;background:#eef2ff;color:var(--xk-primary-hover);font-size:11px}
.bkf-name{font-size:12px;color:var(--xk-muted,#94a3b8)}
.bkf-required{display:inline-flex;align-items:center;gap:3px;padding:2px 8px;border-radius:999px;background:#fef3c7;color:#b45309;font-size:11px}
.bkf-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.bkf-record{display:flex;align-items:center;gap:12px;padding:11px 4px;border-bottom:1px solid var(--xk-border,#f0f2f7)}
.bkf-record:last-child{border-bottom:none}
.bkf-avatar{flex-shrink:0;width:34px;height:34px;border-radius:50%;background:#eef2ff;color:var(--xk-primary-hover);display:flex;align-items:center;justify-content:center;font-size:14px}
.bkf-rinfo{flex:1;min-width:0;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.bkf-rname{font-size:14px;color:var(--xk-text,#333)}
.bkf-rphone{font-size:12px;color:var(--xk-muted,#94a3b8)}
.bkf-rtime{flex-shrink:0;font-size:12px;color:var(--xk-muted,#94a3b8)}
.bkf-empty{padding:28px 0;text-align:center;color:var(--xk-muted,#94a3b8);font-size:13px}
.bkf-empty i{display:block;font-size:26px;margin-bottom:8px;color:#c7d2fe}
.bkf-save{width:100%;justify-content:center;margin-top:14px}
.xk-tag-info{background:#eff6ff;color:#1d4ed8}
</style>

<div class="xk-page-head">
  <h1><i class="fa-solid fa-calendar"></i>预约表单管理</h1>
  <div class="xk-page-actions">
    <a href="<?= e(TenantResolver::url('/booking/fields/create')) ?>" class="xk-btn xk-btn-success xk-btn-sm"><i class="fa-solid fa-plus"></i> 新建表单字段</a>
  </div>
</div>

<?php admin_layout_flash($flash); ?>

<div class="bkf-card">
  <div class="bkf-card-head"><i class="fa-solid fa-list-ul"></i> 表单字段列表</div>
  <?php if ($rows === []): ?>
  <div class="bkf-empty"><i class="fa-solid fa-file-circle-plus"></i>暂无表单字段，请添加</div>
  <?php else: ?>
  <form method="post" action="<?= e(TenantResolver::url('/booking/fields/sort')) ?>" id="sort_form">
    <?= Csrf::field() ?>
    <?php foreach ($rows as $f): ?>
    <?php
    // 二期B（口径修正）：通用行(campus_id=0)归总校长管理；分校视图下只读展示
    $canManage = \Plugin\system\CampusScope::isAll() || (int)$f['campus_id'] === \Plugin\system\CampusScope::current();
    ?>
    <div class="bkf-item">
      <div class="bkf-sort"><input type="number" name="sort[<?= (int)$f['id'] ?>]" value="<?= (int)$f['sort_order'] ?>" min="0"<?= $canManage ? '' : ' disabled' ?>></div>
      <div class="bkf-info">
        <div class="bkf-label"><?= e((string)$f['field_label']) ?></div>
        <div class="bkf-meta">
          <span class="bkf-type-badge"><i class="fa-solid fa-font"></i> <?= e((string)$f['field_type']) ?></span>
          <span class="bkf-name"><?= e((string)$f['field_name']) ?></span>
          <?php $bid = (int)($f['campus_id'] ?? 0); ?>
          <?php if ($bid === 0): ?>
          <span class="xk-tag xk-tag-muted">通用</span>
          <?php else: ?>
          <span class="xk-tag xk-tag-info"><?= e((string)($campusNames[$bid] ?? ('校区#' . $bid))) ?></span>
          <?php endif; ?>
          <?php if ((int)$f['is_required'] === 1): ?>
          <span class="bkf-required"><i class="fa-solid fa-star"></i> 必填</span>
          <?php endif; ?>
        </div>
      </div>
      <div>
        <?php if ((int)$f['status'] === 1): ?>
        <span class="xk-tag xk-tag-success"><i class="fa-solid fa-check"></i> 启用</span>
        <?php else: ?>
        <span class="xk-tag xk-tag-muted"><i class="fa-solid fa-ban"></i> 禁用</span>
        <?php endif; ?>
      </div>
      <div class="bkf-actions">
        <?php if (!$canManage): ?>
        <span class="xk-tag xk-tag-muted"><i class="fa-solid fa-lock"></i> 总校管理</span>
        <?php else: ?>
        <form method="post" action="<?= e(TenantResolver::url('/booking/fields/toggle/' . $f['id'])) ?>" style="display:inline">
          <?= Csrf::field() ?>
          <input type="hidden" name="status" value="<?= (int)$f['status'] === 1 ? 0 : 1 ?>">
          <button type="submit" class="xk-btn xk-btn-sm <?= (int)$f['status'] === 1 ? 'xk-btn-ghost' : 'xk-btn-primary' ?>">
            <i class="fa-solid fa-<?= (int)$f['status'] === 1 ? 'toggle-off' : 'toggle-on' ?>"></i> <?= (int)$f['status'] === 1 ? '禁用' : '启用' ?>
          </button>
        </form>
        <a href="<?= e(TenantResolver::url('/booking/fields/edit/' . $f['id'])) ?>" class="xk-btn xk-btn-ghost xk-btn-sm"><i class="fa-solid fa-pen-to-square"></i> 编辑</a>
        <form method="post" action="<?= e(TenantResolver::url('/booking/fields/delete/' . $f['id'])) ?>" style="display:inline" onsubmit="return confirm('确定删除？')">
          <?= Csrf::field() ?>
          <button type="submit" class="xk-btn xk-btn-danger xk-btn-sm"><i class="fa-solid fa-trash"></i> 删除</button>
        </form>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
    <button type="submit" class="xk-btn xk-btn-primary bkf-save"><i class="fa-solid fa-floppy-disk"></i> 保存排序</button>
  </form>
  <?php endif; ?>
</div>

<div class="bkf-card">
  <div class="bkf-card-head">
    <i class="fa-solid fa-clock-rotate-left"></i> 最近预约记录
    <a class="bkf-all" href="<?= e(TenantResolver::url('/booking/records')) ?>"><i class="fa-solid fa-arrow-right"></i> 查看全部</a>
  </div>
  <?php if ($recent === []): ?>
  <div class="bkf-empty"><i class="fa-solid fa-calendar-check"></i>暂无预约记录</div>
  <?php else: ?>
  <?php foreach ($recent as $r): ?>
  <?php $data = BookingController::normalizeFormData((string)($r['form_data'] ?? '')); ?>
  <div class="bkf-record">
    <div class="bkf-avatar"><i class="fa-solid fa-user"></i></div>
    <div class="bkf-rinfo">
      <span class="bkf-rname"><?= e((string)($data['name'] ?? '') !== '' ? (string)$data['name'] : '—') ?></span>
      <span class="bkf-rphone"><?= e((string)($data['phone'] ?? '-')) ?></span>
    </div>
    <span class="xk-tag <?= e(BookingController::statusBadgeClass((int)$r['status'])) ?>">
      <?= e(BookingController::STATUSES[(int)$r['status']] ?? '未知') ?>
    </span>
    <div class="bkf-rtime"><?= e(date('m-d H:i', strtotime((string)$r['created_at']))) ?></div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php admin_layout_footer(); ?>
