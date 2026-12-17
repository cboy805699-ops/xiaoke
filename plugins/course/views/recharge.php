<?php
/**
 * 学生充值（R3-4k 视觉还原 · 旧 pages/course_recharge.php:196-586 result-card + 充值弹窗结构）。
 * 功能契约不变：搜索 GET 新链接、POST 字段与后端重算协议逐字等价（student_id/course_id/
 * hours/amount/material_fee/teacher_id/renewal_package_id/remark）+ CSRF 不变。
 *
 * @var string $error
 * @var string $successMessage
 * @var array $successDetail
 * @var string $keyword
 * @var int $page
 * @var int $perPage
 * @var int $totalStudents
 */
use App\Core\Csrf;
use App\Tenant\TenantResolver;
use Plugin\course\CourseRecordService as R;

require_once __DIR__ . '/../../student/views/_layout.php';

$e = 'htmlspecialchars';
$studentId = (int)($selectedStudentId ?? 0);
$studentLinkUrl = static function (int $sid) use ($searchUrl): string {
    return $searchUrl . (str_contains($searchUrl, '?') ? '&' : '?') . http_build_query(['student_id' => $sid]);
};

/* 页级 CSS：旧 css/pages/course_recharge.css 拷贝至 pages/（品牌色 token 化） */
admin_layout_header('学生充值', '教务', '', false, '/assets/portal/css/pages/course_recharge.css?v=pages-1');
admin_layout_flash(null);
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-coins"></i>学生充值
        </div>
    </div>
</div>
<p style="margin:0 15px 12px;font-size:12px;color:#64748b;line-height:1.55;">
    线下收款后在此直接加课时。学生自助「申请购买」请到「消息中心」确认。
</p>

<div class="container">
    <?php if ($error): ?>
    <div class="cra-alert" style="margin:0 15px 12px"><i class="fa-solid fa-exclamation-circle"></i> <?= $e($error) ?></div>
    <?php endif; ?>

    <?php if ($successMessage): ?>
    <div class="success-modal-overlay active" id="successModal">
        <div class="success-modal">
            <div class="success-icon"><i class="fa-solid fa-check"></i></div>
            <div class="success-title"><i class="fa-solid fa-check-circle"></i> 充值成功</div>
            <div class="success-message"><?= $e($successMessage) ?></div>
            <?php if ($successDetail !== []): ?>
            <div class="success-detail">
                <?php foreach ($successDetail as $dLabel => $dValue): ?>
                <div class="success-detail-row<?= $dLabel === '实付' ? ' success-detail-paid' : '' ?>">
                    <span class="success-detail-label"><?= $e((string)$dLabel) ?></span>
                    <span class="success-detail-value"><?= $e((string)$dValue) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <button class="btn btn-primary" onclick="closeSuccessModal()"><i class="fa-solid fa-thumbs-up"></i> 确定</button>
        </div>
    </div>
    <?php endif; ?>

    <form method="GET" class="form" action="<?= $e(TenantResolver::formAction()) ?>">
        <?= TenantResolver::formFields('course/recharge') ?>
        <div class="card">
            <div class="search-box-simple">
                <input type="text" name="keyword" id="keyword" value="<?= $e($keyword) ?>" placeholder="姓名、首字母或手机号">
                <button type="submit" class="btn btn-primary search-btn-icon"><i class="fa-solid fa-search"></i></button>
            </div>
        </div>
    </form>

    <div class="result-card">
        <div class="result-header">
            <span class="result-title"><i class="fa-solid fa-users"></i> 搜索结果</span>
            <span class="result-count"><i class="fa-solid fa-user-friends"></i> 共 <?= (int)$totalStudents ?> 名学生</span>
        </div>
        <div class="student-search-results" id="searchResults">
            <?php if ($students === []): ?>
            <div class="empty-state">
                <i class="fa-solid fa-user-slash"></i>
                <p><?= $keyword !== '' ? '没有找到匹配的学生' : '暂无学生数据' ?></p>
            </div>
            <?php else: ?>
            <?php $startIndex = ($page - 1) * $perPage + 1; ?>
            <?php foreach ($students as $i => $s): ?>
            <div class="search-result-card <?= $studentId === (int)$s['id'] ? 'selected' : '' ?>"
                 data-id="<?= (int)$s['id'] ?>"
                 data-name="<?= $e($s['real_name']) ?>"
                 data-phone="<?= $e($s['phone'] ?: '未绑定') ?>"
                 data-hours="<?= $e(R::hours(R::remainingHours((int)$s['id']))) ?>"
                 onclick="openRechargeModal(this)">
                <div class="card-row">
                    <div class="card-index"><?= $startIndex + $i ?></div>
                    <div class="card-content">
                        <div class="card-main">
                            <span class="card-name"><?= $e($s['real_name']) ?></span>
                            <span class="card-hours">剩余 <?= $e(R::hours(R::remainingHours((int)$s['id']))) ?>节</span>
                        </div>
                        <div class="card-phone-row">
                            <span class="card-phone"><i class="fa-solid fa-phone"></i> <?= $e($s['phone'] ?: '未绑定') ?></span>
                        </div>
                    </div>
                    <button type="button" class="card-expand-btn" onclick="toggleExpand(this, event)">
                        <i class="fa-solid fa-chevron-down"></i>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php if ($totalStudents > $perPage): ?>
        <div class="pagination-nav">
            <?php $totalPages = (int)ceil($totalStudents / $perPage); ?>
            <?php if ($page > 1): ?>
            <a href="<?= $e($pageUrlBase . (str_contains($pageUrlBase, '?') ? '&' : '?') . 'p=' . ($page - 1)) ?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i> 上一页</a>
            <?php endif; ?>
            <span class="page-info"><?= (int)$page ?> / <?= $totalPages ?></span>
            <?php if ($page < $totalPages): ?>
            <a href="<?= $e($pageUrlBase . (str_contains($pageUrlBase, '?') ? '&' : '?') . 'p=' . ($page + 1)) ?>" class="page-btn">下一页 <i class="fa-solid fa-chevron-right"></i></a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- 充值弹窗 -->
<div class="modal-overlay" id="rechargeModal">
    <div class="recharge-modal">
        <div class="modal-header gradient-header">
            <span class="modal-title"><i class="fa-solid fa-shopping-cart"></i> 课程充值</span>
            <button class="modal-close" onclick="closeRechargeModal()">&times;</button>
        </div>
        <div class="modal-body-scroll">
            <form method="POST" class="form" id="rechargeForm" action="<?= $e($postUrl) ?>" autocomplete="off">
                <?= Csrf::field() ?>
                <!-- 学生信息 -->
                <div class="student-info-header">
                    <div class="student-avatar-large" id="modalStudentAvatar">?</div>
                    <div class="student-info-text">
                        <div class="student-name-large" id="modalStudentName"></div>
                        <div class="student-meta-large">
                            <span><i class="fa-solid fa-phone"></i> <span id="modalStudentPhone"></span></span>
                            <span><i class="fa-solid fa-graduation-cap"></i> 剩余 <span id="modalStudentHours"></span>节</span>
                        </div>
                    </div>
                </div>

                <input type="hidden" name="student_id" id="modal_student_id" value="">

                <div class="form-section">
                    <div class="form-section-title"><i class="fa-solid fa-book-open"></i> 选择课程套餐</div>

                    <?php if ($courses === []): ?>
                    <div class="empty-state-small">
                        <i class="fa-solid fa-book"></i>
                        <p>暂无可用课程</p>
                    </div>
                    <?php else: ?>
                    <div class="course-list-modal">
                        <?php foreach ($courses as $course):
                            $isActivity = (int)($course['course_type'] ?? 1) === 2;
                            $displayPrice = (float)$course['unit_price'];
                        ?>
                        <div class="course-item-modal" onclick='selectCourse(<?= (int)$course['id'] ?>, <?= json_encode((string)$course['name'], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($displayPrice) ?>, <?= (int)$course['total_lessons'] ?>, this)'>
                            <div class="course-info-modal">
                                <div class="course-name-modal">
                                    <?= $e($course['name']) ?>
                                    <?php if ($isActivity): ?>
                                    <span class="activity-tag"><i class="fa-solid fa-gift"></i> 活动</span>
                                    <?php endif; ?>
                                </div>
                                <div class="course-meta-modal">
                                    <span>共<?= (int)$course['total_lessons'] ?>节</span>
                                    <span>¥<?= $e(number_format($displayPrice)) ?>/节</span>
                                </div>
                            </div>
                            <div class="course-price-modal">¥<?= $e(number_format($displayPrice * (float)$course['total_lessons'])) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <?php if ($renewalPackages !== []): ?>
                    <div class="form-section-title" style="margin-top: 15px;"><i class="fa-solid fa-box"></i> 续费包</div>
                    <div class="course-list-modal">
                        <?php foreach ($renewalPackages as $pkg):
                            $unitPrice = (float)($pkg['course_unit_price'] ?? 0);
                        ?>
                        <div class="course-item-modal renewal-pkg-modal" onclick='selectRenewal(<?= (int)$pkg['id'] ?>, <?= json_encode((string)$pkg['name'], JSON_UNESCAPED_UNICODE) ?>, <?= (int)$pkg['course_id'] ?>, <?= json_encode((string)$pkg['course_name'], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode((float)$pkg['lessons']) ?>, <?= json_encode((float)$pkg['price']) ?>, <?= json_encode($unitPrice) ?>, this)'>
                            <div class="course-info-modal">
                                <div class="course-name-modal"><?= $e($pkg['name']) ?> <span class="renewal-tag"><i class="fa-solid fa-tags"></i> 续费包</span></div>
                                <div class="course-meta-modal">
                                    <span><?= $e($pkg['course_name'] ?: '—') ?></span>
                                    <span><?= e((string)(float)$pkg['lessons']) ?>课时</span>
                                </div>
                            </div>
                            <div class="course-price-modal">¥<?= $e(number_format((float)$pkg['price'])) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <input type="hidden" name="course_id" id="course_id" value="">
                <input type="hidden" name="renewal_package_id" id="renewal_package_id" value="0">

                <div class="form-group">
                    <label><i class="fa-solid fa-check-circle"></i> 已选课程</label>
                    <input type="text" id="selected_course_name" readonly placeholder="请点击上方课程选择" class="input-readonly">
                </div>

                <div class="form-group">
                    <label for="teacher_id"><i class="fa-solid fa-user-tie"></i> 授课老师 *</label>
                    <select name="teacher_id" id="teacher_id" required>
                        <option value="">请选择授课老师</option>
                        <?php foreach ($teachers as $teacher): ?>
                        <option value="<?= (int)$teacher['id'] ?>"><?= $e($teacher['real_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="hours"><i class="fa-solid fa-graduation-cap"></i> 购买课时数</label>
                        <input type="number" name="hours" id="hours" step="1" min="1" value="" required onchange="calculateAmount()">
                    </div>
                    <div class="form-group">
                        <label for="price"><i class="fa-solid fa-coins"></i> 单价（元/节）</label>
                        <input type="text" id="price" readonly value="" class="input-readonly">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="material_fee"><i class="fa-solid fa-file-invoice-dollar"></i> 教材费</label>
                        <input type="number" name="material_fee" id="material_fee" step="1" min="0" value="0" onchange="calculateAmount()">
                    </div>
                    <div class="form-group">
                        <label for="total_fee"><i class="fa-solid fa-calculator"></i> 应付费用</label>
                        <input type="text" id="total_fee" readonly value="¥0.00" class="input-readonly">
                    </div>
                </div>

                <div class="form-group">
                    <label for="amount"><i class="fa-solid fa-yen-sign"></i> 实付金额</label>
                    <input type="number" name="amount" id="amount" step="1" min="0" value="0" required>
                </div>

                <div class="form-group">
                    <label for="remark"><i class="fa-solid fa-comment"></i> 备注</label>
                    <textarea name="remark" id="remark" rows="2" placeholder="选填"></textarea>
                </div>

                <button type="submit" class="btn btn-primary btn-block"><i class="fa-solid fa-shopping-cart"></i> 确认购买</button>
            </form>
        </div>
    </div>
</div>

<script>
function toggleExpand(btn, e) {
    e.stopPropagation();
    var card = btn.closest('.search-result-card');
    card.classList.toggle('expanded');
}

function openRechargeModal(card) {
    var id = card.getAttribute('data-id');
    var name = card.getAttribute('data-name');
    var phone = card.getAttribute('data-phone');
    var hours = card.getAttribute('data-hours');

    // 设置学生信息
    document.getElementById('modal_student_id').value = id;
    document.getElementById('modalStudentAvatar').textContent = name.charAt(0);
    document.getElementById('modalStudentName').textContent = name;
    document.getElementById('modalStudentPhone').textContent = phone;
    document.getElementById('modalStudentHours').textContent = hours;

    // 重置表单
    document.getElementById('course_id').value = '';
    document.getElementById('renewal_package_id').value = 0;
    document.getElementById('selected_course_name').value = '';
    document.getElementById('hours').value = '';
    document.getElementById('price').value = '';
    document.getElementById('material_fee').value = 0;
    document.getElementById('total_fee').value = '¥0.00';
    document.getElementById('remark').value = '';
    document.getElementById('amount').value = '0';

    // 清除课程选中状态
    document.querySelectorAll('.course-item-modal').forEach(function (item) {
        item.classList.remove('selected');
    });

    // 显示弹窗
    document.getElementById('rechargeModal').classList.add('active');
}

function closeRechargeModal() {
    document.getElementById('rechargeModal').classList.remove('active');
}

// 点击背景关闭
document.getElementById('rechargeModal').addEventListener('click', function (e) {
    if (e.target === this) {
        closeRechargeModal();
    }
});

var currentPrice = 0;

function selectCourse(id, name, price, lessons, el) {
    document.getElementById('course_id').value = id;
    document.getElementById('renewal_package_id').value = 0;
    document.getElementById('selected_course_name').value = name + '（共' + lessons + '节）';
    document.getElementById('hours').value = lessons;
    document.getElementById('price').value = price;
    document.getElementById('material_fee').value = 0;
    currentPrice = Number(price) || 0;

    document.querySelectorAll('.course-item-modal').forEach(function (item) {
        item.classList.remove('selected');
    });
    if (el) {
        el.classList.add('selected');
    }

    calculateAmount();
}

function selectRenewal(pkgId, pkgName, courseId, courseName, lessons, price, unitPrice, el) {
    document.getElementById('course_id').value = courseId;
    document.getElementById('renewal_package_id').value = pkgId;
    document.getElementById('selected_course_name').value = pkgName + '（' + courseName + '，' + lessons + '课时）';
    document.getElementById('hours').value = lessons;
    document.getElementById('price').value = String(Math.round(Number(unitPrice)));
    document.getElementById('material_fee').value = 0;
    currentPrice = Number(unitPrice) || 0;

    document.querySelectorAll('.course-item-modal').forEach(function (item) {
        item.classList.remove('selected');
    });
    if (el) {
        el.classList.add('selected');
    }

    var totalFee = Number(price) || 0;
    document.getElementById('total_fee').value = '¥' + String(Math.round(totalFee));
    document.getElementById('amount').value = String(Math.round(totalFee));
}

function calculateAmount() {
    var hours = parseFloat(document.getElementById('hours').value) || 0;
    var materialFee = parseFloat(document.getElementById('material_fee').value) || 0;
    var totalFee = hours * currentPrice + materialFee;

    document.getElementById('total_fee').value = '¥' + String(Math.round(totalFee));
    document.getElementById('amount').value = String(Math.round(totalFee));
}

function closeSuccessModal() {
    document.getElementById('successModal').style.display = 'none';
    window.location.href = <?= json_encode($searchUrl, JSON_UNESCAPED_UNICODE) ?>;
}

<?php if ($studentId > 0 && $selectedStudent !== null): ?>
// 如果有选中的学生（访客转正后可能不在当前分页），用数据直开弹窗
document.addEventListener('DOMContentLoaded', function () {
    var card = document.querySelector('.search-result-card[data-id="<?= $studentId ?>"]');
    if (card) {
        openRechargeModal(card);
        return;
    }
    var fake = document.createElement('div');
    fake.setAttribute('data-id', '<?= (int)$selectedStudent['id'] ?>');
    fake.setAttribute('data-name', <?= json_encode((string)$selectedStudent['real_name'], JSON_UNESCAPED_UNICODE) ?>);
    fake.setAttribute('data-phone', <?= json_encode((string)($selectedStudent['phone'] ?: '未绑定'), JSON_UNESCAPED_UNICODE) ?>);
    fake.setAttribute('data-hours', '<?= $e(R::hours(R::remainingHours((int)$selectedStudent['id']))) ?>');
    openRechargeModal(fake);
});
<?php endif; ?>
</script>

<?php student_admin_footer(); ?>
