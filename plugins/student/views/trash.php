<?php
/**
 * 学员回收站（R3-3 视觉还原 · 旧 pages/student_trash.php:61-93 + css/pages/student_trash.css?v=pages-1）。
 * 功能契约不变：恢复/彻底删除为 POST+CSRF（旧版 GET 写，StudentPlugin:41-42 收紧，沿用批次 B 裁定）；
 * 行内卡片布局对齐旧版 student-list/student-card 结构。
 * 增量备案（DF-009 保留）：搜索框与「清空回收站」为新版有意增量，样式套用旧版卡片/按钮基座。
 *
 * @var array $rows @var int $total @var int $page @var int $pages @var string $search @var ?array $flash
 */
use App\Tenant\TenantResolver;
use App\Core\Csrf;
use Plugin\portal\PortalService;

require __DIR__ . '/_layout.php';
student_admin_header('学员回收站', TenantResolver::url('student'), '/assets/portal/css/pages/student_trash.css?v=pages-1');
student_admin_flash($flash);
?>
<div class="container">
    <?php if ($search !== '' || $total > 0): ?>
    <form method="get" action="<?= e(TenantResolver::formAction()) ?>" style="display:flex;gap:8px;flex-wrap:wrap;padding:0 15px 10px;">
        <?= TenantResolver::formFields('student/trash') ?>
        <input type="text" name="search" value="<?= e($search) ?>" placeholder="姓名 / 手机号 / 用户名"
               style="flex:1;min-width:180px;padding:8px 10px;border:1px solid #e2e8f0;border-radius:8px;font-size:13px;">
        <button type="submit" class="action-btn"><i class="fa-solid fa-magnifying-glass"></i> 搜索</button>
    </form>
    <?php endif; ?>
    <?php if ($total > 0): ?>
    <div style="display:flex;justify-content:space-between;align-items:center;padding:0 15px 10px;font-size:13px;color:#666;">
        <span>回收站共 <strong class="num"><?= e((string)$total) ?></strong> 人</span>
        <form method="post" action="<?= e(TenantResolver::url('student/trash/empty')) ?>"
              onsubmit="return confirm('清空回收站将彻底删除全部学员及其关联数据，无法恢复！确定继续？')">
            <?= Csrf::field() ?>
            <button type="submit" class="action-btn destroy-btn"><i class="fa-solid fa-broom"></i> 清空回收站</button>
        </form>
    </div>
    <?php endif; ?>
    <?php if ($rows === []): ?>
    <div class="empty-state">
        <i class="fa-solid fa-trash"></i>
        <p>回收站暂无学生</p>
    </div>
    <?php else: ?>
    <div class="student-list">
        <?php foreach ($rows as $row): ?>
        <div class="student-card">
            <div class="student-avatar"><?= e(mb_substr((string)$row['real_name'], 0, 1)) ?></div>
            <div class="student-info">
                <div class="student-name"><?= e((string)$row['real_name']) ?></div>
                <div class="student-meta">
                    <span><i class="fa-solid fa-phone"></i> <?= e((string)($row['phone'] ?: '未绑定')) ?></span>
                    <span><i class="fa-solid fa-clock"></i> 总: <?= e(PortalService::formatHours((float)$row['stats']['purchased'])) ?></span>
                    <span><i class="fa-solid fa-check"></i> 已上: <?= e(PortalService::formatHours((float)$row['stats']['deducted'])) ?></span>
                    <span style="color:#1cc88a"><i class="fa-solid fa-hourglass-half"></i> 剩余: <?= e(PortalService::formatHours((float)$row['stats']['remaining'])) ?></span>
                    <span><i class="fa-solid fa-calendar-xmark"></i> 删除于 <?= e(substr((string)$row['deleted_at'], 0, 10)) ?></span>
                </div>
            </div>
            <div class="student-actions">
                <form method="post" action="<?= e(TenantResolver::url('student/restore/' . $row['id'])) ?>"
                      onsubmit="return confirm('确定恢复该学生吗？')">
                    <?= Csrf::field() ?>
                    <button type="submit" class="action-btn restore-btn"><i class="fa-solid fa-rotate-left"></i> 恢复</button>
                </form>
                <form method="post" action="<?= e(TenantResolver::url('student/destroy/' . $row['id'])) ?>"
                      onsubmit="return confirm('彻底删除后无法恢复，确定删除吗？')">
                    <?= Csrf::field() ?>
                    <button type="submit" class="action-btn destroy-btn"><i class="fa-solid fa-trash-can"></i> 删除</button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>

        <?php if ($pages > 1): ?>
        <div class="pagination">
            <div class="pagination-inner">
                <div class="pagination-pages">
                    <label class="pagination-jump">
                        <span class="pagination-jump-label">全部</span>
                        <select class="pagination-jump-select" aria-label="跳转到页码"
                            onchange="if(this.value){window.location.href=this.value;}">
                            <?php for ($i = 1; $i <= $pages; $i++): ?>
                            <option value="<?= e(TenantResolver::url('student/trash', ['search' => $search !== '' ? $search : null, 'page' => $i > 1 ? $i : null])) ?>"<?= $i === $page ? ' selected' : '' ?>>第<?= $i ?>页</option>
                            <?php endfor; ?>
                        </select>
                    </label>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<?php student_admin_footer(); ?>
