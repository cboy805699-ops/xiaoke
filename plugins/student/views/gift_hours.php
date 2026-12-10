<?php
/**
 * 赠送课时（R3-3 视觉还原 · 旧 pages/student_gift_hours.php:181-353 + css/student_gift_hours.css?v=3）。
 * 功能契约不变：POST student/gift-hours（form_action=gift/cancel + course_id/hours/remark/confirm_gift，CSRF 保留）；
 * 提交前二次确认脚本与旧版逐字一致（confirm_gift=1 协议，StudentHoursController:157 校验）。
 * 差异备案：新控制器 giftRecords 仅查 course_records（无课程名/老师 join），
 * 记录课程名从备注「赠送课时：X」截取；剩余课时取 hourBreakdown.total（等价旧 remaining）。
 *
 * @var array $student @var array $stats @var array $courses @var array $giftRecords @var array $cancelledGifts @var string $error @var ?array $flash @var string $csrfField @var string $backUrl
 */
use App\Tenant\TenantResolver;
use Plugin\portal\PortalService;

require __DIR__ . '/_layout.php';
student_admin_header('赠送课时', $backUrl, '/assets/portal/css/pages/student_gift_hours.css?v=3');
student_admin_flash($flash);
?>
<div class="sg-page">
    <div class="page-title-box">
        <div class="page-title-row">
            <div class="page-title">
                <i class="fa-solid fa-gift"></i>赠送课时
            </div>
            <div class="page-title-actions">
                <a href="<?= e(TenantResolver::url('student')) ?>" class="page-title-btn">
                    <i class="fa-solid fa-arrow-left"></i> 返回
                </a>
            </div>
        </div>
    </div>

    <?php if ($error !== ''): ?>
    <div class="sg-alert is-error"><i class="fa-solid fa-circle-exclamation"></i><?= e($error) ?></div>
    <?php endif; ?>

    <div class="sg-card">
        <div class="sg-card-title">学生信息</div>
        <div class="sg-student">
            <div class="sg-avatar" aria-hidden="true"><?= e(mb_substr((string)$student['real_name'], 0, 1)) ?></div>
            <div class="sg-meta">
                <div class="sg-name"><?= e((string)$student['real_name']) ?></div>
                <div class="sg-sub"><?= e((string)($student['phone'] ?: '未绑定手机')) ?></div>
            </div>
            <div class="sg-hours">
                <strong><?= e(PortalService::formatHours((float)$stats['total'])) ?></strong>
                <span>剩余课时</span>
            </div>
        </div>
    </div>

    <form method="POST" class="sg-card" id="giftForm"
          action="<?= e(TenantResolver::url('student/gift-hours', ['id' => $student['id']])) ?>">
        <?= $csrfField ?>
        <input type="hidden" name="form_action" value="gift">
        <input type="hidden" name="confirm_gift" id="confirm_gift" value="0">
        <div class="sg-card-title">赠送信息</div>

        <div class="sg-field">
            <label class="sg-label" for="sg_course">赠送课程 *</label>
            <select class="sg-input" id="sg_course" name="course_id" required>
                <option value="">请选择课程</option>
                <?php foreach ($courses as $c): ?>
                <option value="<?= (int)$c['id'] ?>"
                    data-teacher="<?= e((string)($c['teacher_name'] ?? '')) ?>">
                    <?= e((string)$c['name']) ?><?= !empty($c['teacher_name']) ? '（' . e((string)$c['teacher_name']) . '）' : '' ?>
                </option>
                <?php endforeach; ?>
            </select>
            <div class="sg-hint" id="sg_course_hint">选择课程后会自动关联该课程的授课老师，学生即可出现在老师端列表。</div>
        </div>

        <div class="sg-field">
            <label class="sg-label" for="sg_hours">赠送课时 *</label>
            <input type="number" class="sg-input" id="sg_hours" name="hours" step="0.5" min="0.5" max="999" required placeholder="请输入赠送课时数">
            <div class="sg-hint">支持 0.5 递增，单次不超过 999 节。提交前会再次确认。</div>
        </div>

        <div class="sg-field">
            <label class="sg-label" for="sg_remark">赠送原因</label>
            <textarea class="sg-textarea" id="sg_remark" name="remark" rows="3" placeholder="选填，如活动赠课、补偿等"></textarea>
        </div>

        <div class="sg-footer">
            <a href="<?= e($backUrl) ?>" class="sg-btn-back">返回</a>
            <button type="submit" class="sg-btn-primary"><i class="fa-solid fa-gift"></i> 确认赠送</button>
        </div>
    </form>

    <div class="sg-card">
        <div class="sg-card-title">赠课记录</div>
        <?php if ($giftRecords === []): ?>
        <div class="sg-empty">暂无赠课记录</div>
        <?php else: ?>
        <div class="sg-history">
            <?php foreach ($giftRecords as $gr): ?>
            <?php
                $gid = (int)$gr['id'];
                $cancelled = !empty($cancelledGifts[$gid]);
                $remarkText = (string)$gr['remark'];
                if (str_starts_with($remarkText, '赠送课时：')) {
                    $remarkText = mb_substr($remarkText, mb_strlen('赠送课时：'));
                } elseif ($remarkText === '赠送课时') {
                    $remarkText = '';
                }
            ?>
            <div class="sg-history-item<?= $cancelled ? ' is-cancelled' : '' ?>">
                <div class="sg-history-main">
                    <div class="sg-history-hours">+<?= e(PortalService::formatHours((float)$gr['hours'])) ?> 节</div>
                    <div class="sg-history-meta">
                        <span><?= e(substr((string)$gr['created_at'], 0, 16)) ?></span>
                        <?php if ($remarkText !== ''): ?>
                        <span><?= e($remarkText) ?></span>
                        <?php endif; ?>
                        <?php if ($cancelled): ?>
                        <span class="sg-tag">已取消</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!$cancelled): ?>
                <form method="POST" class="sg-cancel-form"
                      action="<?= e(TenantResolver::url('student/gift-hours', ['id' => $student['id']])) ?>"
                      onsubmit="return confirm('确定取消这笔赠课 <?= e(PortalService::formatHours((float)$gr['hours'])) ?> 节吗？\n取消后将从该学生剩余课时中扣回。');">
                    <?= $csrfField ?>
                    <input type="hidden" name="form_action" value="cancel">
                    <input type="hidden" name="gift_id" value="<?= $gid ?>">
                    <button type="submit" class="sg-btn-cancel">取消赠课</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    var form = document.getElementById('giftForm');
    var courseSelect = document.getElementById('sg_course');
    var hint = document.getElementById('sg_course_hint');
    if (courseSelect && hint) {
        var updateHint = function () {
            var opt = courseSelect.options[courseSelect.selectedIndex];
            var teacher = opt && opt.getAttribute('data-teacher') ? opt.getAttribute('data-teacher') : '';
            if (courseSelect.value && teacher) {
                hint.textContent = '将关联授课老师：' + teacher + '，学生会出现在该老师端列表。';
            } else if (courseSelect.value) {
                hint.textContent = '该课程暂未绑定老师，赠课后会挂上课程，可稍后在课程管理中设置老师。';
            } else {
                hint.textContent = '选择课程后会自动关联该课程的授课老师，学生即可出现在老师端列表。';
            }
        };
        courseSelect.addEventListener('change', updateHint);
        updateHint();
    }
    if (!form) return;
    form.addEventListener('submit', function (e) {
        var hoursInput = document.getElementById('sg_hours');
        var confirmInput = document.getElementById('confirm_gift');
        var hours = parseFloat(hoursInput && hoursInput.value ? hoursInput.value : '0');
        if (!(hours > 0)) {
            return;
        }
        if (!courseSelect || !courseSelect.value) {
            return;
        }
        var courseName = courseSelect.options[courseSelect.selectedIndex].textContent.replace(/\s+/g, ' ').trim();
        var name = <?= json_encode((string)$student['real_name'], JSON_UNESCAPED_UNICODE) ?>;
        var msg = '请再次确认：\n\n为学生「' + name + '」赠送课程「' + courseName + '」' + hours + ' 节？\n\n点错请取消后重新输入。';
        if (!window.confirm(msg)) {
            e.preventDefault();
            if (confirmInput) confirmInput.value = '0';
            return;
        }
        if (confirmInput) confirmInput.value = '1';
    });
})();
</script>

<?php student_admin_footer(); ?>
