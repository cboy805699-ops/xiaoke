<?php
/** @var array $promoter @var array $referrals @var array $commissions */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('推广人详情', '教务', '', false);
$types = [1 => '固定金额', 2 => '按比例', 3 => '课时奖励'];
$commissionLabel = $types[(int)$promoter['commission_type']] ?? '未知';
if ((int)$promoter['commission_type'] === 3) {
    $commissionValueText = (int)$promoter['commission_lessons'] . ' 课时';
} elseif ((int)$promoter['commission_type'] === 2) {
    $commissionValueText = (float)$promoter['commission_value'] . '%';
} else {
    $commissionValueText = '¥' . number_format((float)$promoter['commission_value'], 2);
}
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-user"></i>推广人详情</h1>
  <div class="xk-page-actions">
    <a class="xk-link-btn" href="<?= e(TenantResolver::url('/referral/promoters')) ?>">← 返回</a>
    <a class="xk-btn xk-btn-primary" href="<?= e(TenantResolver::url('/referral/promoters/edit/' . $promoter['id'])) ?>">编辑</a>
  </div>
</div>
<div class="xk-card">
    <div class="xk-card-head">
        <strong><?= e($promoter['name']) ?> <span class="xk-tag <?= (int)$promoter['status'] === 1 ? 'xk-tag-success' : 'xk-tag-muted' ?>"><?= (int)$promoter['status'] === 1 ? '启用' : '禁用' ?></span></strong>
    </div>
    <div class="xk-grid" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr))">
        <div class="xk-stat"><b><?= (int)$promoter['total_referrals'] ?></b><span>推荐人数</span></div>
        <div class="xk-stat"><b>¥<?= number_format((float)$promoter['total_commission'], 2) ?></b><span>累计佣金</span></div>
        <div class="xk-stat"><b><?= (int)$promoter['total_lessons'] ?></b><span>累计课时</span></div>
    </div>
</div>

<div class="xk-card" style="margin-top:14px">
    <div class="xk-card-head"><strong>基本信息</strong></div>
    <div class="xk-list-row">
        <div class="xk-list-main">
            <div class="xk-list-title">用户名：<?= e($promoter['username'] ?? '-') ?></div>
            <div class="xk-list-sub">手机号：<?= e($promoter['phone'] ?: '未绑定') ?></div>
        </div>
    </div>
    <div class="xk-list-row">
        <div class="xk-list-main">
            <div class="xk-list-title">推荐码：<?= e($promoter['code']) ?></div>
            <div class="xk-list-sub">佣金类型：<?= e($commissionLabel) ?> ｜ 佣金值：<?= e($commissionValueText) ?></div>
        </div>
    </div>
</div>

<div class="xk-card xk-card-flush" style="margin-top:14px">
    <div class="xk-card-head" style="padding:12px 16px"><strong>推荐记录</strong></div>
    <?php if ($referrals === []): ?>
    <div class="xk-empty"><p>暂无推荐记录</p></div>
    <?php else: ?>
    <table class="xk-table">
        <thead><tr><th>姓名</th><th>手机号</th><th>缴费金额</th><th>时间</th><th>状态</th></tr></thead>
        <tbody>
        <?php foreach ($referrals as $r): ?>
        <tr>
            <td><?= e($r['real_name'] ?: '未知') ?></td>
            <td><?= e($r['phone'] ?: '-') ?></td>
            <td class="xk-num">¥<?= number_format((float)$r['amount'], 2) ?></td>
            <td><?= e(substr((string)$r['created_at'], 0, 16)) ?></td>
            <td><span class="xk-tag <?= (int)$r['status'] === 2 ? 'xk-tag-success' : 'xk-tag-muted' ?>"><?= (int)$r['status'] === 2 ? '已缴费' : '已注册' ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<div class="xk-card xk-card-flush" style="margin-top:14px">
    <div class="xk-card-head" style="padding:12px 16px"><strong>佣金记录（最近 20 条）</strong></div>
    <?php if ($commissions === []): ?>
    <div class="xk-empty"><p>暂无佣金记录</p></div>
    <?php else: ?>
    <table class="xk-table">
        <thead><tr><th>被推荐人</th><th>类型</th><th>金额</th><th>课时</th><th>时间</th><th>状态</th></tr></thead>
        <tbody>
        <?php foreach ($commissions as $c): ?>
        <tr>
            <td><?= e($c['referee_name'] ?: '未知') ?></td>
            <td><?= e($types[(int)$c['type']] ?? '未知') ?></td>
            <td class="xk-num">+¥<?= number_format((float)$c['amount'], 2) ?></td>
            <td><?= (int)$c['lessons'] > 0 ? (int)$c['lessons'] . ' 节' : '-' ?></td>
            <td><?= e(substr((string)$c['created_at'], 0, 16)) ?></td>
            <td><span class="xk-tag <?= (int)$c['status'] === 1 ? 'xk-tag-success' : 'xk-tag-warning' ?>"><?= (int)$c['status'] === 1 ? '已发放' : '待发放' ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
