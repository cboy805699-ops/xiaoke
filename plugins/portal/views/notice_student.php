<?php
/**
 * 班级通知（P10c 迁移自旧 pages/notice_student.php）：
 * 仅充值过的学生可见，卡片点击弹详情并异步写已读回执（notice_popup）。
 */
use App\Core\Csrf;
use Plugin\portal\PortalService;

require __DIR__ . '/_layout.php';

portal_layout_header('班级通知', '', '/assets/portal/css/pages/notice_student.css?v=pages-2');
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-bell"></i>班级通知
        </div>
    </div>
</div>

<div class="notice-list">
    <?php if (empty($notices)): ?>
    <div class="empty-state">
        <i class="fa-solid fa-bullhorn"></i>
        <?php if (!$hasRecharge): ?>
        <p>暂无通知</p>
        <p style="font-size: 12px; color: #999;">完成首次充值后即可查看班级通知</p>
        <?php else: ?>
        <p>暂无通知</p>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <?php foreach ($notices as $n): ?>
    <div class="notice-card <?= $n['is_read'] ? '' : 'unread' ?>"
         data-id="<?= (int)$n['id'] ?>"
         data-title="<?= e($n['title']) ?>"
         data-content="<?= e($n['content']) ?>"
         data-time="<?= e($n['created_at']) ?>"
         data-is-read="<?= (int)$n['is_read'] ?>"
         onclick="showStudentNotice(this)">
        <div class="notice-header">
            <div class="notice-icon">
                <i class="fa-solid fa-bell"></i>
            </div>
            <div class="notice-title">
                <?php if ($n['is_top']): ?>
                <span class="badge-top"><i class="fa-solid fa-arrow-up"></i> 置顶</span>
                <?php endif; ?>
                <?= e($n['title']) ?>
            </div>
            <div class="notice-badge <?= $n['is_read'] ? '' : 'unread' ?>">
                <?= $n['is_read'] ? '已读' : '未读' ?>
            </div>
        </div>
        <div class="notice-content"><?= e(mb_substr((string)$n['content'], 0, 60)) ?>...</div>
        <div class="notice-meta">
            <span><i class="fa-solid fa-clock"></i> <?= e($formatDate((string)$n['created_at'], 'm-d H:i')) ?></span>
            <span><i class="fa-solid fa-user"></i> 管理员</span>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<div id="studentNoticeModal" class="modal-overlay">
    <div class="modal">
        <div class="modal-header gradient-header">
            <h3 id="studentModalTitle"></h3>
            <button class="modal-close" onclick="closeStudentModal()">&times;</button>
        </div>
        <div class="modal-body" id="studentModalContent"></div>
        <div class="modal-footer">
            <div class="notice-time-info" id="studentModalTime"></div>
            <button class="btn btn-primary" onclick="closeStudentModal()"><i class="fa-solid fa-check"></i> 关闭</button>
        </div>
    </div>
</div>

<script>
function showStudentNotice(el) {
    var id = el.getAttribute('data-id');
    var title = el.getAttribute('data-title');
    var content = el.getAttribute('data-content');
    var time = el.getAttribute('data-time');
    var isRead = el.getAttribute('data-is-read');

    document.getElementById('studentModalTitle').textContent = title;
    document.getElementById('studentModalContent').textContent = content;
    document.getElementById('studentModalTime').textContent = '发布时间：' + time;
    document.getElementById('studentNoticeModal').classList.add('active');

    if (isRead == '0') {
        fetch(<?= json_encode($popupUrl) ?>, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'notice_id=' + id
        });
        el.setAttribute('data-is-read', '1');
        el.classList.remove('unread');
        el.classList.add('read');
        var statusEl = el.querySelector('.status-unread');
        if (statusEl) {
            statusEl.innerHTML = '<i class="fa-solid fa-check-circle"></i> 已读';
            statusEl.classList.remove('status-unread');
            statusEl.classList.add('status-read');
        }
        var dotEl = el.querySelector('.unread-dot');
        if (dotEl) {
            dotEl.remove();
        }
    }
}

function closeStudentModal() {
    document.getElementById('studentNoticeModal').classList.remove('active');
}

document.getElementById('studentNoticeModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeStudentModal();
    }
});
</script>

<?php portal_layout_footer(); ?>
