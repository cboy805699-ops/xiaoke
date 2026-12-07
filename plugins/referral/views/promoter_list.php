<?php
/** @var array $rows @var string $msg */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('推广人管理', '教务');
?>
<?php if ($msg === 'deleted' || $msg === 'settled'): ?>
<div class="xk-flash success"><?= $msg === 'deleted' ? '推广人已删除' : '佣金已发放（已核销）' ?></div>
<?php endif; ?>

<div class="xk-card">
    <div class="xk-card-head">
        <strong>推广人</strong>
        <a class="xk-btn xk-btn-primary xk-btn-sm" href="<?= e(TenantResolver::url('/referral/promoters/add')) ?>">＋ 添加推广人</a>
    </div>
</div>

<div class="xk-card xk-card-flush" style="margin-top:14px">
    <?php if ($rows === []): ?>
    <div class="xk-empty"><span class="xk-empty-icon"><i class="fa-solid fa-user-tie"></i></span><p>暂无推广人数据</p></div>
    <?php else: ?>
    <table class="xk-table">
        <thead><tr><th>姓名</th><th>状态</th><th>推荐码</th><th>手机号</th><th>推荐人数</th><th>已缴费</th><th>待核销佣金</th><th>累计课时</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $p): ?>
        <tr>
            <td><?= e($p['name']) ?></td>
            <td><span class="xk-tag <?= (int)$p['status'] === 1 ? 'xk-tag-success' : 'xk-tag-muted' ?>"><?= (int)$p['status'] === 1 ? '启用' : '禁用' ?></span></td>
            <td><b><?= e($p['code']) ?></b></td>
            <td><?= e($p['phone'] ?: '未绑定') ?></td>
            <td class="xk-num"><?= (int)($p['ref_total'] ?? $p['total_referrals']) ?></td>
            <td class="xk-num"><?= (int)($p['ref_paid'] ?? 0) ?></td>
            <td class="xk-num"><?php if ((float)$p['total_commission'] > 0): ?><b>¥<?= number_format((float)$p['total_commission'], 2) ?></b><?php else: ?>-<?php endif; ?></td>
            <td class="xk-num"><?= (int)$p['total_lessons'] ?></td>
            <td>
                <div class="xk-list-actions">
                    <a class="xk-link-btn" href="<?= e(TenantResolver::url('/referral/promoters/detail/' . $p['id'])) ?>">详情</a>
                    <a class="xk-link-btn" href="<?= e(TenantResolver::url('/referral/promoters/edit/' . $p['id'])) ?>">编辑</a>
                    <?php if ((float)$p['total_commission'] > 0): ?>
                    <a class="xk-link-btn is-main" href="<?= e(TenantResolver::url('/referral/promoters/settle/' . $p['id'])) ?>" onclick="return confirm('确定核销该推广人的佣金 ¥<?= number_format((float)$p['total_commission'], 2) ?>？')">核销</a>
                    <?php endif; ?>
                    <a class="xk-link-btn is-danger" href="<?= e(TenantResolver::url('/referral/promoters/delete/' . $p['id'])) ?>" onclick="return confirm('确定删除？')">删除</a>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
