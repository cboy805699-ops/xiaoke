<?php /** @var array|null $student @var array|null $teacher @var string $error */
use App\Tenant\TenantResolver;
use Plugin\referral\services\ReferralService;

$studentType = (int)($student['commission_type'] ?? ReferralService::TYPE_FIXED);
$teacherType = (int)($teacher['commission_type'] ?? ReferralService::TYPE_FIXED);
?>
<h1>佣金设置</h1>
<?php if ($error !== ''): ?><p style="color:#e74a3b;"><b><?= e($error) ?></b></p><?php endif; ?>

<form method="post" action="<?= e(TenantResolver::url('/referral/settings')) ?>">
    <div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
        <h3 style="margin-top:0;">学生推荐奖励</h3>
        <p>
            <label><input type="radio" name="student_type" value="<?= ReferralService::TYPE_FIXED ?>"<?= $studentType === ReferralService::TYPE_FIXED ? ' checked' : '' ?>> 金额（元）</label>
            <label><input type="radio" name="student_type" value="<?= ReferralService::TYPE_LESSONS ?>"<?= $studentType === ReferralService::TYPE_LESSONS ? ' checked' : '' ?>> 课时（节）</label>
        </p>
        <p>
            <label>奖励金额（元）<br>
                <input type="number" name="student_money_value" step="0.01" value="<?= e((string)($student['commission_value'] ?? 50)) ?>">
            </label>
        </p>
        <p>
            <label>奖励课时（节）<br>
                <input type="number" name="student_lessons_value" value="<?= (int)($student['commission_lessons'] ?? 5) ?>">
            </label>
        </p>
        <p style="color:#888;font-size:13px;">学生成功推荐新生充值后获得的奖励金额 / 课时（二选一，按上方选择的类型生效）。</p>
    </div>

    <div style="border:1px solid #ddd;padding:16px;margin-bottom:16px;">
        <h3 style="margin-top:0;">老师推荐佣金</h3>
        <p>
            <label><input type="radio" name="teacher_type" value="<?= ReferralService::TYPE_FIXED ?>"<?= $teacherType === ReferralService::TYPE_FIXED ? ' checked' : '' ?>> 固定金额（元）</label>
            <label><input type="radio" name="teacher_type" value="<?= ReferralService::TYPE_PERCENT ?>"<?= $teacherType === ReferralService::TYPE_PERCENT ? ' checked' : '' ?>> 按比例（%）</label>
        </p>
        <p>
            <label>佣金值<br>
                <input type="number" name="teacher_value" step="0.01" required value="<?= e((string)($teacher['commission_value'] ?? 100)) ?>">
            </label>
        </p>
        <p style="color:#888;font-size:13px;">老师成功推荐新生充值后获得的佣金（按比例时只取整数元）。</p>
    </div>

    <p><button type="submit">保存设置</button></p>
</form>

<div style="border:1px solid #ddd;padding:16px;">
    <h3 style="margin-top:0;">佣金规则说明</h3>
    <ul>
        <li><b>固定金额：</b>被推荐人缴费成功后，推荐人获得固定金额的佣金。</li>
        <li><b>增加课时：</b>被推荐人缴费成功后，推荐人获得相应课时的奖励（仅学生推荐）。</li>
        <li><b>按比例：</b>被推荐人缴费成功后，推荐人获得缴费金额的百分比作为佣金。</li>
        <li><b>触发条件：</b>被推荐人通过推荐链接注册并成功缴费后，系统自动计算佣金（每个被推荐人只结算一次）。</li>
    </ul>
</div>
