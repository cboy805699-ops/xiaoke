<?php /** @var string $tab @var array $counts @var array $rows @var string $error @var int $page @var int $pages */
use App\Tenant\TenantResolver;
use Plugin\referral\services\WithdrawService;
?>
<h1>提现审核</h1>
<p><a href="<?= e(TenantResolver::url('/referral/settings')) ?>">佣金设置</a></p>

<?php if ($error !== ''): ?><p style="color:#e74a3b;"><b><?= e($error) ?></b></p><?php endif; ?>

<p>
    <?php foreach (['pending' => '待审核(' . $counts['pending'] . ')', 'approved' => '待打款(' . $counts['approved'] . ')', 'done' => '已处理', 'all' => '全部'] as $k => $label): ?>
    <a href="<?= e(TenantResolver::url('/referral/withdraw-review', ['tab' => $k])) ?>"<?= $tab === $k ? ' style="font-weight:700;"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</p>
<p style="color:#888;font-size:13px;">流程：审核通过后线下转账，再上传打款凭证标记完结。拒绝会退回申请人佣金余额。</p>

<?php if ($rows === []): ?>
<p>暂无记录</p>
<?php else: ?>
<table border="1" cellpadding="6" cellspacing="0">
    <tr><th>金额</th><th>申请人</th><th>状态</th><th>收款信息</th><th>申请时间</th><th>备注 / 结果</th><th>操作</th></tr>
    <?php foreach ($rows as $row): ?>
    <?php
        $st = (int)$row['status'];
        $voucher = trim((string)($row['voucher_url'] ?: $row['voucher_path'] ?: ''));
    ?>
    <tr>
        <td><b>¥<?= number_format((float)$row['amount'], 2) ?></b></td>
        <td><?= e($row['user_name'] ?: $row['username'] ?: ('用户#' . $row['user_id'])) ?><?php if (!empty($row['phone'])): ?><br><span style="color:#888;"><?= e($row['phone']) ?></span><?php endif; ?></td>
        <td><?= e(WithdrawService::label($st)) ?></td>
        <td><?= e($row['payee_channel']) ?> / <?= e($row['payee_name']) ?> / <?= e($row['payee_account']) ?></td>
        <td><?= e(substr((string)$row['created_at'], 0, 16)) ?></td>
        <td>
            <?php if (!empty($row['apply_remark'])): ?>备注：<?= e($row['apply_remark']) ?><br><?php endif; ?>
            <?php if ($st === WithdrawService::STATUS_REJECTED && !empty($row['reject_reason'])): ?>
                拒绝原因：<?= e($row['reject_reason']) ?>
            <?php elseif ($st === WithdrawService::STATUS_PAID && $voucher !== ''): ?>
                <a href="<?= e($voucher) ?>" target="_blank" rel="noopener">打款凭证</a>
                <?php if (!empty($row['paid_at'])): ?> · <?= e(substr((string)$row['paid_at'], 0, 16)) ?><?php endif; ?>
            <?php endif; ?>
        </td>
        <td>
            <?php if ($st === WithdrawService::STATUS_PENDING): ?>
            <form method="post" action="<?= e(TenantResolver::url('/referral/withdraw-review')) ?>" style="display:inline;">
                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                <input type="hidden" name="op" value="approve">
                <button type="submit">通过</button>
            </form>
            <form method="post" action="<?= e(TenantResolver::url('/referral/withdraw-review')) ?>" style="display:inline;" onsubmit="return confirm('确认拒绝并退回余额？');">
                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                <input type="hidden" name="op" value="reject">
                <input type="text" name="reject_reason" placeholder="拒绝原因" maxlength="255">
                <button type="submit">拒绝</button>
            </form>
            <?php elseif ($st === WithdrawService::STATUS_APPROVED): ?>
            <form method="post" action="<?= e(TenantResolver::url('/referral/withdraw-review')) ?>" enctype="multipart/form-data">
                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                <input type="hidden" name="op" value="complete">
                <input type="file" name="voucher" accept="image/*,.pdf" required>
                <button type="submit">上传凭证并完结</button>
            </form>
            <?php else: ?>
            -
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($pages > 1): ?>
<p>
    <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/withdraw-review', ['tab' => $tab, 'page' => $page - 1])) ?>">上一页</a><?php endif; ?>
    第 <?= $page ?> / <?= $pages ?> 页
    <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/withdraw-review', ['tab' => $tab, 'page' => $page + 1])) ?>">下一页</a><?php endif; ?>
</p>
<?php endif; ?>
