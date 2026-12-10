<?php
/**
 * 学员退费结算（R3-3 视觉还原 · 旧 pages/student_refund.php:303-449 + css/student_refund.css?v=2）。
 * 功能契约不变：POST student/refund（refund_course+refund_amount+remark 单课 / refund_all+refund_amount_all+remark_all 全部，CSRF 保留）；
 * 退费口径文案与旧版逐字一致（消课先扣主课、最后扣赠课；赠课不退钱）。
 * 差异备案：旧版单课退费为每课程卡内联表单；新控制器单课入口等价（refund_course+refund_amount），
 * 沿用旧版卡内联形态。
 *
 * @var array $student @var array $details @var float $totalRefund @var float $totalRemaining @var string $error @var ?array $flash @var string $csrfField @var string $backUrl
 */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('学生退费', $backUrl, '/assets/portal/css/pages/student_refund.css?v=2');
student_admin_flash($flash);
$disabled = (int)$student['status'] === 0;

$fmtH = static function (float $h): string {
    return rtrim(rtrim(number_format($h, 1, '.', ''), '0'), '.');
};
?>
<div class="srf-page">
    <div class="page-title-box">
        <div class="page-title-row">
            <div class="page-title">
                <i class="fa-solid fa-money-bill-transfer"></i>学生退费
            </div>
            <div class="page-title-actions">
                <a href="<?= e(TenantResolver::url('student')) ?>" class="page-title-btn">
                    <i class="fa-solid fa-arrow-left"></i> 返回
                </a>
            </div>
        </div>
    </div>

    <?php if ($error !== ''): ?>
    <div class="srf-alert is-error"><i class="fa-solid fa-circle-exclamation"></i><?= e($error) ?></div>
    <?php endif; ?>

    <div class="srf-card">
        <div class="srf-card-title">学生信息</div>
        <div class="srf-student">
            <div class="srf-avatar" aria-hidden="true"><?= e(mb_substr((string)$student['real_name'], 0, 1)) ?></div>
            <div class="srf-meta">
                <div class="srf-name"><?= e((string)$student['real_name']) ?></div>
                <div class="srf-sub"><?= e((string)($student['phone'] ?: '未绑定手机')) ?></div>
            </div>
            <span class="srf-status <?= $disabled ? 'is-off' : '' ?>">
                <?= $disabled ? '已禁用' : '正常' ?>
            </span>
        </div>
    </div>

    <?php if ($details !== [] && !$disabled): ?>

    <div class="srf-card">
        <div class="srf-card-title">各课程退费明细</div>
        <div class="srf-formula">退费口径：消课先扣主课、最后扣赠课。可退金额 = 实付金额 − 课时单价 × 已消主课课时 − 教材费（课时单价按实付折算；赠课不退钱，退费后剩余赠课一并清零）</div>
        <div class="srf-course-list">
            <?php foreach ($details as $detail): ?>
            <div class="srf-course" id="course-<?= (int)$detail['course_id'] ?>">
                <div class="srf-course-head">
                    <div class="srf-course-name"><?= e((string)$detail['course_name']) ?></div>
                    <div class="srf-course-money">¥<?= e(number_format((float)$detail['refund_amount'], 2)) ?></div>
                </div>
                <div class="srf-grid">
                    <div class="srf-cell">
                        <span>购买课时</span>
                        <strong><?= e($fmtH((float)$detail['total_hours'])) ?></strong>
                    </div>
                    <div class="srf-cell">
                        <span>实付金额</span>
                        <strong>¥<?= e(number_format((float)$detail['total_amount'], 2)) ?></strong>
                    </div>
                    <div class="srf-cell">
                        <span>课时单价（折算）</span>
                        <strong>¥<?= e(number_format((float)$detail['unit_price'], 2)) ?></strong>
                    </div>
                    <?php if ((float)$detail['material_fee'] > 0): ?>
                    <div class="srf-cell">
                        <span>教材费</span>
                        <strong class="is-warn">¥<?= e(number_format((float)$detail['material_fee'], 2)) ?></strong>
                    </div>
                    <?php endif; ?>
                    <div class="srf-cell">
                        <span>已消课时</span>
                        <strong><?= e($fmtH((float)$detail['lesson_consumed'])) ?></strong>
                    </div>
                    <?php if ((float)$detail['gift_hours'] > 0): ?>
                    <div class="srf-cell">
                        <span>赠课课时</span>
                        <strong class="is-warn"><?= e($fmtH((float)$detail['gift_hours'])) ?></strong>
                    </div>
                    <?php endif; ?>
                    <div class="srf-cell">
                        <span>剩余课时</span>
                        <strong class="is-ok"><?= e($fmtH((float)$detail['remaining_hours'])) ?></strong>
                    </div>
                    <div class="srf-cell">
                        <span>可退课时</span>
                        <strong class="is-danger"><?= e($fmtH((float)$detail['refundable_hours'])) ?></strong>
                    </div>
                </div>
                <?php if ((float)$detail['remaining_hours'] > 0): ?>
                <form method="POST" class="srf-course-action"
                      action="<?= e(TenantResolver::url('student/refund', ['id' => $student['id']])) ?>"
                      onsubmit="return confirm('确定退课程【<?= e((string)$detail['course_name']) ?>】？\n将清空该课程剩余 <?= e($fmtH((float)$detail['remaining_hours'])) ?> 课时（含赠课，赠课不退费），退费 ¥<?= e(number_format((float)$detail['refund_amount'], 2)) ?>')">
                    <?= $csrfField ?>
                    <input type="hidden" name="refund_course" value="<?= (int)$detail['course_id'] ?>">
                    <input type="hidden" name="refund_amount" value="<?= e(number_format((float)$detail['refund_amount'], 2, '.', '')) ?>">
                    <input type="hidden" name="remark" value="">
                    <button type="submit" class="srf-btn-course"><i class="fa-solid fa-money-bill-wave"></i> 退此课程</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="srf-summary">
            <div class="srf-summary-row">
                <span>总剩余课时</span>
                <strong><?= e($fmtH($totalRemaining)) ?></strong>
            </div>
            <div class="srf-summary-row is-total">
                <span>建议退费总额</span>
                <strong>¥<?= e(number_format($totalRefund, 2)) ?></strong>
            </div>
        </div>
    </div>

    <form method="POST" class="srf-card is-danger-card"
          action="<?= e(TenantResolver::url('student/refund', ['id' => $student['id']])) ?>"
          onsubmit="return confirm('确定办理全部退费并禁用该学生吗？此操作不可撤销！')">
        <div class="srf-card-title is-danger">全部退费（禁用账户）</div>
        <?= $csrfField ?>
        <input type="hidden" name="refund_all" value="1">

        <div class="srf-field">
            <label class="srf-label" for="refund_amount_all">退费金额（元） *</label>
            <input type="number" class="srf-input" id="refund_amount_all" name="refund_amount_all" step="0.01" min="0" value="<?= e(number_format($totalRefund, 2, '.', '')) ?>">
            <div class="srf-warn-hint">全部退费将清空所有课程剩余课时并禁用学生账户</div>
        </div>

        <div class="srf-field">
            <label class="srf-label" for="remark_all">备注（可选）</label>
            <textarea class="srf-textarea" id="remark_all" name="remark_all" rows="3" placeholder="请输入退费原因或备注"></textarea>
        </div>

        <div class="srf-footer">
            <a href="<?= e($backUrl) ?>" class="srf-btn-back">返回</a>
            <button type="submit" class="srf-btn-danger"><i class="fa-solid fa-triangle-exclamation"></i> 确认全部退费</button>
        </div>
    </form>

    <?php elseif ($disabled): ?>
    <div class="srf-card">
        <div class="srf-empty">
            <i class="fa-solid fa-ban"></i>
            <p>该学生已处于禁用状态</p>
            <a href="<?= e(TenantResolver::url('student')) ?>" class="srf-btn-back srf-empty-btn">返回列表</a>
        </div>
    </div>
    <?php else: ?>
    <div class="srf-card">
        <div class="srf-empty">
            <i class="fa-solid fa-box-open"></i>
            <p>该学生暂无可退费的课程</p>
            <a href="<?= e(TenantResolver::url('student')) ?>" class="srf-btn-back srf-empty-btn">返回列表</a>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php student_admin_footer(); ?>
