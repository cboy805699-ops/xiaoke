<?php
/**
 * 学员详情（R3-3 视觉还原 · 旧 pages/student_detail.php:104-364 + css/pages/student_detail.css?v=pages-2）。
 * 功能契约不变：取消赠课/撤销充值 POST student/detail/{id}（form_action=gift_id/record_id，CSRF 保留）；
 * 快捷操作 4 入口指向新路由（批次 B 已补：销课录入/选择课程/修改时间/课时记录，DF-003）。
 * 差异备案：旧版「编辑」按钮跳 student_edit；新版同跳 student/edit/{id}。
 *
 * @var array $student @var array $stats @var array $courses @var array $times @var array $records @var array $cancelledGifts @var bool $isAdmin @var ?array $flash @var string $backUrl
 */
use App\Tenant\TenantResolver;
use Plugin\portal\PortalService;
use Plugin\student\StudentHourService;

require __DIR__ . '/_layout.php';
student_admin_header('学生详情', $backUrl, '/assets/portal/css/pages/student_detail.css?v=pages-2');

$days = [1 => '周一', 2 => '周二', 3 => '周三', 4 => '周四', 5 => '周五', 6 => '周六', 7 => '周日'];
$timeMap = [];
foreach ($times as $t) {
    $timeMap[(int)$t['id']] = $t;
}
?>
<!-- 页面标题 -->
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-user"></i>
            学生详情
        </div>
        <div class="page-title-actions">
            <button class="page-title-btn green" onclick="location.href='<?= e(TenantResolver::url('student/edit/' . $student['id'])) ?>'">
                <i class="fa-solid fa-edit"></i> 编辑
            </button>
        </div>
    </div>
</div>

<?php if (!empty($flash['message'])): ?>
<div class="detail-card" style="padding:10px 15px;color:<?= ($flash['type'] ?? '') === 'success' ? '#169a6a' : '#dc2626' ?>">
    <?= e((string)$flash['message']) ?>
</div>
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

<!-- 基本信息 -->
<div class="detail-card">
    <div class="card-title">
        <i class="fa-solid fa-user"></i>
        基本信息
    </div>
    <div class="detail-item">
        <div class="detail-label">手机号码</div>
        <div class="detail-value"><?= e((string)($student['phone'] ?: '未绑定')) ?></div>
    </div>
    <div class="detail-item">
        <div class="detail-label">入学时间</div>
        <div class="detail-value"><?= e((string)($student['created_at'] ? date('Y-m-d H:i', strtotime((string)$student['created_at'])) : '-')) ?></div>
    </div>
</div>

<!-- 快捷操作 -->
<div class="action-card">
    <div class="card-title">
        <i class="fa-solid fa-cogs"></i>
        快捷操作
    </div>
    <div class="action-grid">
        <a href="<?= e(TenantResolver::url('course/record-add', ['student_id' => $student['id']])) ?>" class="action-btn">
            <i class="fa-solid fa-check"></i>
            <span>销课录入</span>
        </a>
        <?php if ($isAdmin): ?>
        <a href="<?= e(TenantResolver::url('student/select-course', ['student_id' => $student['id']])) ?>" class="action-btn">
            <i class="fa-solid fa-book"></i>
            <span>选择课程</span>
        </a>
        <?php endif; ?>
        <a href="<?= e(TenantResolver::url('student/edit-schedule', ['student_id' => $student['id']])) ?>" class="action-btn">
            <i class="fa-solid fa-calendar-edit"></i>
            <span>修改时间</span>
        </a>
        <a href="<?= e(TenantResolver::url('course/records', ['student_id' => $student['id']])) ?>" class="action-btn">
            <i class="fa-solid fa-history"></i>
            <span>课时记录</span>
        </a>
    </div>
</div>

<?php if ($courses !== []): ?>
<!-- 课程信息 -->
<div class="detail-card">
    <div class="card-title">
        <i class="fa-solid fa-book"></i>
        课程信息
    </div>
    <?php foreach ($courses as $sc): ?>
    <div class="course-item">
        <div class="course-name-row">
            <strong><?= e((string)($sc['course_name'] ?: '#' . $sc['course_id'])) ?></strong>
            <?php if (!empty($sc['teacher_name'])): ?>
            <span class="teacher-name"><?= e((string)$sc['teacher_name']) ?></span>
            <?php endif; ?>
            <?php
            // 检查学程时效状态
            $today = date('Y-m-d');
            $isExpired = false;
            $isNotStarted = false;
            if (!empty($sc['valid_until']) && (string)$sc['valid_until'] < $today) {
                $isExpired = true;
            } elseif (!empty($sc['valid_from']) && (string)$sc['valid_from'] > $today) {
                $isNotStarted = true;
            }
            ?>
            <?php if ($isExpired): ?>
            <span class="badge badge-danger">已过期</span>
            <?php elseif ($isNotStarted): ?>
            <span class="badge badge-warning">未开始</span>
            <?php elseif (!empty($sc['valid_from']) || !empty($sc['valid_until'])): ?>
            <span class="badge badge-success">有效</span>
            <?php endif; ?>
        </div>
        <?php if (!empty($sc['valid_from']) || !empty($sc['valid_until'])): ?>
        <div class="validity-info">
            <i class="fa-solid fa-calendar"></i>
            <?php if (!empty($sc['valid_from']) && !empty($sc['valid_until'])): ?>
                有效期：<?= e(substr((string)$sc['valid_from'], 0, 10)) ?> 至 <?= e(substr((string)$sc['valid_until'], 0, 10)) ?>
            <?php elseif (!empty($sc['valid_from'])): ?>
                生效日期：<?= e(substr((string)$sc['valid_from'], 0, 10)) ?>
            <?php else: ?>
                截止日期：<?= e(substr((string)$sc['valid_until'], 0, 10)) ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php
        $courseTimeIds = !empty($sc['class_time']) ? json_decode((string)$sc['class_time'], true) : [];
        $courseTimes = [];
        if (is_array($courseTimeIds)) {
            foreach ($courseTimeIds as $tid2) {
                if (isset($timeMap[(int)$tid2])) {
                    $courseTimes[] = $timeMap[(int)$tid2];
                }
            }
        }
        ?>
        <?php if ($courseTimes !== []): ?>
        <div class="course-time-tags">
            <?php foreach ($courseTimes as $ct): ?>
            <span class="class-time-tag"><?= e((string)($days[(int)$ct['day_of_week']] ?? '')) ?> <?= e(substr((string)$ct['start_time'], 0, 5)) ?>-<?= e(substr((string)$ct['end_time'], 0, 5)) ?></span>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="no-time">暂未设置上课时间</div>
        <?php endif; ?>
        <?php if ($isAdmin): ?>
        <div class="course-actions">
            <a href="<?= e(TenantResolver::url('student/set-validity', ['student_id' => $student['id'], 'course_id' => $sc['course_id']])) ?>" class="btn-link">设置时效</a>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- 课时记录 -->
<div class="detail-card">
    <div class="card-title">
        <i class="fa-solid fa-history"></i>
        课时记录
    </div>
    <?php if ($records === []): ?>
    <div class="empty-state">
        <i class="fa-solid fa-inbox"></i>
        <p>暂无记录</p>
    </div>
    <?php else: ?>
    <ul class="record-list">
        <?php foreach ($records as $record): ?>
        <?php
            $isAdminGift = StudentHourService::isGiftRecord($record);
            $isGift = $isAdminGift || (
                (int)($record['record_type'] ?? 0) === StudentHourService::RECORD_TYPE_RECHARGE
                && StudentHourService::isGiftLikeRemark((string)($record['remark'] ?? ''))
            );
            $isGiftCancel = StudentHourService::isGiftCancelRecord($record);
            $giftCancelled = $isAdminGift && !empty($cancelledGifts[(int)$record['id']]);
            if ($isGiftCancel) {
                $typeLabel = '取消赠课';
                $typeBadge = 'warning';
                $typeIcon = 'rotate-left';
                $courseLabel = '扣回赠课';
            } elseif ($isGift) {
                $typeLabel = '赠课';
                $typeBadge = 'success';
                $typeIcon = 'gift';
                $remarkText = (string)($record['remark'] ?? '');
                if (str_starts_with($remarkText, '赠送课时：')) {
                    $courseLabel = mb_substr($remarkText, mb_strlen('赠送课时：')) ?: '赠送课时';
                } else {
                    $courseLabel = '赠送课时';
                }
            } elseif ((int)$record['record_type'] === StudentHourService::RECORD_TYPE_DEDUCT) {
                $typeLabel = '销课';
                $typeBadge = 'danger';
                $typeIcon = 'minus';
                $courseLabel = (string)($record['course_name'] ?: '销课');
            } elseif ((int)$record['record_type'] === StudentHourService::RECORD_TYPE_RECHARGE) {
                $typeLabel = '充值';
                $typeBadge = 'success';
                $typeIcon = 'plus';
                $courseLabel = (string)($record['course_name'] ?: '课时充值');
            } else {
                $typeLabel = '退款';
                $typeBadge = 'warning';
                $typeIcon = 'rotate-left';
                $courseLabel = (string)($record['course_name'] ?: '退款');
            }
        ?>
        <li class="record-item<?= $giftCancelled ? ' is-gift-cancelled' : '' ?>">
            <div class="record-info">
                <span class="record-type badge badge-<?= $typeBadge ?>">
                    <i class="fa-solid fa-<?= $typeIcon ?>"></i>
                    <?= $typeLabel ?>
                </span>
                <span class="record-course">
                    <?= e($courseLabel) ?>
                    <?php if ($giftCancelled): ?>
                    <span class="gift-cancelled-tag">已取消</span>
                    <?php endif; ?>
                </span>
            </div>
            <div class="record-meta">
                <span class="record-hours <?= ((int)$record['record_type'] === StudentHourService::RECORD_TYPE_DEDUCT) ? 'text-danger' : 'text-success' ?>">
                    <?= ((int)$record['record_type'] === StudentHourService::RECORD_TYPE_DEDUCT) ? '-' : '+' ?><?= e(PortalService::formatHours((float)$record['hours'])) ?>节
                </span>
                <span class="record-time"><?= e((string)($record['created_at'] ? date('Y-m-d H:i', strtotime((string)$record['created_at'])) : '-')) ?></span>
                <?php $giftAvailable = ((float)($stats['gift'] ?? 0)) + 1e-9 >= (float)$record['hours']; ?>
                <?php if ($isAdmin && $isAdminGift && !$giftCancelled): ?>
                    <?php if ($giftAvailable): ?>
                    <form method="POST" class="record-cancel-form" onsubmit="return confirm('确定取消这笔赠课 <?= e(PortalService::formatHours((float)$record['hours'])) ?> 节吗？\n取消后将从剩余课时中扣回。');">
                        <?= $csrfField ?>
                        <input type="hidden" name="form_action" value="cancel_gift">
                        <input type="hidden" name="gift_id" value="<?= (int)$record['id'] ?>">
                        <button type="submit" class="record-cancel-btn">取消</button>
                    </form>
                    <?php else: ?>
                    <span class="gift-cancelled-tag">已消耗</span>
                    <?php endif; ?>
                <?php elseif ($isAdmin && (int)$record['record_type'] === StudentHourService::RECORD_TYPE_RECHARGE && !$isGift): ?>
                    <form method="POST" class="record-cancel-form" onsubmit="return confirm('确定撤销这笔充值吗？\n【<?= e($courseLabel) ?>】<?= e(PortalService::formatHours((float)$record['hours'])) ?> 节\n撤销后该条充值记录将删除，课时同步扣回。');">
                        <?= $csrfField ?>
                        <input type="hidden" name="form_action" value="revoke_recharge">
                        <input type="hidden" name="record_id" value="<?= (int)$record['id'] ?>">
                        <button type="submit" class="record-cancel-btn">撤销</button>
                    </form>
                <?php endif; ?>
            </div>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>

<?php student_admin_footer(); ?>
