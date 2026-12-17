<?php
/**
 * 学员选课开课（R3-3 视觉还原 · 旧 pages/student_select_course.php:113-298 + css/pages/student_select_course.css?v=pages-2）。
 * 功能契约不变：POST student/select-course（course_id/teacher_id/hours/material_fee/amount + student_id）。
 * 差异备案：
 * - 新路由 POST+CSRF（StudentPlugin:47），表单补 $csrfField（旧版无 token）。
 * - 旧版开课成功渲染 success-modal 弹层；新控制器成功即 302 回详情页并落 flash（StudentHoursController:105），
 *   故成功态走 admin_layout_flash，不渲染弹层。
 *
 * @var array $student @var array $stats @var array $courses @var array $teachers @var string $error @var string $csrfField @var string $backUrl
 */
use App\Tenant\TenantResolver;
use Plugin\portal\PortalService;
use Plugin\student\StudentHourService;

require __DIR__ . '/_layout.php';
student_admin_header('选择课程', $backUrl, '/assets/portal/css/pages/student_select_course.css?v=pages-2');
student_admin_flash(StudentHourService::flashGet());
?>
<!-- 页面标题 -->
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-book"></i>
            选择课程
        </div>
    </div>
</div>

<div class="container" style="padding-top:0;">
    <?php if ($error !== ''): ?>
    <div class="alert alert-danger"><i class="fa-solid fa-exclamation-circle"></i> <?= e($error) ?></div>
    <?php endif; ?>

    <!-- 学生信息卡片 -->
    <div class="student-card">
        <div class="student-avatar"><?= e(mb_substr((string)$student['real_name'], 0, 1)) ?></div>
        <div class="student-name"><?= e((string)$student['real_name']) ?></div>
        <div class="student-stats is-four">
            <div class="stat-item">
                <div class="stat-value"><?= e(PortalService::formatHours((float)$stats['total'])) ?>节</div>
                <div class="stat-label">总课</div>
            </div>
            <div class="stat-item">
                <div class="stat-value"><?= e(PortalService::formatHours((float)$stats['main'])) ?>节</div>
                <div class="stat-label">主课</div>
            </div>
            <div class="stat-item">
                <div class="stat-value"><?= e(PortalService::formatHours((float)$stats['gift'])) ?>节</div>
                <div class="stat-label">赠课</div>
            </div>
            <div class="stat-item">
                <div class="stat-value"><?= e(PortalService::formatHours((float)$stats['used'])) ?>节</div>
                <div class="stat-label">已上</div>
            </div>
        </div>
    </div>

    <!-- 课程选择卡片 -->
    <div class="detail-card">
        <div class="card-title">
            <i class="fa-solid fa-book"></i>
            选择课程套餐
        </div>

        <?php if ($courses === []): ?>
        <div class="empty-state">
            <i class="fa-solid fa-book-open"></i>
            <p>暂无可用课程</p>
        </div>
        <?php else: ?>
        <div class="course-list">
            <?php foreach ($courses as $course): ?>
            <div class="course-item"
                 onclick="selectCourse(this, <?= (int)$course['id'] ?>, '<?= e(addslashes((string)$course['name'])) ?>', <?= (float)$course['price'] ?>, <?= (int)$course['total_lessons'] ?>)">
                <div class="course-info">
                    <div class="course-name"><?= e((string)$course['name']) ?></div>
                    <div class="course-meta">
                        <span><i class="fa-solid fa-clock"></i> 共<?= (int)$course['total_lessons'] ?>节</span>
                        <span><i class="fa-solid fa-yen-sign"></i> <?= e(number_format((float)$course['price'])) ?>/节</span>
                        <?php if (!empty($course['teacher_name'])): ?>
                        <span><i class="fa-solid fa-user"></i> <?= e((string)$course['teacher_name']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="course-price"><i class="fa-solid fa-yen-sign"></i><?= e(number_format((float)$course['price'] * (float)$course['total_lessons'])) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- 购买信息表单 -->
    <div class="form-card">
        <div class="form-title">购买信息</div>
        <form method="POST" id="courseForm" onsubmit="return confirmPurchase();">
            <?= $csrfField ?>
            <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
            <input type="hidden" name="course_id" id="course_id" value="">

            <div class="form-item">
                <label class="form-label">已选课程</label>
                <input type="text" id="selected_course_name" readonly placeholder="请点击上方课程选择" class="form-input">
            </div>

            <div class="form-item">
                <label class="form-label">授课老师</label>
                <select name="teacher_id" id="teacher_id" required class="form-select">
                    <option value="">请选择授课老师</option>
                    <?php foreach ($teachers as $teacher): ?>
                    <option value="<?= (int)$teacher['id'] ?>"><?= e((string)$teacher['real_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-row">
                <div class="form-item">
                    <label class="form-label">购买课时数</label>
                    <input type="number" name="hours" id="hours" step="1" min="1" value="" required onchange="calculateAmount()" class="form-input">
                </div>
                <div class="form-item">
                    <label class="form-label">单价（元/节）</label>
                    <input type="text" id="price" readonly value="" class="form-input">
                </div>
            </div>

            <div class="form-row">
                <div class="form-item">
                    <label class="form-label">教材费</label>
                    <input type="number" name="material_fee" id="material_fee" step="1" min="0" value="0" onchange="calculateAmount()" class="form-input">
                </div>
                <div class="form-item">
                    <label class="form-label">应付费用</label>
                    <input type="text" id="total_fee" readonly value="0" class="form-input">
                </div>
            </div>

            <div class="form-item">
                <label class="form-label">实付金额</label>
                <input type="number" name="amount" id="amount" step="1" min="0" value="" required class="form-input">
            </div>

            <div class="form-actions">
                <a href="<?= e($backUrl) ?>" class="btn btn-secondary"><i class="fa-solid fa-times"></i> 取消</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-shopping-cart"></i> 确认购买</button>
            </div>
        </form>
    </div>
</div>

<script>
var currentPrice = 0;

function selectCourse(el, id, name, price, lessons) {
    document.getElementById('course_id').value = id;
    document.getElementById('selected_course_name').value = name + '（共' + lessons + '节）';
    document.getElementById('hours').value = lessons;
    document.getElementById('price').value = price;
    document.getElementById('material_fee').value = 0;
    currentPrice = price;

    document.querySelectorAll('.course-item').forEach(function(item) {
        item.classList.remove('selected');
    });
    el.classList.add('selected');

    calculateAmount();
}

function confirmPurchase() {
    var actual = parseFloat(document.getElementById('amount').value);
    if (isNaN(actual) || actual < 0) {
        alert('请填写实付金额');
        return false;
    }
    var name = document.getElementById('selected_course_name').value || '所选课程';
    var hours = document.getElementById('hours').value || '0';
    return confirm('确认购买「' + name + '」' + hours + '节？\n实际金额：¥' + String(Math.round(actual)));
}

function calculateAmount() {
    var hours = parseFloat(document.getElementById('hours').value) || 0;
    var materialFee = parseFloat(document.getElementById('material_fee').value) || 0;
    var courseFee = hours * currentPrice;
    var totalFee = courseFee + materialFee;

    document.getElementById('total_fee').value = '¥' + String(Math.round(totalFee));
    document.getElementById('amount').value = String(Math.round(totalFee));
}
</script>

<?php student_admin_footer(); ?>
