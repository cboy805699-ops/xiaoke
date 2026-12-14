<?php
/** @var string $tab @var array $counts @var array $rows @var string $error @var int $page @var int $pages */
use App\Tenant\TenantResolver;
use Plugin\referral\services\WithdrawService;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('提现审核', '教务', '', false);
$reviewUrl = TenantResolver::url('/referral/withdraw-review');
$tabs = ['pending' => '待审核(' . $counts['pending'] . ')', 'approved' => '待打款(' . $counts['approved'] . ')', 'done' => '已处理', 'all' => '全部'];
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-clipboard-check"></i>提现审核</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-ghost xk-btn-sm" href="<?= e(TenantResolver::url('portal/admin-home')) ?>">返回</a>
    <a class="xk-btn xk-btn-ghost xk-btn-sm" href="<?= e(TenantResolver::url('/referral/settings')) ?>"><i class="fa-solid fa-cog"></i> 佣金设置</a>
  </div>
</div>
<?php if ($error !== ''): ?><div class="xk-flash error"><?= e($error) ?></div><?php endif; ?>

<div class="xk-form-row">
    <?php foreach ($tabs as $k => $label): ?>
    <a class="xk-btn <?= $tab === $k ? 'xk-btn-primary' : 'xk-btn-ghost' ?>" href="<?= e(TenantResolver::url('/referral/withdraw-review', ['tab' => $k])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>
<p class="xk-muted" style="margin-top:10px;font-size:12px">流程：审核通过后线下转账，再上传打款凭证标记完结。拒绝会退回申请人佣金余额。</p>

<div class="xk-card xk-card-flush" style="margin-top:14px">
    <?php if ($rows === []): ?>
    <div class="xk-empty"><span class="xk-empty-icon"><i class="fa-regular fa-list"></i></span><p>暂无记录</p></div>
    <?php else: ?>
    <table class="xk-table">
        <thead><tr><th>金额</th><th>申请人</th><th>状态</th><th>收款信息</th><th>申请时间</th><th>备注 / 结果</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
        <?php
            $st = (int)$row['status'];
            $voucher = trim((string)($row['voucher_url'] ?: $row['voucher_path'] ?: ''));
        ?>
        <tr>
            <td class="xk-num"><b>¥<?= number_format((float)$row['amount'], 2) ?></b></td>
            <td><?= e($row['user_name'] ?: $row['username'] ?: ('用户#' . $row['user_id'])) ?><?php if (!empty($row['phone'])): ?><div class="xk-list-sub"><?= e($row['phone']) ?></div><?php endif; ?></td>
            <td><span class="xk-tag <?= $st === WithdrawService::STATUS_PAID ? 'xk-tag-success' : ($st === WithdrawService::STATUS_REJECTED ? 'xk-tag-danger' : 'xk-tag-warning') ?>"><?= e(WithdrawService::label($st)) ?></span></td>
            <td><?= e($row['payee_channel']) ?> / <?= e($row['payee_name']) ?> / <?= e($row['payee_account']) ?></td>
            <td><?= e(substr((string)$row['created_at'], 0, 16)) ?></td>
            <td>
                <?php if (!empty($row['apply_remark'])): ?>备注：<?= e($row['apply_remark']) ?><br><?php endif; ?>
                <?php if ($st === WithdrawService::STATUS_REJECTED && !empty($row['reject_reason'])): ?>
                    拒绝原因：<?= e($row['reject_reason']) ?>
                <?php elseif ($st === WithdrawService::STATUS_PAID && $voucher !== ''): ?>
                    <a class="xk-link-btn is-main" href="<?= e($voucher) ?>" target="_blank" rel="noopener">打款凭证</a>
                    <?php if (!empty($row['paid_at'])): ?> · <?= e(substr((string)$row['paid_at'], 0, 16)) ?><?php endif; ?>
                <?php endif; ?>
            </td>
            <td>
                <div class="xk-list-actions" style="flex-wrap:wrap">
                    <?php if ($st === WithdrawService::STATUS_PENDING): ?>
                    <form method="post" action="<?= e($reviewUrl) ?>">
                        <?= \App\Core\Csrf::field() ?>
                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <input type="hidden" name="op" value="approve">
                        <button class="xk-btn xk-btn-sm xk-btn-primary" type="submit">通过</button>
                    </form>
                    <form method="post" action="<?= e($reviewUrl) ?>" onsubmit="return confirm('确认拒绝并退回余额？');">
                        <?= \App\Core\Csrf::field() ?>
                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <input type="hidden" name="op" value="reject">
                        <input class="xk-input" type="text" name="reject_reason" placeholder="拒绝原因" maxlength="255" style="width:110px">
                        <button class="xk-btn xk-btn-sm xk-btn-danger" type="submit">拒绝</button>
                    </form>
                    <?php elseif ($st === WithdrawService::STATUS_APPROVED): ?>
                    <form method="post" action="<?= e($reviewUrl) ?>" enctype="multipart/form-data">
                        <?= \App\Core\Csrf::field() ?>
                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                        <input type="hidden" name="op" value="complete">
                        <input type="file" name="voucher" accept="image/*,.pdf" required>
                        <button class="xk-btn xk-btn-sm xk-btn-primary" type="submit">上传凭证并完结</button>
                    </form>
                    <?php else: ?>
                    <span class="xk-muted">-</span>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php if ($pages > 1): ?>
<div class="xk-pager">
    <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/withdraw-review', ['tab' => $tab, 'page' => $page - 1])) ?>">上一页</a><?php endif; ?>
    <span class="is-current">第 <?= $page ?> / <?= $pages ?> 页</span>
    <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/withdraw-review', ['tab' => $tab, 'page' => $page + 1])) ?>">下一页</a><?php endif; ?>
</div>
<?php endif; ?>
<?php admin_layout_footer(); ?>
