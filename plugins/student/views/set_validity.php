<?php
/**
 * 学程时效设置（R3-3 视觉还原 · 旧 pages/student_set_validity.php:74-167 + css/pages/student_set_validity.css?v=pages-1）。
 * 功能契约不变：POST student/set-validity（valid_from/valid_until）。
 * 差异备案：旧版学生卡片 stat 为课程名；新版行数据源为 $row（student_courses+courses 联查），
 * 未购课程时旧版直接报错跳转，新版渲染空态卡（StudentScheduleController:308-313），备案保留。
 *
 * @var array $student @var ?array $row @var int $courseId @var string $error @var string $success @var string $csrfField @var string $backUrl
 */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('设置学程时效', $backUrl, '/assets/portal/css/pages/student_set_validity.css?v=pages-1');
?>
<!-- 页面标题区域 -->
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-calendar"></i>设置有效期
        </div>
        <div class="page-title-actions">
        </div>
    </div>
</div>

<div class="container" style="padding-top:0;">
    <!-- 学生信息卡片 -->
    <div class="student-card">
        <div class="student-avatar">
            <?= e(mb_substr((string)$student['real_name'], 0, 1)) ?>
        </div>
        <div class="student-name"><?= e((string)$student['real_name']) ?></div>
        <div class="student-stats">
            <div class="stat-item">
                <div class="stat-value"><?= e((string)($row['course_name'] ?? ('#' . $courseId))) ?></div>
                <div class="stat-label">课程</div>
            </div>
        </div>
    </div>

    <?php if ($error !== ''): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-exclamation-circle"></i> <?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
    <div class="alert alert-success"><i class="fa-solid fa-check-circle"></i> <?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($row === null): ?>
    <div class="detail-card">
        <div class="empty-state">
            <i class="fa-solid fa-circle-exclamation"></i>
            <p>该学员未购买此课程，无法设置有效期。</p>
        </div>
    </div>
    <?php else: ?>
    <!-- 表单卡片 -->
    <div class="form-card">
        <div class="form-title">设置学程时效</div>
        <form method="POST"
              action="<?= e(TenantResolver::url('student/set-validity', ['student_id' => $student['id'], 'course_id' => $courseId])) ?>">
            <?= $csrfField ?>
            <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
            <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">
            <div class="form-item">
                <label class="form-label">生效日期</label>
                <input type="date" id="valid_from" name="valid_from" value="<?= e(substr((string)($row['valid_from'] ?? ''), 0, 10)) ?>" class="form-input">
                <div class="form-hint">课程从该日期开始生效，留空表示立即生效</div>
            </div>

            <div class="form-item">
                <label class="form-label">失效日期</label>
                <input type="date" id="valid_until" name="valid_until" value="<?= e(substr((string)($row['valid_until'] ?? ''), 0, 10)) ?>" class="form-input">
                <div class="form-hint">课程在该日期后失效，留空表示永久有效</div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> 保存</button>
                <a href="<?= e($backUrl) ?>" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> 返回</a>
            </div>
        </form>
    </div>

    <!-- 快速设置卡片 -->
    <div class="detail-card">
        <div class="card-title">
            <i class="fa-solid fa-bolt"></i>
            快速设置
        </div>
        <div class="quick-set-row">
            <input type="number" id="months_input" min="1" max="120" placeholder="输入月数" class="form-input" style="width:120px;">
            <button type="button" class="btn btn-primary" onclick="setValidityByMonths()"><i class="fa-solid fa-check"></i> 设置</button>
            <button type="button" class="btn btn-outline" onclick="clearValidity()"><i class="fa-solid fa-times"></i> 清除时效</button>
        </div>
        <div class="form-hint"><i class="fa-solid fa-lightbulb"></i> 输入月数后点击"设置"，系统将自动计算生效日期（今天）和失效日期</div>
    </div>
    <?php endif; ?>
</div>

<script>
function setValidityByMonths() {
    var months = parseInt(document.getElementById('months_input').value);
    if (!months || months < 1) {
        alert('请输入有效的月数');
        return;
    }

    var today = new Date();
    var validFrom = today.toISOString().split('T')[0];
    var validUntil = new Date(today.setMonth(today.getMonth() + months)).toISOString().split('T')[0];

    document.getElementById('valid_from').value = validFrom;
    document.getElementById('valid_until').value = validUntil;
}

function clearValidity() {
    document.getElementById('valid_from').value = '';
    document.getElementById('valid_until').value = '';
    document.getElementById('months_input').value = '';
}
</script>

<?php student_admin_footer(); ?>
