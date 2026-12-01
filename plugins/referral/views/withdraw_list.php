<?php /** @var array $rows @var int $page @var int $pages */
use App\Tenant\TenantResolver;
use Plugin\referral\services\WithdrawService;
?>
<h1>我的提现</h1>
<p><a href="<?= e(TenantResolver::url('/referral/withdraw')) ?>">申请提现</a></p>

<?php if ($rows === []): ?>
<p>暂无提现记录。<a href="<?= e(TenantResolver::url('/referral/withdraw')) ?>">去申请</a></p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>金额</th><th>状态</th><th>收款方式</th><th>收款人</th><th>收款账号</th><th>申请时间</th><th>备注 / 结果</th></tr>
    <?php foreach ($rows as $row): ?>
    <?php $voucher = trim((string)($row['voucher_url'] ?: $row['voucher_path'] ?: '')); ?>
    <tr>
        <td><b>¥<?= number_format((float)$row['amount'], 2) ?></b></td>
        <td><?= e(WithdrawService::label((int)$row['status'])) ?></td>
        <td><?= e($row['payee_channel']) ?></td>
        <td><?= e($row['payee_name']) ?></td>
        <td><?= e($row['payee_account']) ?></td>
        <td><?= e(substr((string)$row['created_at'], 0, 16)) ?></td>
        <td>
            <?php if (!empty($row['apply_remark'])): ?>备注：<?= e($row['apply_remark']) ?><br><?php endif; ?>
            <?php if ((int)$row['status'] === WithdrawService::STATUS_REJECTED && !empty($row['reject_reason'])): ?>
                拒绝原因：<?= e($row['reject_reason']) ?>
            <?php elseif ((int)$row['status'] === WithdrawService::STATUS_PAID && $voucher !== ''): ?>
                <a href="<?= e($voucher) ?>" target="_blank" rel="noopener">查看打款凭证</a>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($pages > 1): ?>
<p>
    <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/withdraw-list', ['page' => $page - 1])) ?>">上一页</a><?php endif; ?>
    第 <?= $page ?> / <?= $pages ?> 页
    <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/withdraw-list', ['page' => $page + 1])) ?>">下一页</a><?php endif; ?>
</p>
<?php endif; ?>
