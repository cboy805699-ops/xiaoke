<?php /** @var array $student @var array $records */ use App\Tenant\TenantResolver; ?>
<h1>积分明细：<?= e($student['real_name']) ?>（<?= e($student['username']) ?>）</h1>
<p><a href="<?= e(TenantResolver::url('/points')) ?>">返回学员列表</a></p>
<table border="1" cellpadding="6" cellspacing="0">
    <tr>
        <th>操作</th><th colspan="2">手动调整</th><th colspan="2">代兑换</th>
    </tr>
    <tr>
        <td>
            <form method="post" action="<?= e(TenantResolver::url('/points/manage/' . $student['id'])) ?>" style="display:inline">
                <input type="hidden" name="action" value="add">
                <input type="number" name="points" placeholder="增加积分" min="1" required> <button type="submit">+ 增加</button>
            </form>
            <form method="post" action="<?= e(TenantResolver::url('/points/manage/' . $student['id'])) ?>" style="display:inline">
                <input type="hidden" name="action" value="subtract">
                <input type="number" name="points" placeholder="扣减积分" min="1" required> <button type="submit">- 扣减</button>
            </form>
        </td>
    </tr>
</table>
<form method="post" action="<?= e(TenantResolver::url('/points/manage/' . $student['id'])) ?>" style="margin-top:8px">
    <input type="hidden" name="action" value="exchange">
    代兑换：商品 ID <input type="number" name="product_id" min="1" required>
    积分 <input type="number" name="points" min="1" required>
    <button type="submit">兑换</button> <small>（商品 ID 见商品管理）</small>
</form>
<h3>兑换待核销</h3>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>ID</th><th>描述</th><th>积分</th><th>时间</th><th>操作</th></tr>
    <?php $pending = array_filter($records, static fn($r) => $r['type'] === 'exchange' && (int)$r['exchange_status'] === 0); ?>
    <?php if ($pending === []): ?><tr><td colspan="5">暂无待核销兑换</td></tr><?php endif; ?>
    <?php foreach ($pending as $r): ?>
    <tr>
        <td><?= (int)$r['id'] ?></td>
        <td><?= e($r['description']) ?></td>
        <td><?= (int)$r['points'] ?></td>
        <td><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
        <td>
            <form method="post" action="<?= e(TenantResolver::url('/points/manage/' . $student['id'])) ?>" style="display:inline">
                <input type="hidden" name="action" value="verify"><input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>">
                <button type="submit">核销</button>
            </form>
            <form method="post" action="<?= e(TenantResolver::url('/points/manage/' . $student['id'])) ?>" style="display:inline">
                <input type="hidden" name="action" value="return"><input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>">
                <button type="submit" onclick="return confirm('退回将补回积分并恢复库存，确认？')">退回</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<h3>全部流水（最近 100 条）</h3>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>ID</th><th>积分</th><th>类型</th><th>说明</th><th>兑换状态</th><th>时间</th></tr>
    <?php $typeNames = ['manual' => '手动', 'exchange' => '兑换', 'homework' => '作业', 'checkin' => '打卡', 'recharge' => '充值']; ?>
    <?php $esNames = [0 => '', 1 => '（已核销）', 2 => '（已退回）']; ?>
    <?php foreach ($records as $r): ?>
    <tr>
        <td><?= (int)$r['id'] ?></td>
        <td><?= (int)$r['points'] > 0 ? '+' : '' ?><?= (int)$r['points'] ?></td>
        <td><?= e($typeNames[$r['type']] ?? $r['type']) ?></td>
        <td><?= e($r['description'] ?: '-') ?></td>
        <td><?= e($esNames[(int)$r['exchange_status']] ?? '') ?></td>
        <td><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
    </tr>
    <?php endforeach; ?>
</table>
