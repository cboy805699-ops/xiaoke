<?php
/** @var array $rows @var int $page @var int $pages */
use App\Tenant\TenantResolver;

require __DIR__ . '/../../portal/views/_layout.php';
portal_layout_header('推荐记录', 'page-referral', '/assets/portal/css/referral-pages.css?v=20261207');
?>
<div class="rf-page">
    <section class="rf-section">
        <h2 class="rf-section-title"><i class="fa-solid fa-users"></i> 推荐记录</h2>
        <?php if ($rows === []): ?>
        <div class="rf-empty"><i class="fa-regular fa-user-plus"></i><p>暂无推荐记录</p><a href="<?= e(TenantResolver::url('/referral/code')) ?>">去推荐</a></div>
        <?php else: ?>
        <div class="rf-card rf-flush">
            <div class="rf-row rf-row-head"><span>姓名</span><span>手机号</span><span>注册时间</span><span>缴费金额</span><span>状态</span></div>
            <?php foreach ($rows as $r): ?>
            <div class="rf-row">
                <span><?= e($r['real_name'] ?? '未知用户') ?></span>
                <span><?= e($r['phone'] ?? '-') ?></span>
                <span><?= e(substr((string)$r['created_at'], 0, 10)) ?></span>
                <span class="rf-amount"><?= (float)$r['amount'] > 0 ? '¥' . number_format((float)$r['amount'], 2) : '-' ?></span>
                <span class="rf-tag <?= (int)$r['status'] === 2 ? 'is-ok' : '' ?>"><?= (int)$r['status'] === 2 ? '已缴费' : '待缴费' ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ($pages > 1): ?>
        <div class="rf-pager">
            <?php if ($page > 1): ?><a href="<?= e(TenantResolver::url('/referral/list', ['page' => $page - 1])) ?>">上一页</a><?php endif; ?>
            <span>第 <?= $page ?> / <?= $pages ?> 页</span>
            <?php if ($page < $pages): ?><a href="<?= e(TenantResolver::url('/referral/list', ['page' => $page + 1])) ?>">下一页</a><?php endif; ?>
        </div>
        <?php endif; ?>
        <a class="rf-more" href="<?= e(TenantResolver::url('/referral/code')) ?>">返回分销中心 <i class="fa-solid fa-chevron-right"></i></a>
    </section>
</div>
<?php portal_layout_footer('referral'); ?>
