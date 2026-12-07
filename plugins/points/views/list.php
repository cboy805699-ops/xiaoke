<?php
/** @var array $rows @var string $q @var int $page @var int $pages */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('积分管理', '教务');
?>
<div class="xk-card">
    <div class="xk-card-head">
        <strong>学员积分</strong>
        <a class="xk-link-btn is-main" href="<?= e(TenantResolver::url('/points/products')) ?>">商品管理</a>
    </div>
    <form class="xk-form-row" method="get" action="<?= e(TenantResolver::url('/points')) ?>">
        <input type="hidden" name="_r" value="points">
        <label class="xk-form-label" for="pointsQ">搜索</label>
        <input class="xk-input" id="pointsQ" type="text" name="q" value="<?= e($q) ?>" placeholder="按姓名/用户名/手机号搜索">
        <button class="xk-btn xk-btn-primary" type="submit">搜索</button>
    </form>
</div>

<div class="xk-card xk-card-flush" style="margin-top:14px">
    <?php if ($rows === []): ?>
    <div class="xk-empty"><span class="xk-empty-icon"><i class="fa-regular fa-star"></i></span><p>暂无学员</p></div>
    <?php else: ?>
    <table class="xk-table">
        <thead><tr><th>ID</th><th>姓名</th><th>用户名</th><th>手机号</th><th>当前积分</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $s): ?>
        <tr>
            <td class="xk-num"><?= (int)$s['id'] ?></td>
            <td><?= e($s['real_name']) ?></td>
            <td><?= e($s['username']) ?></td>
            <td><?= e($s['phone'] ?: '-') ?></td>
            <td><span class="xk-hours"><?= (int)$s['balance'] ?><small>分</small></span></td>
            <td><a class="xk-link-btn is-main" href="<?= e(TenantResolver::url('/points/manage/' . $s['id'])) ?>">积分明细 / 调整</a></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php if ($pages > 1): ?>
<div class="xk-pager">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
        <?php if ($i === $page): ?><span class="is-current"><?= $i ?></span><?php else: ?><a href="<?= e(TenantResolver::url('/points?page=' . $i . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>"><?= $i ?></a><?php endif; ?>
    <?php endfor; ?>
</div>
<?php endif; ?>
<?php admin_layout_footer(); ?>
