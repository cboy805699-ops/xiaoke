<?php
/** @var array|null $student @var array|null $teacher @var string $error */
use App\Tenant\TenantResolver;
use Plugin\referral\services\ReferralService;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('佣金设置', '教务');
$studentType = (int)($student['commission_type'] ?? ReferralService::TYPE_FIXED);
$teacherType = (int)($teacher['commission_type'] ?? ReferralService::TYPE_FIXED);
?>
<?php if ($error !== ''): ?><div class="xk-flash error"><?= e($error) ?></div><?php endif; ?>

<form method="post" action="<?= e(TenantResolver::url('/referral/settings')) ?>">
    <div class="xk-card">
        <div class="xk-card-head"><strong>学生推荐奖励</strong></div>
        <div class="xk-form-row">
            <label><input type="radio" name="student_type" value="<?= ReferralService::TYPE_FIXED ?>"<?= $studentType === ReferralService::TYPE_FIXED ? ' checked' : '' ?>> 金额（元）</label>
            <label><input type="radio" name="student_type" value="<?= ReferralService::TYPE_LESSONS ?>"<?= $studentType === ReferralService::TYPE_LESSONS ? ' checked' : '' ?>> 课时（节）</label>
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <label class="xk-form-label" for="stMoney">奖励金额（元）</label>
            <input class="xk-input" id="stMoney" type="number" name="student_money_value" step="0.01" value="<?= e((string)($student['commission_value'] ?? 50)) ?>">
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <label class="xk-form-label" for="stLessons">奖励课时（节）</label>
            <input class="xk-input" id="stLessons" type="number" name="student_lessons_value" value="<?= (int)($student['commission_lessons'] ?? 5) ?>">
        </div>
        <p class="xk-muted" style="margin-top:12px;font-size:12px">学生成功推荐新生充值后获得的奖励金额 / 课时（二选一，按上方选择的类型生效）。</p>
    </div>

    <div class="xk-card" style="margin-top:14px">
        <div class="xk-card-head"><strong>老师推荐佣金</strong></div>
        <div class="xk-form-row">
            <label><input type="radio" name="teacher_type" value="<?= ReferralService::TYPE_FIXED ?>"<?= $teacherType === ReferralService::TYPE_FIXED ? ' checked' : '' ?>> 固定金额（元）</label>
            <label><input type="radio" name="teacher_type" value="<?= ReferralService::TYPE_PERCENT ?>"<?= $teacherType === ReferralService::TYPE_PERCENT ? ' checked' : '' ?>> 按比例（%）</label>
        </div>
        <div class="xk-form-row" style="margin-top:12px">
            <label class="xk-form-label" for="tcValue">佣金值</label>
            <input class="xk-input" id="tcValue" type="number" name="teacher_value" step="0.01" required value="<?= e((string)($teacher['commission_value'] ?? 100)) ?>">
        </div>
        <p class="xk-muted" style="margin-top:12px;font-size:12px">老师成功推荐新生充值后获得的佣金（按比例时只取整数元）。</p>
    </div>

    <div class="xk-form-row" style="margin-top:14px">
        <button class="xk-btn xk-btn-primary" type="submit">保存设置</button>
        <a class="xk-btn xk-btn-ghost" href="<?= e(TenantResolver::url('/referral/withdraw-review')) ?>">提现审核</a>
    </div>
</form>

<div class="xk-card" style="margin-top:14px">
    <div class="xk-card-head"><strong>佣金规则说明</strong></div>
    <ul style="padding-left:20px;line-height:1.9;font-size:13px">
        <li><b>固定金额：</b>被推荐人缴费成功后，推荐人获得固定金额的佣金。</li>
        <li><b>增加课时：</b>被推荐人缴费成功后，推荐人获得相应课时的奖励（仅学生推荐）。</li>
        <li><b>按比例：</b>被推荐人缴费成功后，推荐人获得缴费金额的百分比作为佣金。</li>
        <li><b>触发条件：</b>被推荐人通过推荐链接注册并成功缴费后，系统自动计算佣金（每个被推荐人只结算一次）。</li>
    </ul>
</div>
<?php admin_layout_footer(); ?>
