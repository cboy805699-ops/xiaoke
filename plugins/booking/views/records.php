<?php
/**
 * 预约记录（旧 pages/booking_record_list.php 逐项复刻 · PARITY-R1 §1.3 批次 D）。
 * 结构对齐旧版：状态筛选条（全部/待处理/已联系/已成交/已失效，active 高亮）→
 * 记录卡（姓名 + 状态徽标 / 电话 + 提交时间 / 其余字段键值串——排除 name/phone/message/姓名/
 * 手机号/手机/电话/备注 七个 key / 备注行 / 跟进表单：状态下拉 + 备注 + 更新）→ 分页（20/页）。
 * 「删除记录」入口为 R1-D2 裁定保留的新版增量（POST+CSRF+confirm，验收单标注）。
 *
 * @var array $rows @var int $status @var int $page @var int $pages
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
admin_layout_header('预约记录', '教务', '', false);
?>
<style>
.bkr-filter{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
.bkr-btn{display:inline-flex;align-items:center;padding:7px 14px;border-radius:999px;background:var(--xk-card-bg,#fff);color:#666;font-size:13px;text-decoration:none;border:1px solid #e8ecf4}
.bkr-btn.active{background:var(--xk-primary);color:#fff;border-color:var(--xk-primary)}
.bkr-card{background:var(--xk-card-bg,#fff);border-radius:16px;padding:16px;margin-top:12px;border:1px solid var(--xk-border,#e5e7eb)}
.bkr-head{display:flex;align-items:center;gap:10px}
.bkr-name{font-size:15px;font-weight:600;color:var(--xk-text,#333);flex:1}
.bkr-meta{margin-top:8px;font-size:11px;color:var(--xk-muted,#94a3b8);word-break:break-all}
.bkr-content{margin-top:8px;font-size:12px;color:var(--xk-text-2,#64748b);line-height:1.8;word-break:break-all}
.bkr-remark{margin-top:8px;font-size:12px;color:var(--xk-muted,#94a3b8)}
.bkr-actions{margin-top:12px;padding-top:12px;border-top:1px solid var(--xk-border,#f0f2f7)}
.bkr-form{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.bkr-select,.bkr-input{border:1px solid #e4e8f0;border-radius:8px;padding:7px 10px;font-size:13px;outline:none;background:#fafbfc}
.bkr-select:focus,.bkr-input:focus{border-color:var(--xk-primary);box-shadow:0 0 0 3px rgba(78,115,223,.1)}
.bkr-empty{padding:28px 0;text-align:center;color:var(--xk-muted,#94a3b8);font-size:13px}
.bkr-empty i{display:block;font-size:26px;margin-bottom:8px;color:#c7d2fe}
.xk-tag-info{background:#eff6ff;color:#1d4ed8}
/* 手机端跟进区：下拉/备注占满整行，更新+删除按钮独立成行，不再挤在一行 */
@media (max-width:720px){
  .bkr-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
  .bkr-form{flex:1 1 100%;gap:8px}
  .bkr-form .bkr-select,.bkr-form .bkr-input{flex:1 1 140px;min-width:0}
}
</style>

<div class="xk-page-head">
  <h1><i class="fa-solid fa-calendar-check"></i>预约记录</h1>
  <div class="xk-page-actions">
    <a href="<?= e(TenantResolver::url('/booking')) ?>" class="xk-btn xk-btn-ghost xk-btn-sm"><i class="fa-solid fa-list-ul"></i> 表单字段</a>
  </div>
</div>

<?php admin_layout_flash($flash); ?>

<div class="bkr-filter">
  <a href="<?= e(TenantResolver::url('/booking/records')) ?>" class="bkr-btn<?= $status === 0 ? ' active' : '' ?>">全部</a>
  <?php foreach (BookingController::STATUSES as $s => $label): ?>
  <a href="<?= e(TenantResolver::url('/booking/records', ['status' => $s])) ?>" class="bkr-btn<?= $status === $s ? ' active' : '' ?>"><?= e((string)$label) ?></a>
  <?php endforeach; ?>
</div>

<?php if ($rows === []): ?>
<div class="bkr-card"><div class="bkr-empty"><i class="fa-solid fa-calendar-xmark"></i>暂无预约记录</div></div>
<?php else: ?>
<?php foreach ($rows as $r): ?>
<?php $data = BookingController::normalizeFormData((string)($r['form_data'] ?? '')); ?>
<div class="bkr-card">
  <div class="bkr-head">
    <div class="bkr-name"><?= e((string)($data['name'] ?? '') !== '' ? (string)$data['name'] : '—') ?></div>
    <span class="xk-tag <?= e(BookingController::statusBadgeClass((int)$r['status'])) ?>">
      <?= e(BookingController::STATUSES[(int)$r['status']] ?? '未知') ?>
    </span>
  </div>
  <div class="bkr-meta">
    <?php $bkrPhone = trim((string)($data['phone'] ?? '')); ?>
    <?php if ($bkrPhone !== ''): ?>电话：<?= e($bkrPhone) ?> · <?php endif; ?>提交时间：<?= e(date('Y-m-d H:i', strtotime((string)$r['created_at']))) ?>
  </div>
  <div class="bkr-content">
    <?php foreach ($data as $key => $value): ?>
    <?php if (is_scalar($value) && (string)$value !== '' && !in_array((string)$key, BookingController::EXCLUDED_KEYS, true)): ?>
    <?= e((string)$key) ?>：<?= e((string)$value) ?>；
    <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php if (!empty($r['remark'])): ?>
  <div class="bkr-remark">备注：<?= e((string)$r['remark']) ?></div>
  <?php endif; ?>
  <div class="bkr-actions">
    <form method="post" action="<?= e(TenantResolver::url('/booking/records/status/' . $r['id'])) ?>" class="bkr-form">
      <?= Csrf::field() ?>
      <input type="hidden" name="status" value="<?= (int)$status ?>">
      <select name="new_status" class="bkr-select">
        <?php foreach (BookingController::STATUSES as $s => $label): ?>
        <option value="<?= (int)$s ?>" <?= (int)$r['status'] === (int)$s ? 'selected' : '' ?>><?= e((string)$label) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="text" name="remark" placeholder="备注" value="<?= e((string)($r['remark'] ?? '')) ?>" class="bkr-input" size="14">
      <button type="submit" class="xk-btn xk-btn-primary xk-btn-sm">更新</button>
    </form>
    <form method="post" action="<?= e(TenantResolver::url('/booking/records/delete/' . $r['id'])) ?>" style="display:inline" onsubmit="return confirm('确认删除该记录？')">
      <?= Csrf::field() ?>
      <button type="submit" class="xk-btn xk-btn-danger xk-btn-sm"><i class="fa-solid fa-trash"></i> 删除</button>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php if ($pages > 1): ?>
<div class="xk-pager" style="margin-top:14px">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <?php if ($i === $page): ?><span class="xk-btn xk-btn-primary xk-btn-sm"><?= $i ?></span>
    <?php else: ?><a class="xk-btn xk-btn-ghost xk-btn-sm" href="<?= e(TenantResolver::url('/booking/records', array_merge(['page' => $i], $status > 0 ? ['status' => $status] : []))) ?>"><?= $i ?></a><?php endif; ?>
  <?php endfor; ?>
</div>
<?php endif; ?>

<?php admin_layout_footer(); ?>
