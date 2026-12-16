<?php

/**
 * 班级通知管理（等价旧 notice_list.php）
 * DF-011 页级 CSS 补齐（css-batch-dev 2026-12-10）：视觉回退旧版 .nl-* 卡片列表 +
 * css/pages/notice_list.css（原样拷贝自旧 css/notice_list.css，nl- 前缀无选择器冲突）；
 * 弹窗复用全局 style.css 的 .modal-overlay/.modal/.btn-* 基类。
 * 功能零改动：发布/编辑（弹窗）、置顶切换、启用切换（confirm）、删除（confirm），
 * 均保留新 POST 端点（formUrl + action 隐藏域 + CSRF）。
 *
 * @var array  $notices
 * @var string $error
 * @var string $success
 * @var string $formUrl
 */
require_once __DIR__ . '/../_admin_layout.php';
admin_layout_header('班级通知', '内容', '', false, '/assets/portal/css/pages/notice_list.css?v=2');
$e = 'htmlspecialchars';
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-bell"></i>班级通知</div>
        <div class="page-title-actions">
            <button type="button" class="xk-btn xk-btn-success xk-btn-sm" onclick="openNoticeModal()"><i class="fa-solid fa-plus"></i> 发布通知</button>
        </div>
    </div>
</div>

<div class="nl-page">
    <?php if ($error !== ''): ?>
    <div class="nl-alert nl-alert-danger"><i class="fa-solid fa-exclamation-circle"></i> <?= $e($error) ?></div>
    <?php endif; ?>
    <?php if ($success !== ''): ?>
    <div class="nl-alert nl-alert-success"><i class="fa-solid fa-check-circle"></i> <?= $e($success) ?></div>
    <?php endif; ?>

    <?php if (empty($notices)): ?>
    <div class="nl-empty">
        <i class="fa-solid fa-bell-slash"></i>
        <p>暂无通知</p>
    </div>
    <?php else: ?>
    <?php foreach ($notices as $n): ?>
    <div class="nl-card <?= (int)$n['is_top'] === 1 ? 'is-top' : '' ?>">
        <div class="nl-card-head">
            <div class="nl-title">
                <?php if ((int)$n['is_top'] === 1): ?>
                <span class="nl-badge-top">置顶</span>
                <?php endif; ?>
                <?= $e($n['title']) ?>
            </div>
            <span class="nl-read">阅读 <?= (int)$n['read_count'] ?>/<?= (int)$n['total_students'] ?></span>
        </div>
        <div class="nl-actions">
            <button type="button" class="nl-action-btn" onclick='editNotice(<?= $e(json_encode($n, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)'>编辑</button>
            <form method="post" action="<?= $e($formUrl) ?>">
                <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                <input type="hidden" name="action" value="toggle_top">
                <input type="hidden" name="notice_id" value="<?= (int)$n['id'] ?>">
                <input type="hidden" name="is_top" value="<?= (int)$n['is_top'] === 1 ? 0 : 1 ?>">
                <button type="submit" class="nl-action-btn"><?= (int)$n['is_top'] === 1 ? '取消置顶' : '置顶' ?></button>
            </form>
            <form method="post" action="<?= $e($formUrl) ?>" onsubmit="return confirm(<?= (int)$n['status'] ?> === 1 ? '确定要禁用此通知吗？' : '确定要启用此通知吗？')">
                <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                <input type="hidden" name="action" value="toggle_status">
                <input type="hidden" name="notice_id" value="<?= (int)$n['id'] ?>">
                <input type="hidden" name="status" value="<?= (int)$n['status'] === 1 ? 0 : 1 ?>">
                <button type="submit" class="nl-action-btn"><?= (int)$n['status'] === 1 ? '禁用' : '启用' ?></button>
            </form>
            <form method="post" action="<?= $e($formUrl) ?>" onsubmit="return confirm('确定删除此通知吗？删除后无法恢复。')">
                <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="notice_id" value="<?= (int)$n['id'] ?>">
                <button type="submit" class="nl-action-btn danger">删除</button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- 发布/编辑通知弹窗（等价旧 modal 结构，表单走新 POST 端点 + CSRF） -->
<div class="modal-overlay" id="noticeModal">
    <div class="modal nl-notice-modal">
        <div class="modal-header" style="background: linear-gradient(135deg, var(--xk-primary, #4e73df), var(--xk-brand-deep, #224abe));">
            <span class="modal-title" id="noticeModalTitle"><i class="fa-solid fa-paper-plane"></i> 发布新通知</span>
            <button type="button" class="modal-close" onclick="closeNoticeModal()">×</button>
        </div>
        <form method="post" action="<?= $e($formUrl) ?>" class="nl-form" id="noticeForm">
            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
            <input type="hidden" name="notice_id" id="notice_id" value="0">
            <input type="hidden" name="action" value="save">
            <div class="modal-body">
                <div class="nl-field">
                    <label for="nt_title">通知标题 <span class="req">*</span></label>
                    <input type="text" name="title" id="nt_title" placeholder="例如：开学通知、放假安排等" required>
                </div>
                <div class="nl-field">
                    <label for="nt_content">通知内容 <span class="req">*</span></label>
                    <textarea name="content" id="nt_content" rows="5" placeholder="请输入通知详细内容..." required></textarea>
                </div>
                <div class="nl-check-row">
                    <label class="nl-check">
                        <input type="checkbox" name="status" value="1" id="nt_status" checked>
                        <span>立即启用</span>
                    </label>
                    <label class="nl-check">
                        <input type="checkbox" name="is_top" value="1" id="nt_is_top">
                        <span>置顶显示</span>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeNoticeModal()">取消</button>
                <button type="submit" class="btn btn-primary" id="noticeSubmitBtn">发布通知</button>
            </div>
        </form>
    </div>
</div>

<script>
function openNoticeModal() {
    resetNoticeForm();
    document.getElementById('noticeModalTitle').innerHTML = '<i class="fa-solid fa-paper-plane"></i> 发布新通知';
    document.getElementById('noticeSubmitBtn').textContent = '发布通知';
    document.getElementById('noticeModal').classList.add('active');
}
function closeNoticeModal() {
    document.getElementById('noticeModal').classList.remove('active');
}
function editNotice(n) {
    document.getElementById('notice_id').value = n.id;
    document.getElementById('nt_title').value = n.title;
    document.getElementById('nt_content').value = n.content;
    document.getElementById('nt_status').checked = Number(n.status) === 1;
    document.getElementById('nt_is_top').checked = Number(n.is_top) === 1;
    document.getElementById('noticeModalTitle').innerHTML = '<i class="fa-solid fa-pen"></i> 编辑通知';
    document.getElementById('noticeSubmitBtn').textContent = '保存修改';
    document.getElementById('noticeModal').classList.add('active');
}
function resetNoticeForm() {
    document.getElementById('notice_id').value = 0;
    document.getElementById('nt_title').value = '';
    document.getElementById('nt_content').value = '';
    document.getElementById('nt_status').checked = true;
    document.getElementById('nt_is_top').checked = false;
}
</script>
<?php admin_layout_footer(); ?>
