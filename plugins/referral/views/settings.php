<?php
/**
 * 佣金设置（旧 pages/commission_settings.php 逐项复刻 · PARITY-R1 批次 A）。
 * 结构对齐旧版：页头保存按钮 + 推荐佣金规则卡（学生推荐奖励 / 老师推荐佣金，
 * 含当前值回显、类型 radio 显隐 JS、原文 hint 与 placeholder）+ 佣金规则说明卡（4 条原文）。
 * 校验文案与 floor 行为在 ReferralController::settings()，与旧版一致。
 *
 * @var array|null $student @var array|null $teacher @var string $error
 */
use App\Auth\Session;
use App\Tenant\TenantResolver;
use Plugin\referral\services\ReferralService;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';

$studentType = (int)($student['commission_type'] ?? ReferralService::TYPE_FIXED);
$teacherType = (int)($teacher['commission_type'] ?? ReferralService::TYPE_FIXED);
$studentValue = $student['commission_value'] ?? 50;
$studentLessons = $student['commission_lessons'] ?? 5;
$teacherValue = $teacher['commission_value'] ?? 100;

// 保存成功 flash（旧 setFlashMessage('success', '佣金设置已保存')，同 session 键）
$flash = Session::get('flash');
if ($flash !== null) {
    Session::forget('flash');
}

admin_layout_header('佣金设置', '教务', '', false);
?>
<div class="xk-page-head">
  <h1><i class="fa-solid fa-cog"></i>佣金设置</h1>
  <div class="xk-page-actions">
    <button type="submit" form="settingsForm" class="xk-btn xk-btn-success xk-btn-sm"><i class="fa-solid fa-floppy-disk"></i> 保存</button>
  </div>
</div>

<?php admin_layout_flash($flash); ?>
<?php if ($error !== ''): ?><div class="xk-flash error"><?= e($error) ?></div><?php endif; ?>

<form method="post" action="<?= e(TenantResolver::url('/referral/settings')) ?>" id="settingsForm">
    <?= \App\Core\Csrf::field() ?>
  <div class="xk-card">
    <div class="xk-card-head"><strong>推荐佣金规则</strong></div>

    <!-- 学生推荐奖励（旧 commission-item：标题 + 当前值回显 + 类型 radio + 按类型显隐输入框 + hint） -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:6px">
      <strong>学生推荐奖励</strong>
      <span class="xk-tag"><?= $studentType === ReferralService::TYPE_LESSONS ? e((string)$studentLessons) . '课时' : e((string)$studentValue) . '元' ?></span>
    </div>
    <div class="xk-form-row" style="margin-top:10px">
      <label style="display:inline-flex;align-items:center;gap:6px">
        <input type="radio" name="student_type" value="<?= ReferralService::TYPE_FIXED ?>"<?= $studentType === ReferralService::TYPE_FIXED ? ' checked' : '' ?> onchange="toggleStudentFields()">
        <i class="fa-solid fa-coins"></i> 金额
      </label>
      <label style="display:inline-flex;align-items:center;gap:6px">
        <input type="radio" name="student_type" value="<?= ReferralService::TYPE_LESSONS ?>"<?= $studentType === ReferralService::TYPE_LESSONS ? ' checked' : '' ?> onchange="toggleStudentFields()">
        <i class="fa-solid fa-book"></i> 课时
      </label>
    </div>
    <input type="number" class="xk-input" id="student_money_value" name="student_money_value" step="0.01"
           value="<?= e((string)$studentValue) ?>" placeholder="请输入学生推荐奖励金额"
           style="display:<?= $studentType === ReferralService::TYPE_FIXED ? 'block' : 'none' ?>;margin-top:10px">
    <input type="number" class="xk-input" id="student_lessons_value" name="student_lessons_value"
           value="<?= (int)$studentLessons ?>" placeholder="请输入学生推荐奖励课时"
           style="display:<?= $studentType === ReferralService::TYPE_LESSONS ? 'block' : 'none' ?>;margin-top:10px">
    <p class="xk-muted" style="margin-top:8px;font-size:12px">学生成功推荐新生充值后获得的奖励金额/课时</p>

    <!-- 老师推荐佣金 -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:18px">
      <strong>老师推荐佣金</strong>
      <span class="xk-tag"><?= e((string)$teacherValue) ?><?= $teacherType === ReferralService::TYPE_PERCENT ? '%' : '元' ?></span>
    </div>
    <div class="xk-form-row" style="margin-top:10px">
      <label style="display:inline-flex;align-items:center;gap:6px">
        <input type="radio" name="teacher_type" value="<?= ReferralService::TYPE_FIXED ?>"<?= $teacherType === ReferralService::TYPE_FIXED ? ' checked' : '' ?>>
        <i class="fa-solid fa-coins"></i> 金额
      </label>
      <label style="display:inline-flex;align-items:center;gap:6px">
        <input type="radio" name="teacher_type" value="<?= ReferralService::TYPE_PERCENT ?>"<?= $teacherType === ReferralService::TYPE_PERCENT ? ' checked' : '' ?>>
        <i class="fa-solid fa-percent"></i> 比例
      </label>
    </div>
    <input type="number" class="xk-input" name="teacher_value" step="0.01" required
           value="<?= e((string)$teacherValue) ?>" placeholder="请输入老师推荐佣金值" style="margin-top:10px">
    <p class="xk-muted" style="margin-top:8px;font-size:12px">老师成功推荐新生充值后获得的佣金（按比例时只取整数元）</p>
  </div>
</form>

<div class="xk-card" style="margin-top:14px">
  <div class="xk-card-head"><strong>佣金规则说明</strong></div>
  <div class="xk-list-sub" style="display:grid;gap:10px;line-height:1.7;font-size:13px;color:var(--xk-text)">
    <span><i class="fa-solid fa-coins" style="color:var(--xk-primary)"></i> <b>固定金额：</b>被推荐人缴费成功后，推荐人获得固定金额的佣金。</span>
    <span><i class="fa-solid fa-book" style="color:var(--xk-info)"></i> <b>增加课时：</b>被推荐人缴费成功后，推荐人获得相应课时的奖励（仅学生推荐）。</span>
    <span><i class="fa-solid fa-percent" style="color:var(--xk-warning)"></i> <b>按比例：</b>被推荐人缴费成功后，推荐人获得缴费金额的百分比作为佣金。</span>
    <span><i class="fa-solid fa-bell" style="color:var(--xk-danger)"></i> <b>触发条件：</b>被推荐人通过推荐链接注册并成功缴费后，系统自动计算佣金（每个被推荐人只结算一次）。</span>
  </div>
</div>

<div class="xk-form-row" style="margin-top:14px">
  <button class="xk-btn xk-btn-success" type="submit" form="settingsForm">保存设置</button>
  <a class="xk-btn xk-btn-ghost" href="<?= e(TenantResolver::url('/referral/withdraw-review')) ?>">提现审核</a>
</div>

<script>
function toggleStudentFields() {
  var type = document.querySelector('input[name="student_type"]:checked').value;
  document.getElementById('student_money_value').style.display = type == '<?= ReferralService::TYPE_FIXED ?>' ? 'block' : 'none';
  document.getElementById('student_lessons_value').style.display = type == '<?= ReferralService::TYPE_LESSONS ?>' ? 'block' : 'none';
}
</script>
<?php admin_layout_footer(); ?>
