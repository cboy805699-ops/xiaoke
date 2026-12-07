<?php
/** @var array $student @var array $records */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('积分明细', '教务', TenantResolver::url('/points'));
$manageUrl = TenantResolver::url('/points/manage/' . $student['id']);
$typeNames = ['manual' => '手动', 'exchange' => '兑换', 'homework' => '作业', 'checkin' => '打卡', 'recharge' => '充值'];
$esNames = [0 => '', 1 => '（已核销）', 2 => '（已退回）'];
$pending = array_filter($records, static fn($r) => $r['type'] === 'exchange' && (int)$r['exchange_status'] === 0);
?>
<div class="xk-card">
    <div class="xk-card-head"><strong><?= e($student['real_name']) ?>（<?= e($student['username']) ?>）</strong></div>
    <div class="xk-form-row">
        <form class="xk-form-row" method="post" action="<?= e($manageUrl) ?>">
            <input type="hidden" name="action" value="add">
            <label class="xk-form-label" for="ptsAdd">增加积分</label>
            <input class="xk-input" id="ptsAdd" type="number" name="points" placeholder="增加积分" min="1" required>
            <button class="xk-btn xk-btn-primary" type="submit">+ 增加</button>
        </form>
        <form class="xk-form-row" method="post" action="<?= e($manageUrl) ?>">
            <input type="hidden" name="action" value="subtract">
            <label class="xk-form-label" for="ptsSub">扣减积分</label>
            <input class="xk-input" id="ptsSub" type="number" name="points" placeholder="扣减积分" min="1" required>
            <button class="xk-btn xk-btn-danger" type="submit">- 扣减</button>
        </form>
    </div>
    <form class="xk-form-row" method="post" action="<?= e($manageUrl) ?>" style="margin-top:14px">
        <input type="hidden" name="action" value="exchange">
        <span class="xk-form-label">代兑换</span>
        <input class="xk-input" type="number" name="product_id" placeholder="商品 ID" min="1" required aria-label="商品 ID">
        <input class="xk-input" type="number" name="points" placeholder="积分数" min="1" required aria-label="积分">
        <button class="xk-btn xk-btn-primary" type="submit">兑换</button>
        <span class="xk-muted">商品 ID 见商品管理</span>
    </form>
</div>

<div class="xk-card xk-card-flush" style="margin-top:14px">
    <div class="xk-card-head" style="padding:12px 16px"><strong>兑换待核销</strong></div>
    <table class="xk-table">
        <thead><tr><th>ID</th><th>描述</th><th>积分</th><th>时间</th><th>操作</th></tr></thead>
        <tbody>
        <?php if ($pending === []): ?><tr><td colspan="5" class="xk-muted">暂无待核销兑换</td></tr><?php endif; ?>
        <?php foreach ($pending as $r): ?>
        <tr>
            <td class="xk-num"><?= (int)$r['id'] ?></td>
            <td><?= e($r['description']) ?></td>
            <td class="xk-num"><?= (int)$r['points'] ?></td>
            <td><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
            <td>
                <div class="xk-list-actions">
                    <form method="post" action="<?= e($manageUrl) ?>">
                        <input type="hidden" name="action" value="verify"><input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>">
                        <button class="xk-btn xk-btn-sm xk-btn-primary" type="submit">核销</button>
                    </form>
                    <form method="post" action="<?= e($manageUrl) ?>">
                        <input type="hidden" name="action" value="return"><input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>">
                        <button class="xk-btn xk-btn-sm xk-btn-ghost" type="submit" onclick="return confirm('退回将补回积分并恢复库存，确认？')">退回</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="xk-card xk-card-flush" style="margin-top:14px">
    <div class="xk-card-head" style="padding:12px 16px"><strong>全部流水（最近 100 条）</strong></div>
    <table class="xk-table">
        <thead><tr><th>ID</th><th>积分</th><th>类型</th><th>说明</th><th>兑换状态</th><th>时间</th></tr></thead>
        <tbody>
        <?php foreach ($records as $r): ?>
        <tr>
            <td class="xk-num"><?= (int)$r['id'] ?></td>
            <td class="xk-num"><?= (int)$r['points'] > 0 ? '+' : '' ?><?= (int)$r['points'] ?></td>
            <td><?= e($typeNames[$r['type']] ?? $r['type']) ?></td>
            <td><?= e($r['description'] ?: '-') ?></td>
            <td><?= e($esNames[(int)$r['exchange_status']] ?? '') ?></td>
            <td><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php admin_layout_footer(); ?>
