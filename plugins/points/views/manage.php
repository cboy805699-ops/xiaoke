<?php
/**
 * 学员积分管理（旧 pages/student_points_manage.php 逐卡复刻 · PARITY-R1 §4.1 批次 B）。
 * 结构对齐旧版：页头学员名徽标 → 积分总卡 → 待核销兑换卡（红框+计数，核销/退回 confirm）→
 * 商品兑换卡（右上「管理商品」，网格缺货标/积分不足置灰，confirm「确定兑换…将扣除 N 积分」）→
 * 积分调整卡（增加/扣减，扣减 max=当前积分，备注+confirm）→ 积分明细卡（最近 50 条，徽标三态，±分值）。
 * POST 结果走 flash（同旧 session 键），文案与旧版页内 alert 一致。
 *
 * @var array $student @var array $records @var array $pending @var array $products @var int $balance
 */
use App\Auth\Session;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$flash = Session::get('flash');
if ($flash !== null) {
    Session::forget('flash');
}

$manageUrl = TenantResolver::url('/points/manage/' . $student['id']);
$productsUrl = TenantResolver::url('/points/products');
$balance = (int)$balance;
admin_layout_header('积分管理', '教务', '', false);
?>
<style>
/* 旧 student_points_manage.css 结构语义的 xk- 令牌等价实现（页面内 scoped，不影响全局） */
.spm-summary{background:var(--xk-card-bg,#fff);border:1px solid var(--xk-border,#e5e7eb);border-radius:14px;padding:18px;text-align:center;margin-top:14px}
.spm-summary-label{font-size:13px;color:var(--xk-muted,#6b7280)}
.spm-summary-value{font-size:34px;font-weight:700;line-height:1.3;color:var(--xk-text,#111827)}
.spm-summary-unit{font-size:12px;color:var(--xk-muted,#6b7280)}
.spm-pending{border:2px solid #e74a3b !important}
.spm-pending .xk-card-head strong{color:#e74a3b}
.spm-item{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-top:1px solid var(--xk-border,#e5e7eb)}
.spm-item:first-of-type{border-top:0}
.spm-desc{font-weight:600}
.spm-meta{font-size:12px;color:var(--xk-muted,#6b7280);margin-top:2px}
.spm-actions{display:flex;gap:8px;align-items:flex-start;white-space:nowrap}
.spm-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;padding:12px 16px}
.spm-ex{border:1px solid var(--xk-border,#e5e7eb);border-radius:12px;overflow:hidden;display:flex;flex-direction:column;background:var(--xk-card-bg,#fff)}
.spm-ex.insufficient{opacity:.55}
.spm-ex-img{position:relative;height:96px;background:#f3f4f6;display:flex;align-items:center;justify-content:center;font-size:26px;color:#d1d5db}
.spm-ex-img img{width:100%;height:100%;object-fit:cover}
.spm-stock-out{position:absolute;top:6px;left:6px;background:#e74a3b;color:#fff;font-size:11px;padding:2px 6px;border-radius:6px}
.spm-ex-info{padding:8px 10px 4px}
.spm-ex-name{font-weight:600;font-size:13px;word-break:break-all}
.spm-ex-meta{display:flex;justify-content:space-between;font-size:12px;color:var(--xk-muted,#6b7280);margin-top:4px}
.spm-ex-foot{padding:6px 10px 10px;margin-top:auto;text-align:center}
.spm-insufficient{display:block;font-size:12px;color:var(--xk-muted,#6b7280)}
.spm-adjust{display:grid;grid-template-columns:1fr 1fr;gap:14px;padding:0 16px 16px}
@media (max-width:640px){.spm-adjust{grid-template-columns:1fr}}
.spm-adjust-block{border:1px solid var(--xk-border,#e5e7eb);border-radius:12px;padding:12px}
.spm-adjust-heading{font-weight:600;margin-bottom:8px}
.spm-adjust-add .spm-adjust-heading{color:var(--xk-primary)}
.spm-adjust-sub .spm-adjust-heading{color:#e74a3b}
.spm-adjust-block .xk-form-row{margin:0 0 8px}
.spm-adjust-block .xk-input{width:100%}
.spm-adjust-block .xk-btn{width:100%;justify-content:center}
.spm-record-badge{display:inline-block;font-size:11px;padding:1px 6px;border-radius:6px;margin-left:6px;vertical-align:1px}
.spm-record-badge.pending{background:#fef3c7;color:#92400e}
.spm-record-badge.done{background:#d1fae5;color:#065f46}
.spm-record-badge.returned{background:#e5e7eb;color:#374151}
.spm-points-pos{color:#059669;font-weight:600}
.spm-points-neg{color:#e74a3b;font-weight:600}
</style>

<div class="xk-page-head">
  <h1><i class="fa-solid fa-star"></i>积分管理
    <span class="xk-tag"><?= e($student['real_name']) ?></span>
  </h1>
</div>

<?php admin_layout_flash($flash); ?>

<div class="xk-card xk-card-flush" style="padding:0;border:0">
  <!-- 积分总卡（旧 spm-summary-card） -->
  <div class="spm-summary">
    <div class="spm-summary-label"><?= e($student['real_name']) ?> 的积分</div>
    <div class="spm-summary-value"><?= $balance ?></div>
    <div class="spm-summary-unit">总积分</div>
  </div>
</div>

<?php if ($pending !== []): ?>
<!-- 待核销兑换卡（旧红框 detail-card） -->
<div class="xk-card xk-card-flush spm-pending" style="margin-top:14px">
  <div class="xk-card-head" style="padding:12px 16px"><strong><i class="fa-solid fa-clock"></i> 待核销兑换 (<?= count($pending) ?>)</strong></div>
  <div style="padding:0 16px 12px">
    <?php foreach ($pending as $pr): ?>
    <div class="spm-item">
      <div>
        <div class="spm-desc"><i class="fa-solid fa-gift"></i> <?= e($pr['description']) ?></div>
        <div class="spm-meta"><i class="fa-solid fa-clock"></i> <?= e((string)$pr['created_at']) ?> · <?= abs((int)$pr['points']) ?> 积分</div>
      </div>
      <div class="spm-actions">
        <form method="post" action="<?= e($manageUrl) ?>" onsubmit="return confirm('确定核销该兑换吗？')">
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="action" value="verify"><input type="hidden" name="record_id" value="<?= (int)$pr['id'] ?>">
            <button type="submit" class="xk-btn xk-btn-primary xk-btn-sm"><i class="fa-solid fa-check"></i> 核销</button>
        </form>
        <form method="post" action="<?= e($manageUrl) ?>" onsubmit="return confirm('确定退回该兑换吗？积分和库存将恢复')">
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="action" value="return"><input type="hidden" name="record_id" value="<?= (int)$pr['id'] ?>">
            <button type="submit" class="xk-btn xk-btn-danger xk-btn-sm"><i class="fa-solid fa-undo"></i> 退回</button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($products !== []): ?>
<!-- 商品兑换卡（旧 detail-card + product-exchange-grid） -->
<div class="xk-card xk-card-flush" style="margin-top:14px">
  <div class="xk-card-head" style="padding:12px 16px">
    <strong><i class="fa-solid fa-gift"></i> 商品兑换</strong>
    <a class="xk-link-btn" href="<?= e($productsUrl) ?>"><i class="fa-solid fa-cog"></i> 管理商品</a>
  </div>
  <div class="spm-grid">
    <?php foreach ($products as $p): ?>
    <?php $insufficient = ((int)$p['points'] > $balance || (int)$p['stock'] <= 0); ?>
    <div class="spm-ex<?= $insufficient ? ' insufficient' : '' ?>">
      <div class="spm-ex-img">
        <?php if ((string)$p['image_path'] !== ''): ?>
        <img src="<?= e($p['image_path']) ?>" alt="<?= e($p['name']) ?>">
        <?php else: ?>
        <div><i class="fa-solid fa-gift"></i></div>
        <?php endif; ?>
        <?php if ((int)$p['stock'] <= 0): ?><span class="spm-stock-out"><i class="fa-solid fa-box-open"></i> 缺货</span><?php endif; ?>
      </div>
      <div class="spm-ex-info">
        <div class="spm-ex-name"><?= e($p['name']) ?></div>
        <div class="spm-ex-meta">
          <span><i class="fa-solid fa-star"></i> <?= (int)$p['points'] ?> 积分</span>
          <span><i class="fa-solid fa-boxes-stacked"></i> <?= (int)$p['stock'] ?></span>
        </div>
      </div>
      <div class="spm-ex-foot">
        <?php if ((int)$p['stock'] <= 0): ?>
        <span class="spm-insufficient"><i class="fa-solid fa-box-open"></i> 缺货</span>
        <?php elseif ((int)$p['points'] <= $balance): ?>
        <form method="post" action="<?= e($manageUrl) ?>" onsubmit="return confirm('确定兑换「<?= e($p['name']) ?>」吗？将扣除 <?= (int)$p['points'] ?> 积分')">
            <?= \App\Core\Csrf::field() ?>
          <input type="hidden" name="action" value="exchange">
          <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
          <input type="hidden" name="points" value="<?= (int)$p['points'] ?>">
          <button type="submit" class="xk-btn xk-btn-primary xk-btn-sm" style="width:100%;justify-content:center"><i class="fa-solid fa-right-left"></i> 兑换</button>
        </form>
        <?php else: ?>
        <span class="spm-insufficient"><i class="fa-solid fa-star"></i> 积分不足</span>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<!-- 积分调整卡（旧 form-card spm-adjust-card：增加/扣减两块） -->
<div class="xk-card" style="margin-top:14px">
  <div class="xk-card-head"><strong>积分调整</strong></div>
  <div class="spm-adjust">
    <div class="spm-adjust-block spm-adjust-add">
      <div class="spm-adjust-heading"><i class="fa-solid fa-plus"></i> 增加积分</div>
      <form method="post" action="<?= e($manageUrl) ?>">
        <?= \App\Core\Csrf::field() ?>
        <input type="hidden" name="action" value="add">
        <div class="xk-form-row">
          <label class="xk-form-label" for="add_points">积分数量</label>
          <input class="xk-input" id="add_points" type="number" name="points" min="1" max="9999" required placeholder="请输入积分">
        </div>
        <div class="xk-form-row">
          <label class="xk-form-label" for="add_desc">备注</label>
          <input class="xk-input" id="add_desc" type="text" name="description" placeholder="选填，如：课堂奖励">
        </div>
        <button type="submit" class="xk-btn xk-btn-primary"><i class="fa-solid fa-plus"></i> 增加</button>
      </form>
    </div>
    <div class="spm-adjust-block spm-adjust-sub">
      <div class="spm-adjust-heading"><i class="fa-solid fa-minus"></i> 扣减积分</div>
      <form method="post" action="<?= e($manageUrl) ?>" onsubmit="return confirm('确定扣减积分吗？')">
        <?= \App\Core\Csrf::field() ?>
        <input type="hidden" name="action" value="subtract">
        <div class="xk-form-row">
          <label class="xk-form-label" for="sub_points">积分数量</label>
          <input class="xk-input" id="sub_points" type="number" name="points" min="1" max="<?= max(0, $balance) ?>" required placeholder="请输入积分">
        </div>
        <div class="xk-form-row">
          <label class="xk-form-label" for="sub_desc">备注</label>
          <input class="xk-input" id="sub_desc" type="text" name="description" placeholder="选填，如：玩具兑换">
        </div>
        <button type="submit" class="xk-btn xk-btn-danger"><i class="fa-solid fa-minus"></i> 扣减</button>
      </form>
    </div>
  </div>
</div>

<!-- 积分明细卡（旧 spm-records-card：最近 50 条、徽标三态、±分值） -->
<div class="xk-card xk-card-flush" style="margin-top:14px">
  <div class="xk-card-head" style="padding:12px 16px"><strong><i class="fa-solid fa-list"></i> 积分明细</strong></div>
  <?php if ($records === []): ?>
  <div class="xk-empty"><span class="xk-empty-icon"><i class="fa-solid fa-clock-rotate-left"></i></span><p>暂无积分记录</p></div>
  <?php else: ?>
  <div style="padding:0 16px 12px">
    <?php foreach ($records as $r):
        $statusLabel = '';
        if ($r['type'] === 'exchange') {
            $es = (int)($r['exchange_status'] ?? 0);
            if ($es === 0) $statusLabel = '<span class="spm-record-badge pending">待核销</span>';
            elseif ($es === 1) $statusLabel = '<span class="spm-record-badge done">已核销</span>';
            elseif ($es === 2) $statusLabel = '<span class="spm-record-badge returned">已退回</span>';
        }
        $pts = (int)$r['points'];
    ?>
    <div class="spm-item">
      <div>
        <div class="spm-desc"><?= e($student['real_name']) ?></div>
        <div><?= e((string)($r['description'] ?: '积分变动')) ?><?= $statusLabel ?></div>
        <div class="spm-meta"><?= e((string)$r['created_at']) ?></div>
      </div>
      <div class="<?= $pts > 0 ? 'spm-points-pos' : 'spm-points-neg' ?>" style="white-space:nowrap"><?= $pts > 0 ? '+' : '' ?><?= $pts ?>分</div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
