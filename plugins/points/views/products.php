<?php
/** @var array $rows */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('积分商品管理', '教务', '', false);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-gift"></i>商品管理</h1>
  <div class="xk-page-actions">
    <a class="xk-btn xk-btn-success xk-btn-sm" href="<?= e(TenantResolver::url('/points/products/create')) ?>"><i class="fa-solid fa-plus"></i> 新增商品</a>
  </div>
</div>

<div class="xk-card xk-card-flush" style="margin-top:14px">
    <?php if ($rows === []): ?>
    <div class="xk-empty"><span class="xk-empty-icon"><i class="fa-solid fa-gift"></i></span><p>暂无商品</p></div>
    <?php else: ?>
    <table class="xk-table">
        <thead><tr><th>ID</th><th>商品图</th><th>名称</th><th>所需积分</th><th>库存</th><th>状态</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $p): ?>
        <tr>
            <td class="xk-num"><?= (int)$p['id'] ?></td>
            <td>
                <?php if ((string)$p['image_path'] !== ''): ?>
                    <img src="<?= e($p['image_path']) ?>" alt="" style="max-width:60px;max-height:60px;border-radius:6px">
                <?php else: ?><span class="xk-muted">-</span><?php endif; ?>
            </td>
            <td><?= e($p['name']) ?></td>
            <td class="xk-num"><?= (int)$p['points'] ?></td>
            <td class="xk-num"><?= (int)$p['stock'] ?></td>
            <td><span class="xk-tag <?= (int)$p['status'] === 1 ? 'xk-tag-success' : 'xk-tag-muted' ?>"><?= (int)$p['status'] === 1 ? '上架' : '下架' ?></span></td>
            <td>
                <div class="xk-list-actions">
                    <a class="xk-link-btn" href="<?= e(TenantResolver::url('/points/products/edit/' . $p['id'])) ?>">编辑</a>
                    <a class="xk-link-btn" href="<?= e(TenantResolver::url('/points/products/toggle/' . $p['id'])) ?>"><?= (int)$p['status'] === 1 ? '下架' : '上架' ?></a>
                    <a class="xk-link-btn is-danger" href="<?= e(TenantResolver::url('/points/products/delete/' . $p['id'], ['_csrf' => \App\Core\Csrf::token()])) ?>" onclick="return confirm('删除商品不可恢复，确认？')">删除</a>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
