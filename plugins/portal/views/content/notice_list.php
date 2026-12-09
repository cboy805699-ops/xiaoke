<?php

/**
 * 班级通知管理（P11e，等价旧 notice_list.php）
 * @var array $notices
 * @var string $error
 * @var string $success
 * @var string $formUrl
 */
require_once __DIR__ . '/../_admin_layout.php';
admin_layout_header('班级通知', '内容');
$e = 'htmlspecialchars';
?>
<?php if ($error !== ''): ?>
    <div class="flash error"><?= $e($error) ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
    <div class="flash success"><?= $e($success) ?></div>
<?php endif; ?>
<div class="panel">
    <div class="row"><button type="button" onclick="openNoticeModal()">发布通知</button></div>
    <?php if (empty($notices)): ?>
        <p class="muted">暂无通知</p>
    <?php else: ?>
        <table>
            <tr><th>标题</th><th>阅读</th><th>状态</th><th>发布时间</th><th class="no-print">操作</th></tr>
            <?php foreach ($notices as $n): ?>
                <tr>
                    <td><?= (int)$n['is_top'] === 1 ? '<span class="tag">置顶</span> ' : '' ?><?= $e($n['title']) ?></td>
                    <td class="num"><?= (int)$n['read_count'] ?>/<?= (int)$n['total_students'] ?></td>
                    <td><?= (int)$n['status'] === 1 ? '启用' : '禁用' ?></td>
                    <td class="muted"><?= $e(substr((string)$n['created_at'], 0, 16)) ?></td>
                    <td class="no-print">
                        <button type="button" class="gray" onclick='editNotice(<?= $e(json_encode($n, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)'>编辑</button>
                        <form method="post" action="<?= $e($formUrl) ?>" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                            <input type="hidden" name="action" value="toggle_top">
                            <input type="hidden" name="notice_id" value="<?= (int)$n['id'] ?>">
                            <input type="hidden" name="is_top" value="<?= (int)$n['is_top'] === 1 ? 0 : 1 ?>">
                            <button type="submit" class="gray"><?= (int)$n['is_top'] === 1 ? '取消置顶' : '置顶' ?></button>
                        </form>
                        <form method="post" action="<?= $e($formUrl) ?>" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                            <input type="hidden" name="action" value="toggle_status">
                            <input type="hidden" name="notice_id" value="<?= (int)$n['id'] ?>">
                            <input type="hidden" name="status" value="<?= (int)$n['status'] === 1 ? 0 : 1 ?>">
                            <button type="submit" class="gray"><?= (int)$n['status'] === 1 ? '禁用' : '启用' ?></button>
                        </form>
                        <form method="post" action="<?= $e($formUrl) ?>" style="display:inline" onsubmit="return confirm('确定删除该通知吗？')">
                            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="notice_id" value="<?= (int)$n['id'] ?>">
                            <button type="submit" class="danger">删除</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</div>

<!-- 发布/编辑通知弹窗（动态表单提交，等价旧 JS 构造） -->
<div id="noticeModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:60;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:10px;width:min(520px,92vw);overflow:hidden">
        <div style="background:linear-gradient(135deg,var(--xk-primary-hover),var(--xk-brand-deep));color:#fff;padding:12px 16px;display:flex;justify-content:space-between;align-items:center">
            <b id="noticeModalTitle">发布新通知</b>
            <button type="button" onclick="closeNoticeModal()" style="background:none;border:none;color:#fff;font-size:20px;cursor:pointer">×</button>
        </div>
        <form method="post" action="<?= $e($formUrl) ?>" style="padding:16px">
            <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
            <input type="hidden" name="notice_id" id="notice_id" value="0">
            <input type="hidden" name="action" value="save">
            <div class="row" style="flex-direction:column;align-items:stretch">
                <label>通知标题 *</label>
                <input type="text" name="title" id="nt_title" placeholder="例如：开学通知、放假安排等" required>
            </div>
            <div class="row" style="flex-direction:column;align-items:stretch">
                <label>通知内容 *</label>
                <textarea name="content" id="nt_content" rows="5" placeholder="请输入通知详细内容..." required></textarea>
            </div>
            <div class="row">
                <label><input type="checkbox" name="status" value="1" id="nt_status" checked> 立即启用</label>
                <label><input type="checkbox" name="is_top" value="1" id="nt_is_top"> 置顶显示</label>
            </div>
            <div class="row">
                <button type="submit">发布</button>
                <button type="button" class="gray" onclick="closeNoticeModal()">取消</button>
            </div>
        </form>
    </div>
</div>
<script>
function openNoticeModal() {
    document.getElementById('notice_id').value = 0;
    document.getElementById('nt_title').value = '';
    document.getElementById('nt_content').value = '';
    document.getElementById('nt_status').checked = true;
    document.getElementById('nt_is_top').checked = false;
    document.getElementById('noticeModalTitle').textContent = '发布新通知';
    var m = document.getElementById('noticeModal');
    m.style.display = 'flex';
}
function closeNoticeModal() { document.getElementById('noticeModal').style.display = 'none'; }
function editNotice(n) {
    document.getElementById('notice_id').value = n.id;
    document.getElementById('nt_title').value = n.title;
    document.getElementById('nt_content').value = n.content;
    document.getElementById('nt_status').checked = Number(n.status) === 1;
    document.getElementById('nt_is_top').checked = Number(n.is_top) === 1;
    document.getElementById('noticeModalTitle').textContent = '编辑通知';
    document.getElementById('noticeModal').style.display = 'flex';
}
</script>
<?php admin_layout_footer(); ?>
