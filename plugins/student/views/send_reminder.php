<?php
/**
 * 发送学员提醒（R3-3 视觉还原 · 旧 pages/student_send_reminder.php:78-157 + css/student_send_reminder.css?v=1）。
 * 功能契约不变：POST student/send-reminder（title/content，CSRF 保留）；
 * 快速填充模板（课时不足/课程到期/全部提醒）由 $expiring/$remaining 在视图侧推导，与旧版同口径。
 *
 * @var array $student @var array $expiring @var float $remaining @var string $error @var string $success @var string $csrfField @var string $backUrl
 */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('发送提醒', $backUrl, '/assets/portal/css/pages/student_send_reminder.css?v=1');

// 旧 student_send_reminder.php:28-38/65-72 同口径推导
$defaultReasons = [];
if ($remaining <= 3 && $remaining > 0) {
    $defaultReasons[] = '您的剩余课时仅剩 ' . (int)$remaining . ' 节，请及时续费。';
}
foreach ($expiring as $c) {
    $defaultReasons[] = '课程【' . (string)$c['name'] . '】将于 ' . substr((string)$c['valid_until'], 0, 10) . ' 到期，请及时续费。';
}
$expireParts = [];
foreach ($expiring as $c) {
    $expireParts[] = '课程【' . (string)$c['name'] . '】将于 ' . substr((string)$c['valid_until'], 0, 10) . ' 到期';
}
$expireText = $expireParts !== [] ? (implode('，', $expireParts) . '，请及时续费。') : '';
$hoursClass = $remaining <= 3 ? 'is-low' : ($remaining <= 10 ? 'is-warn' : '');
?>
<div class="sr-page">
    <div class="page-title-box">
        <div class="page-title-row">
            <div class="page-title">
                <i class="fa-solid fa-bell"></i>发送提醒
            </div>
            <div class="page-title-actions">
                <a href="<?= e(TenantResolver::url('student')) ?>" class="page-title-btn">
                    <i class="fa-solid fa-arrow-left"></i> 返回
                </a>
            </div>
        </div>
    </div>

    <?php if ($error !== ''): ?>
    <div class="sr-alert is-error"><i class="fa-solid fa-circle-exclamation"></i><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($success !== ''): ?>
    <div class="sr-alert is-ok"><i class="fa-solid fa-circle-check"></i><?= e($success) ?></div>
    <?php endif; ?>

    <div class="sr-card">
        <div class="sr-card-title">学生信息</div>
        <div class="sr-student">
            <div class="sr-avatar" aria-hidden="true"><?= e(mb_substr((string)$student['real_name'], 0, 1)) ?></div>
            <div class="sr-meta">
                <div class="sr-name"><?= e((string)$student['real_name']) ?></div>
                <div class="sr-sub"><?= e((string)($student['phone'] ?: '未绑定手机')) ?></div>
            </div>
            <div class="sr-hours <?= $hoursClass ?>">
                <strong><?= (int)$remaining ?></strong>
                <span>剩余课时</span>
            </div>
        </div>
    </div>

    <form method="POST" class="sr-card" action="<?= e(TenantResolver::url('student/send-reminder', ['id' => $student['id']])) ?>">
        <?= $csrfField ?>
        <input type="hidden" name="id" value="<?= (int)$student['id'] ?>">
        <div class="sr-card-title">提醒内容</div>

        <div class="sr-field">
            <label class="sr-label" for="sr_title">提醒标题 *</label>
            <input type="text" class="sr-input" id="sr_title" name="title" value="<?= $expiring !== [] ? '课程到期提醒' : '课程提醒' ?>" required placeholder="请输入提醒标题">
        </div>

        <div class="sr-field">
            <label class="sr-label" for="sr_content">提醒内容 *</label>
            <textarea class="sr-textarea" id="sr_content" name="content" rows="5" required placeholder="请输入提醒内容"><?= e(implode("\n", $defaultReasons) ?: '您好，您当前剩余课时 ' . (int)$remaining . ' 节，请合理安排上课时间。') ?></textarea>
        </div>

        <?php if ($defaultReasons !== []): ?>
        <div class="sr-templates">
            <span class="sr-label">快速填充</span>
            <div class="sr-template-row">
                <button type="button" class="sr-chip" onclick="fillTemplate('hours')">课时不足</button>
                <button type="button" class="sr-chip" onclick="fillTemplate('expire')">课程到期</button>
                <button type="button" class="sr-chip" onclick="fillTemplate('all')">全部提醒</button>
            </div>
        </div>
        <?php endif; ?>

        <div class="sr-footer">
            <a href="<?= e($backUrl) ?>" class="sr-btn-back">返回</a>
            <button type="submit" class="sr-btn-send"><i class="fa-solid fa-paper-plane"></i> 发送提醒</button>
        </div>
    </form>
</div>

<script>
var templates = {
    hours: <?= json_encode('您的剩余课时仅剩 ' . (int)$remaining . ' 节，请及时续费，以免影响正常上课。', JSON_UNESCAPED_UNICODE) ?>,
    expire: <?= json_encode($expireText, JSON_UNESCAPED_UNICODE) ?>,
    all: <?= json_encode(implode("\n", $defaultReasons), JSON_UNESCAPED_UNICODE) ?>
};
function fillTemplate(type) {
    var content = templates[type] || '';
    if (content) {
        document.getElementById('sr_content').value = content;
    }
}
</script>

<?php student_admin_footer(); ?>
