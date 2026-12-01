<?php /** @var array $rows @var string $msg */
use App\Tenant\TenantResolver;
?>
<h1>推广人管理</h1>
<p><a href="<?= e(TenantResolver::url('/referral/promoters/add')) ?>">＋ 添加推广人</a></p>

<?php if ($msg === 'deleted'): ?><p style="color:#1cc88a;">推广人已删除</p><?php endif; ?>
<?php if ($msg === 'settled'): ?><p style="color:#1cc88a;">佣金已发放（已核销）</p><?php endif; ?>

<?php if ($rows === []): ?>
<p>暂无推广人数据</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>姓名</th><th>状态</th><th>推荐码</th><th>手机号</th><th>推荐人数</th><th>已缴费</th><th>待核销佣金</th><th>累计课时</th><th>操作</th></tr>
    <?php foreach ($rows as $p): ?>
    <tr>
        <td><?= e($p['name']) ?></td>
        <td><?= (int)$p['status'] === 1 ? '启用' : '禁用' ?></td>
        <td><b><?= e($p['code']) ?></b></td>
        <td><?= e($p['phone'] ?: '未绑定') ?></td>
        <td><?= (int)($p['ref_total'] ?? $p['total_referrals']) ?></td>
        <td><?= (int)($p['ref_paid'] ?? 0) ?></td>
        <td><?php if ((float)$p['total_commission'] > 0): ?><b style="color:#1cc88a;">¥<?= number_format((float)$p['total_commission'], 2) ?></b><?php else: ?>-<?php endif; ?></td>
        <td><?= (int)$p['total_lessons'] ?></td>
        <td>
            <a href="<?= e(TenantResolver::url('/referral/promoters/detail/' . $p['id'])) ?>">详情</a>
            <a href="<?= e(TenantResolver::url('/referral/promoters/edit/' . $p['id'])) ?>">编辑</a>
            <?php if ((float)$p['total_commission'] > 0): ?>
            <a href="<?= e(TenantResolver::url('/referral/promoters/settle/' . $p['id'])) ?>" onclick="return confirm('确定核销该推广人的佣金 ¥<?= number_format((float)$p['total_commission'], 2) ?>？')">核销</a>
            <?php endif; ?>
            <a href="<?= e(TenantResolver::url('/referral/promoters/delete/' . $p['id'])) ?>" onclick="return confirm('确定删除？')">删除</a>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
