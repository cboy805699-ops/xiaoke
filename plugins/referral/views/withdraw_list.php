<?php
/** @var array $rows @var int $page @var int $pages */
use App\Tenant\TenantResolver;
use Plugin\referral\services\WithdrawService;

require __DIR__ . '/../../portal/views/_layout.php';
portal_layout_header('我的提现', 'page-referral', '/assets/portal/css/referral-pages.css?v=20261207');
?>
<div class="rf-page">
    <section class="rf-section">
        <h2 class="rf-section-title"><i class="fa-solid fa-clock-rotate-left"></i> 我的提现</h2>
        <a class="rf-more rf-more-top" href="<?= e(TenantResolver::url('/referral/withdraw')) ?>">申请提现 <i class="fa-solid fa-plus"></i></a>
        <?php if ($rows === []): ?>
        <div class="rf-empty"><i class="fa-regular fa-rectangle-list"></i><p>暂无提现记录</p><a href="<?= e(TenantResolver::url('/referral/withdraw')) ?>">去申请</a></div>
        <?php else: ?>
        <div class="rf-card rf-flush">
            <?php foreach ($rows as $row): ?>
            <?php $voucher = trim((string)($row['voucher_url'] ?: $row['voucher_path'] ?: '')); ?>
            <div class="rf-withdraw">
                <div class="rf-withdraw-hd">
                    <strong>¥<?= number_format((float)$row['amount'], 2) ?></strong>
                    <span class="rf-tag <?= (int)$row['status'] === WithdrawService::STATUS_PAID ? 'is-ok' : '' ?>"><?= e(WithdrawService::label((int)$row['status'])) ?></span>
                </div>
                <div class="rf-withdraw-meta">
                    <?= e($row['payee_channel']) ?> · <?= e($row['payee_name']) ?> · <?= e($row['payee_account']) ?>
                </div>
                <div class="rf-withdraw-time"><?= e(substr((string)$row['created_at'], 0, 16)) ?></div>
                <?php if (!empty($row['apply_remark'])): ?><div class="rf-withdraw-note">备注：<?= e($row['apply_remark']) ?></div><?php endif; ?>
                <?php if ((int)$row['status'] === WithdrawService::STATUS_REJECTED && !empty($row['reject_reason'])): ?>
                    <div class="rf-withdraw-note is-danger">拒绝原因：<?= e($row['reject_reason']) ?></div>
                <?php elseif ((int)$row['status'] === WithdrawService::STATUS_PAID && $voucher !== ''): ?>
                    <a class="rf-withdraw-voucher" href="<?= e($voucher) ?>" target="_blank" rel="noopener">查看打款凭证 <i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ($pages > 1): ?>
        <div class="rf-pager">
            <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/withdraw-list', ['page' => $page - 1])) ?>">上一页</a><?php endif; ?>
            <span>第 <?= $page ?> / <?= $pages ?> 页</span>
            <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/withdraw-list', ['page' => $page + 1])) ?>">下一页</a><?php endif; ?>
        </div>
        <?php endif; ?>
    </section>
</div>
<?php portal_layout_footer('referral'); ?>
