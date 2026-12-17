<?php
/**
 * 字帖生成（旧 pages/copybook_list.php + css/pages/copybook.css 卡片列表视觉回退 · R3-1）。
 * 标题回退「字帖生成」；列表还原旧 copybook-admin-card 卡片形态（楷体首字图标 / 类型徽标 /
 * 状态胶囊 / 操作按钮）；分页为 R3-1 功能缺口补回（控制器 LIMIT/OFFSET + 总数，GET page 白名单）。
 *
 * @var array $rows @var int $total @var int $page @var int $pages @var int $perPage
 */
use App\Auth\Session;
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

/** 旧 modules/functions.php:3799 renderPagination 等价移植（样式见 admin.css R3-1 分页段） */
if (!function_exists('xk_legacy_pagination')) {
    function xk_legacy_pagination(int $total, int $page, int $perPage, string $path, array $params = []): void
    {
        $totalPages = (int)ceil($total / max(1, $perPage));
        if ($totalPages <= 1) {
            return;
        }
        $page = max(1, min($page, $totalPages));
        $buildUrl = static fn (int $p): string => TenantResolver::url($path, array_merge($params, ['page' => $p]));
        $jumpId = 'paginationJump_' . substr(md5($path . json_encode($params)), 0, 8);
        ?>
        <div class="pagination">
            <div class="pagination-inner">
                <div class="pagination-nav-group">
                    <?php if ($page > 1): ?>
                    <a href="<?= e($buildUrl(1)) ?>" class="pagination-nav-btn" title="首页">首页</a>
                    <?php else: ?>
                    <span class="pagination-nav-btn is-disabled">首页</span>
                    <?php endif; ?>
                </div>
                <div class="pagination-pages">
                    <label class="pagination-jump" for="<?= e($jumpId) ?>">
                        <span class="pagination-jump-label">全部</span>
                        <select id="<?= e($jumpId) ?>" class="pagination-jump-select" aria-label="跳转到页码"
                            onchange="if(this.value){window.location.href=this.value;}">
                            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <option value="<?= e($buildUrl($i)) ?>"<?= $i === $page ? ' selected' : '' ?>>第<?= $i ?>页</option>
                            <?php endfor; ?>
                        </select>
                    </label>
                </div>
                <div class="pagination-nav-group is-end">
                    <?php if ($page < $totalPages): ?>
                    <a href="<?= e($buildUrl($totalPages)) ?>" class="pagination-nav-btn" title="尾页">尾页</a>
                    <?php else: ?>
                    <span class="pagination-nav-btn is-disabled">尾页</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }
}

admin_layout_header('字帖生成', '教务', '', false);

$flash = Session::get('flash');
if ($flash !== null) {
    Session::forget('flash');
    admin_layout_flash($flash);
}
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-pen-fancy"></i>字帖生成</div>
        <div class="page-title-actions">
            <a href="<?= e(TenantResolver::url('copybook/categories')) ?>" class="xk-btn xk-btn-sm"><i class="fa-solid fa-book"></i> 字库管理</a>
            <a href="<?= e(TenantResolver::url('copybook/upload')) ?>" class="xk-btn xk-btn-sm"><i class="fa-solid fa-file-arrow-up"></i> 上传字帖</a>
            <a href="<?= e(TenantResolver::url('copybook/create')) ?>" class="xk-btn xk-btn-success xk-btn-sm"><i class="fa-solid fa-plus"></i> 新建字帖</a>
        </div>
    </div>
</div>

<div class="copybook-admin-page">
    <?php if ($rows === []): ?>
    <div class="copybook-empty">
        <div class="copybook-empty-title">暂无字帖</div>
        <div class="copybook-empty-desc">点右上角「上传字帖」导入 PDF/图片字帖，或点「新建字帖」手动创建</div>
    </div>
    <?php else: ?>
    <?php foreach ($rows as $r):
        $isFile = (int)($r['type'] ?? 1) === 2;
        $charCount = (int)mb_strlen((string)preg_replace('/\s+/u', '', (string)$r['content']), 'UTF-8');
    ?>
    <div class="copybook-admin-card">
        <div class="copybook-admin-card-head">
            <div class="copybook-list-icon"><?= e(mb_substr((string)$r['preset_char'], 0, 1, 'UTF-8')) ?></div>
            <div class="copybook-admin-card-title"><?= e((string)$r['title']) ?></div>
            <?php if ($isFile): ?>
            <span class="copybook-type-badge copybook-type-file">
                <?= strtolower(pathinfo((string)$r['file_path'], PATHINFO_EXTENSION)) === 'pdf' ? 'PDF 字帖' : '图片字帖' ?>
            </span>
            <?php else: ?>
            <span class="copybook-type-badge copybook-type-gen">生成字帖</span>
            <?php endif; ?>
            <span class="copybook-status <?= (int)$r['status'] === 1 ? 'copybook-status-on' : 'copybook-status-off' ?>">
                <?= (int)$r['status'] === 1 ? '已启用' : '已停用' ?>
            </span>
        </div>
        <div class="copybook-admin-meta">
            <?php if ($isFile): ?>
            <?= e((string)($r['file_name'] ?: $r['file_path'])) ?>
            <?php else: ?>
            首字 <?= e((string)$r['preset_char']) ?>
            · <?= $charCount ?> 字
            · 每行 <?= (int)$r['cols'] ?> 格
            · 每字 <?= (int)$r['rows_per_char'] ?> 行
            <?php endif; ?>
        </div>
        <div class="copybook-admin-actions">
            <?php if ($isFile): ?>
            <a href="<?= e(TenantResolver::url('copybook/preview/' . $r['id'])) ?>" class="copybook-action-btn" target="_blank">打开</a>
            <?php else: ?>
            <a href="<?= e(TenantResolver::url('copybook/preview/' . $r['id'])) ?>" class="copybook-action-btn" target="_blank">预览</a>
            <a href="<?= e(TenantResolver::url('copybook/edit/' . $r['id'])) ?>" class="copybook-action-btn">编辑</a>
            <?php endif; ?>
            <a href="<?= e(TenantResolver::url('copybook/toggle/' . $r['id'])) ?>" class="copybook-action-btn"
               onclick="return confirm('确定切换状态？');"><?= (int)$r['status'] === 1 ? '停用' : '启用' ?></a>
            <a href="<?= e(TenantResolver::url('copybook/delete/' . $r['id'], ['_csrf' => \App\Core\Csrf::token()])) ?>" class="copybook-action-btn danger"
               onclick="return confirm('确定删除该字帖？');">删除</a>
        </div>
    </div>
    <?php endforeach; ?>

    <?php xk_legacy_pagination($total, $page, $perPage, 'copybook'); ?>
    <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
