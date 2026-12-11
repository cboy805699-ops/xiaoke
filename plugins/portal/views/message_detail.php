<?php
/**
 * 消息详情（P10c 迁移自旧 pages/message_detail.php）：
 * 类型图标、购买申请确认/拒绝（管理员）、调课申请审核入口、打卡/作业业务入口。
 */
use App\Core\Csrf;

require __DIR__ . '/_layout.php';
// 与 message_list 同源：旧 renderFooter 同页双角色，管理员/老师挂管理底栏（迁移时写死学员底栏）
require_once __DIR__ . '/_admin_layout.php';
$isAdminCtx = in_array((int)\App\Auth\Session::get('role', 0), [2, 3], true);

portal_layout_header('消息详情', '', '/assets/portal/css/pages/message_detail.css?v=pages-2');
$displayContent = (string)($message['content'] ?? '');
$displayContent = preg_replace('/完成了打卡任务/u', '完成打卡', $displayContent) ?? $displayContent;
$displayContent = preg_replace('/[，,。.、；;]+\s*(?=（补卡）)/u', '', $displayContent) ?? $displayContent;
$displayContent = preg_replace('/。\s*(（补卡）)/u', '$1', $displayContent) ?? $displayContent;
$viewIsRenewal = $extra && ($extra['type'] ?? '') === 'renewal';
$viewHours = (int)($extra['hours'] ?? $extra['lessons'] ?? 0);
$viewPrice = (float)($extra['price'] ?? 0);
$viewAmount = $extra && isset($extra['amount'])
    ? (float)$extra['amount']
    : ($viewIsRenewal ? $viewPrice : round($viewHours * $viewPrice, 2));
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-envelope-open"></i>消息详情
        </div>
        <div class="page-title-actions">
            <a href="<?= e($listUrl) ?>" class="page-title-btn outline">
                <i class="fa-solid fa-arrow-left"></i> 返回列表
            </a>
        </div>
    </div>
</div>

<?php if (!empty($flash['message'])): ?>
<div class="msg-detail-page" style="padding-bottom:0">
    <div class="card" style="margin:12px 15px 0;padding:12px 14px;color:<?= ($flash['type'] ?? '') === 'success' ? '#169a6a' : '#dc2626' ?>">
        <?= e((string)$flash['message']) ?>
    </div>
</div>
<?php endif; ?>

<div class="msg-detail-page">
    <div class="card msg-detail-card">
        <div class="msg-detail-header">
            <div class="message-icon <?= e($iconBg) ?>">
                <i class="<?= e($iconClass) ?>"></i>
            </div>
            <div class="msg-detail-head-text">
                <div class="msg-detail-title"><?= e($message['title']) ?></div>
                <div class="msg-detail-meta">
                    <span><i class="fa-solid fa-clock"></i> <?= e($formatDate((string)$message['created_at'])) ?></span>
                </div>
            </div>
        </div>

        <div class="message-content"><?= nl2br(e($displayContent)) ?></div>

        <?php if ($extra && $isStaff && isset($extra['course_name'])): ?>
        <div class="msg-extra-block msg-extra-purchase">
            <h4 class="msg-extra-title"><i class="fa-solid fa-shopping-cart"></i> <?= $viewIsRenewal ? '续费包购买详情' : '购买详情' ?></h4>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-user"></i> 学生</span>
                <span><?= e($extra['student_name'] ?? '') ?></span>
            </div>
            <?php if ($viewIsRenewal): ?>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-box"></i> 续费包</span>
                <span><?= e($extra['renewal_name'] ?? '') ?></span>
            </div>
            <?php endif; ?>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-book"></i> 课程</span>
                <span><?= e($extra['course_name']) ?></span>
            </div>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-calendar"></i> 课时数</span>
                <span><?= $viewHours ?> 节</span>
            </div>
            <?php if (!$viewIsRenewal): ?>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-tag"></i> 单价</span>
                <span>¥<?= number_format($viewPrice, 2) ?>/节</span>
            </div>
            <?php endif; ?>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-money-bill"></i> <?= $viewIsRenewal ? '价格' : '总价' ?></span>
                <span class="msg-detail-price">¥<?= number_format($viewAmount, 2) ?></span>
            </div>
            <?php if (!empty($extra['remark'])): ?>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-comment"></i> 备注</span>
                <span><?= e($extra['remark']) ?></span>
            </div>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
            <div class="card-actions" style="display:flex;flex-direction:column;gap:8px;">
                <form method="POST" onsubmit="return confirm('确认后课时将立即到账，确定吗？');">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="confirm_purchase" value="1">
                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fa-solid fa-check"></i> 确认到账（线下）
                    </button>
                </form>
                <form method="POST" onsubmit="return confirm('确定拒绝该购买申请吗？拒绝后将通知学生。');">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="reject_purchase" value="1">
                    <input type="text" name="reject_reason" class="form-input" placeholder="拒绝原因（选填）" style="margin-bottom:8px;width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px;">
                    <button type="submit" class="btn btn-danger btn-block">
                        <i class="fa-solid fa-xmark"></i> 拒绝申请
                    </button>
                </form>
                <a href="<?= e($legacyUrl('student_select_course', ['student_id' => (int)($extra['student_id'] ?? 0), 'course_id' => (int)($extra['course_id'] ?? 0)])) ?>" class="btn btn-secondary btn-block">
                    <i class="fa-solid fa-edit"></i> 调整后开课
                </a>
            </div>
            <?php else: ?>
            <p style="margin:12px 0 0;font-size:12px;color:#94a3b8;line-height:1.5;">加课时需由校区管理确认，老师可查看申请详情。</p>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($classRequest && $isStaff): ?>
        <div class="msg-extra-block msg-extra-schedule">
            <h4 class="msg-extra-title"><i class="fa-solid fa-clock-rotate-left"></i> 调课申请</h4>
            <?php if ($classPending): ?>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-user"></i> 学生</span>
                <span><?= e($classRequest['student_name'] ?: '学生') ?></span>
            </div>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-book"></i> 课程</span>
                <span><?= e($classRequest['course_name'] ?: '课程') ?></span>
            </div>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-clock"></i> 原时间</span>
                <span><?= e($timeLabel($classRequest['class_time'])) ?></span>
            </div>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-arrow-right"></i> 申请时间</span>
                <span style="color:var(--xk-link-blue,#2563eb);font-weight:600;"><?= e($timeLabel($classRequest['pending_class_time'])) ?></span>
            </div>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-hourglass-half"></i> 提交时间</span>
                <span><?= e((string)$classRequest['pending_class_time_at']) ?></span>
            </div>
            <?php else: ?>
            <p class="msg-extra-desc"><?= $classRequest
                ? ('该调课申请已处理或已被撤回，当前上课时间：' . e($timeLabel($classRequest['class_time'])))
                : '该调课申请已处理或已被撤回。' ?></p>
            <?php endif; ?>

            <div class="card-actions" style="display:flex;flex-direction:column;gap:8px;">
                <?php if ($classPending && $isAdmin): ?>
                <form method="POST" action="<?= e($legacyUrl('class_time_list')) ?>" onsubmit="return confirm('按申请时间修改该学生的上课时间？');">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="student_course_id" value="<?= (int)$classRequest['id'] ?>">
                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fa-solid fa-check"></i> 通过并生效
                    </button>
                </form>
                <form method="POST" action="<?= e($legacyUrl('class_time_list')) ?>" onsubmit="return confirm('确定拒绝该调课申请吗？学生将收到通知。');">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="reject">
                    <input type="hidden" name="student_course_id" value="<?= (int)$classRequest['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-block">
                        <i class="fa-solid fa-xmark"></i> 拒绝申请
                    </button>
                </form>
                <?php elseif ($classPending): ?>
                <p class="msg-extra-desc">调课需由校区管理审核通过后生效。</p>
                <?php endif; ?>
                <a href="<?= e($legacyUrl('class_time_list')) ?>" class="btn btn-secondary btn-block">
                    <i class="fa-solid fa-list-check"></i> 打开上课时间管理
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($extra && $isStaff && ($extra['type'] ?? '') === 'checkin_submit'): ?>
        <div class="msg-extra-block msg-extra-checkin">
            <h4 class="msg-extra-title"><i class="fa-solid fa-calendar-check"></i> 打卡详情</h4>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-user"></i> 学生</span>
                <span><?= e($extra['student_name'] ?? '') ?></span>
            </div>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-tasks"></i> 打卡任务</span>
                <span><?= e($extra['task_title'] ?? '') ?></span>
            </div>
            <div class="msg-detail-row">
                <span><i class="fa-solid fa-calendar-day"></i> 打卡日期</span>
                <span><?= e($extra['checkin_date'] ?? '') ?></span>
            </div>
            <div class="card-actions">
                <a href="<?= e($legacyUrl('checkin_student_records', ['task_id' => (int)($extra['task_id'] ?? 0), 'student_id' => (int)($extra['student_id'] ?? 0)])) ?>" class="btn btn-primary btn-block">
                    <i class="fa-solid fa-eye"></i> 查看打卡详情
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($extra && $isStaff && ($extra['type'] ?? '') === 'homework' && !empty($extra['submission_id'])): ?>
        <div class="msg-extra-block msg-extra-homework">
            <h4 class="msg-extra-title"><i class="fa-solid fa-book-open"></i> 作业详情</h4>
            <p class="msg-extra-desc">学生已提交作业，请及时点评并给予积分奖励。</p>
            <div class="card-actions">
                <a href="<?= e($legacyUrl('homework_chat', ['submission_id' => (int)$extra['submission_id']])) ?>" class="btn btn-warning btn-block">
                    <i class="fa-solid fa-comment"></i> 去点评作业
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($extra && $isStudent && ($extra['type'] ?? '') === 'homework_review' && !empty($extra['submission_id'])): ?>
        <div class="msg-extra-block msg-extra-success">
            <h4 class="msg-extra-title"><i class="fa-solid fa-check-circle"></i> 作业已点评</h4>
            <p class="msg-extra-desc">您的作业已被老师点评，点击下方按钮查看详情。</p>
            <div class="card-actions">
                <a href="<?= e($legacyUrl('homework_chat', ['submission_id' => (int)$extra['submission_id']])) ?>" class="btn btn-success btn-block">
                    <i class="fa-solid fa-eye"></i> 查看点评详情
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($extra && $isStudent && ($extra['type'] ?? '') === 'checkin_review' && !empty($extra['task_id'])): ?>
        <div class="msg-extra-block msg-extra-success">
            <h4 class="msg-extra-title"><i class="fa-solid fa-check-circle"></i> 打卡已点评</h4>
            <p class="msg-extra-desc">您的打卡已被老师点评，点击下方按钮查看详情。</p>
            <div class="card-actions">
                <a href="<?= e($legacyUrl('checkin_record', ['task_id' => (int)$extra['task_id']])) ?>" class="btn btn-success btn-block">
                    <i class="fa-solid fa-eye"></i> 查看打卡详情
                </a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ((int)$message['msg_type'] === \Plugin\portal\MessageService::MSG_TYPE_CHECKIN && $isStudent && !empty($extra['task_id']) && ($extra['type'] ?? '') !== 'manual_checkin'): ?>
        <div class="card-actions">
            <a href="<?= e($legacyUrl('checkin_record', ['task_id' => (int)$extra['task_id']])) ?>" class="btn btn-primary btn-block">
                <i class="fa-solid fa-calendar-check"></i> 参与打卡
            </a>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($isAdminCtx) { admin_layout_footer_nav(); } else { portal_layout_footer('messages'); } ?>
