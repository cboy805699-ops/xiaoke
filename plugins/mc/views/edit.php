<?php
require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('打卡辅助 · 任务编辑', '教务', \App\Tenant\TenantResolver::url('mc'));
/** @var array $values @var array $errors @var array $students @var array $members @var string $action */
$rest = $values['rest_dates'] ?? [];
$selectedMembers = array_map('intval', array_column($members, 'student_id'));
?>
<div class="mc-page">
    <div class="page-title-box"><div class="page-title"><?= isset($values['id']) && $values['id'] ? '编辑任务' : '新建任务' ?></div></div>
    <?php if ($errors !== []): ?>
        <div class="mc-errors"><?= e(implode('；', $errors)) ?></div>
    <?php endif; ?>
    <div class="mc-card">
        <form method="post" action="<?= e($action) ?>">
            <?= \App\Core\Csrf::field() ?>
            <div class="mc-form-row">
                <label>任务名称</label>
                <input type="text" name="name" required value="<?= e($values['name'] ?? '') ?>">
            </div>
            <div class="mc-form-row">
                <label>开始日期</label>
                <input type="date" name="start_date" required value="<?= e($values['start_date'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="mc-form-row">
                <label>结束日期</label>
                <input type="date" name="end_date" required value="<?= e($values['end_date'] ?? date('Y-m-d', strtotime('+6 days'))) ?>">
            </div>
            <div class="mc-form-row">
                <label>每日分值</label>
                <input type="number" name="day_score" step="1" min="0" value="<?= e(rtrim(rtrim((string)($values['day_score'] ?? 1), '0'), '.')) ?>">
            </div>
            <div class="mc-form-row">
                <label>休息日</label>
                <div class="mc-rest-checks">
                    <?php
                    $start = (string)($values['start_date'] ?? date('Y-m-d'));
                    $end = (string)($values['end_date'] ?? date('Y-m-d', strtotime('+6 days')));
                    if ($start !== '' && $end >= $start) {
                        for ($ts = strtotime($start); $ts <= strtotime($end); $ts += 86400) {
                            $d = date('Y-m-d', $ts);
                            $checked = in_array($d, $rest, true) ? ' checked' : '';
                            echo '<label class="mc-rest-day"><input type="checkbox" name="rest_dates[]" value="' . e($d) . '"' . $checked . '> ' . e($d) . '</label>';
                        }
                    }
                    ?>
                </div>
            </div>
            <div class="mc-form-row">
                <label>备注</label>
                <textarea name="remark" rows="2"><?= e($values['remark'] ?? '') ?></textarea>
            </div>
            <div class="mc-form-row">
                <label>记分后消息提醒学生</label>
                <label class="xk-switch">
                    <input type="checkbox" name="notify_student" value="1" <?= !empty($values['notify_student']) ? 'checked' : '' ?>>
                    <span class="xk-switch-slider"></span>
                </label>
            </div>
            <div class="mc-form-row">
                <label>参与成员</label>
                <div class="mc-member-checks">
                    <?php if ($students === []): ?>
                        <span class="mc-empty-inline">暂无学员</span>
                    <?php endif; ?>
                    <?php foreach ($students as $stu): ?>
                        <label class="mc-member-day"><input type="checkbox" name="member_ids[]" value="<?= (int)$stu['id'] ?>" <?= in_array((int)$stu['id'], $selectedMembers, true) ? 'checked' : '' ?>> <?= e($stu['real_name']) ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="mc-form-actions">
                <button type="submit" class="mc-btn-primary">保存任务</button>
                <a href="<?= e(\App\Tenant\TenantResolver::url('mc')) ?>">返回列表</a>
            </div>
        </form>
    </div>
</div>
<style>
.mc-page{max-width:820px;margin:0 auto;padding:10px 0}
.page-title{font-size:20px;font-weight:700;margin-bottom:12px}
.mc-card{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px}
.mc-errors{background:#fef2f2;color:#b91c1c;padding:10px 14px;border-radius:6px;margin-bottom:12px}
.mc-form-row{display:flex;gap:12px;align-items:flex-start;margin-bottom:12px}
.mc-form-row>label:not(.xk-switch){width:150px;flex:none;padding-top:6px;color:#475569;font-weight:600}
.mc-form-row input[type=text],.mc-form-row input[type=date],.mc-form-row input[type=number],.mc-form-row textarea{flex:1;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;max-width:420px}
.mc-rest-checks,.mc-member-checks{display:flex;flex-wrap:wrap;gap:8px;flex:1}
.mc-rest-day,.mc-member-day{padding:4px 8px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:5px;font-size:13px}
.mc-empty-inline{color:#94a3b8}
.mc-form-actions{display:flex;gap:14px;align-items:center;margin-top:18px}
.mc-btn-primary{padding:9px 18px;background:var(--xk-link-blue);color:#fff;border:none;border-radius:6px;cursor:pointer}
.mc-form-actions a{color:var(--xk-link-blue);text-decoration:none}
/* 手机端（≤480px）：表单行纵向堆叠，label 独占一行，输入控件占满宽度（方案A配套） */
@media (max-width:480px){
  .mc-form-row{flex-wrap:wrap}
  .mc-form-row>label:not(.xk-switch){width:100%;padding-top:0}
  .mc-form-row input[type=text],.mc-form-row input[type=date],.mc-form-row input[type=number],.mc-form-row textarea{max-width:100%;width:100%;box-sizing:border-box}
}
</style>
<?php admin_layout_footer(); ?>
