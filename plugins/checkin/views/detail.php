<?php
/**
 * 打卡任务详情/对账（R3-4c 视觉还原 · 旧 pages/checkin_task_detail.php:291-544 白卡片 ctd-* 结构）。
 * 契约不变：?filter= 服务端入参、催打卡 POST /notify-unchecked/{id} + CSRF（DF-008 flash 口径）、
 * 记录详情入口 /student-records/{sid}?task_id=、结束任务 /end/{id}（新框架 GET 端点）。
 * 十字段聚合仍由 CheckinService::reconciliation 提供；视图按旧版只上屏计数/待点评/今日状态。
 *
 * @var array $task @var array $rows @var string|null $statDate @var string $filter
 */
use App\Tenant\TenantResolver;
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* 页级 CSS：旧 css/checkin_task_detail.css 拷贝至 pages/（品牌色 token 化） */
admin_layout_header('打卡任务详情', '教务', '', false, '/assets/portal/css/pages/checkin_task_detail.css?v=pages-1');
$e = 'htmlspecialchars';

$restDates = json_decode((string)($task['rest_dates'] ?? '[]'), true) ?: [];
if (!is_array($restDates)) {
    $restDates = [];
}
$todayDate = date('Y-m-d');
$todayIsRest = (int)$task['status'] === 1
    && $todayDate >= $task['start_date']
    && $todayDate <= $task['end_date']
    && in_array($todayDate, $restDates, true);
$statDateText = $statDate ? date('n月j日', strtotime((string)$statDate)) : '';
$todayPrefix = ($statDate !== null && !$todayIsRest) ? '今日' : '';
$uncheckedPillText = $todayIsRest ? '今日休息日' : '今日未打卡';

$list = array_values($rows);
usort($list, static function ($a, $b) {
    return (int)($b['checkin_count'] ?? 0) - (int)($a['checkin_count'] ?? 0);
});

$checkedInCount = 0;
$notCheckedInCount = 0;
$needReviewCount = 0;
$needReviewStudentCount = 0;
foreach ($list as $s) {
    $hasChecked = $statDate !== null
        ? (int)($s['checked_today'] ?? 0) > 0
        : (int)($s['checkin_count'] ?? 0) > 0;
    if ($hasChecked) {
        $checkedInCount++;
    } else {
        $notCheckedInCount++;
    }
    $unrated = (int)($s['unrated_count'] ?? 0);
    if ($unrated > 0) {
        $needReviewCount += $unrated;
        $needReviewStudentCount++;
    }
}
?>
<div class="ctd-page">
    <div class="page-title-box">
        <div class="page-title-row">
            <div class="page-title">
                <i class="fa-solid fa-clipboard-check"></i>打卡任务详情
            </div>
            <div class="page-title-actions">
                <a href="<?= $e(TenantResolver::url('checkin')) ?>" class="page-title-btn">
                    <i class="fa-solid fa-arrow-left"></i> 返回
                </a>
            </div>
        </div>
    </div>

    <?php admin_layout_flash(\Plugin\course\CourseStudentService::flashGet() /* DF-008：旧 checkin_task_detail 渲染 flash 提示 */); ?>

    <div class="ctd-card">
        <div class="ctd-head">
            <div class="ctd-title"><?= $e($task['title']) ?></div>
            <span class="ctd-badge <?= (int)$task['status'] === 1 ? '' : 'is-off' ?>">
                <?php if ((int)$task['status'] === 1): ?>
                <i class="fa-solid fa-play"></i> 进行中
                <?php else: ?>
                <i class="fa-solid fa-stop"></i> 已结束
                <?php endif; ?>
            </span>
        </div>
        <div class="ctd-dates">
            <i class="fa-solid fa-calendar"></i>
            <?= $e((string)$task['start_date']) ?> ~ <?= $e((string)$task['end_date']) ?>
            <?php if ($statDate !== null): ?>；统计基准日：<?= $e((string)$statDate) ?><?php else: ?>；历史口径<?php endif; ?>
        </div>
        <?php if ($restDates !== []): ?>
        <div class="ctd-dates ctd-rest-dates">
            <i class="fa-solid fa-mug-hot"></i>
            休息日：<?= $e(implode('、', $restDates)) ?>
        </div>
        <?php endif; ?>
        <?php if ($todayIsRest): ?>
        <div class="ctd-rest-banner">
            <i class="fa-solid fa-mug-hot"></i>
            <span>
                今日休息日（<?= $e(date('n月j日', strtotime($todayDate))) ?>），学生无需打卡<?php if ($statDate !== null): ?>；下方统计按 <?= $e($statDateText) ?> 的数据显示<?php endif; ?>
            </span>
        </div>
        <?php endif; ?>
        <div class="ctd-meta">
            <div class="ctd-meta-item">
                <div class="ctd-meta-value"><?= (int)$task['days'] ?></div>
                <div class="ctd-meta-label">打卡天数</div>
            </div>
            <div class="ctd-meta-item">
                <div class="ctd-meta-value"><?= (int)$checkedInCount ?></div>
                <div class="ctd-meta-label"><?= $todayPrefix ?>已打卡</div>
            </div>
            <div class="ctd-meta-item">
                <div class="ctd-meta-value"><?= (int)$notCheckedInCount ?></div>
                <div class="ctd-meta-label"><?= $todayPrefix ?>未打卡</div>
            </div>
        </div>
    </div>

    <div class="ctd-card">
        <div class="ctd-card-title">任务操作</div>
        <div class="ctd-actions">
            <a href="<?= $e(TenantResolver::url('checkin/edit/' . $task['id'])) ?>" class="ctd-btn ctd-btn-primary">
                <i class="fa-solid fa-pen"></i> 编辑任务
            </a>
            <?php if ((int)$task['status'] === 1): ?>
            <a href="<?= $e(TenantResolver::url('checkin/end/' . $task['id'])) ?>" class="ctd-btn ctd-btn-danger" onclick="return confirm('确定要结束此任务吗？')">
                <i class="fa-solid fa-stop"></i> 结束任务
            </a>
            <?php endif; ?>
            <?php if ($notCheckedInCount > 0 && (int)$task['status'] === 1): ?>
            <form method="POST" style="display:inline;" action="<?= $e(TenantResolver::url('checkin/notify-unchecked/' . $task['id'])) ?>" onsubmit="return confirm('确认向基准日未打卡的学生发送提醒？')">
                <?= Csrf::field() ?>
                <button type="submit" class="ctd-btn ctd-btn-warn">
                    <i class="fa-solid fa-bell"></i> 通知未打卡
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($task['description']) || !empty($task['example_video'])): ?>
    <div class="ctd-card">
        <?php if (!empty($task['description'])): ?>
        <div class="ctd-card-title">任务说明</div>
        <div class="ctd-desc"><?= nl2br($e($task['description'])) ?></div>
        <?php endif; ?>
        <?php if (!empty($task['example_video'])): ?>
        <div class="ctd-card-title<?= !empty($task['description']) ? ' ctd-section-gap' : '' ?>">示例视频</div>
        <video class="ctd-video" src="<?= $e($task['example_video']) ?>" controls></video>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="ctd-card">
        <div class="ctd-card-title">
            <span>学生打卡统计</span>
            <span class="ctd-summary">
                <span class="is-ok"><i class="fa-solid fa-check-circle"></i> <?= $todayPrefix ?>已打卡 <?= (int)$checkedInCount ?>人</span>
                <span class="is-warn"><i class="fa-solid fa-clock"></i> <?= $todayPrefix ?>未打卡 <?= (int)$notCheckedInCount ?>人</span>
            </span>
        </div>

        <?php if ($list === []): ?>
        <div class="ctd-empty">
            <i class="fa-solid fa-users-slash"></i>
            <p>暂无学生参与打卡</p>
        </div>
        <?php else: ?>
        <div class="ctd-tools">
            <div class="ctd-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="ctdSearch" placeholder="搜索学生姓名" autocomplete="off">
            </div>
            <div class="ctd-filters">
                <?php foreach (['all' => '全部 ' . count($list), 'checked' => '已打卡 ' . (int)$checkedInCount, 'unchecked' => '未打卡 ' . (int)$notCheckedInCount] as $key => $label): ?>
                <a class="ctd-chip<?= $filter === $key ? ' is-active' : '' ?>" href="<?= $e(TenantResolver::url('checkin/detail/' . $task['id'], ['filter' => $key])) ?>"><?= $e($label) ?></a>
                <?php endforeach; ?>
                <a class="ctd-chip is-danger<?= $filter === 'review' ? ' is-active' : '' ?>" href="<?= $e(TenantResolver::url('checkin/detail/' . $task['id'], ['filter' => 'review'])) ?>" title="未点评打卡记录 <?= (int)$needReviewCount ?> 条，涉及 <?= (int)$needReviewStudentCount ?> 名学生">待点评 <b><?= (int)$needReviewCount ?></b></a>
            </div>
            <label class="ctd-recent">
                <input type="checkbox" id="ctdRecent" checked>
                最近打卡优先
            </label>
        </div>
        <div class="ctd-hint" id="ctdHint"></div>

        <ul class="ctd-list">
            <?php foreach ($list as $s): $sid = (int)($s['student_id'] ?? 0); ?>
            <?php
                $isTodayChecked = $statDate !== null ? ((int)($s['checked_today'] ?? 0) > 0) : ((int)($s['checkin_count'] ?? 0) > 0);
                $needReview = (int)($s['unrated_count'] ?? 0) > 0;
                $lastTs = !empty($s['last_checkin_at']) ? (int)strtotime((string)$s['last_checkin_at']) : 0;
                $todayTime = !empty($s['today_checkin_at']) ? date('H:i', strtotime((string)$s['today_checkin_at'])) : '';
            ?>
            <li class="ctd-item"
                data-name="<?= $e((string)($s['student_name'] ?? ('学员#' . $sid))) ?>"
                data-state="<?= $isTodayChecked ? 'checked' : 'unchecked' ?>"
                data-review="<?= $needReview ? '1' : '0' ?>"
                data-last="<?= $lastTs ?>">
                <div class="ctd-avatar"><?= $e(mb_substr((string)($s['student_name'] ?? ''), 0, 1) ?: '#') ?></div>
                <div class="ctd-info">
                    <div class="ctd-name">
                        <?= $e((string)($s['student_name'] ?? ('学员#' . $sid))) ?>
                        <?php if ($todayTime !== ''): ?>
                        <span class="ctd-time"><i class="fa-regular fa-clock"></i> <?= $e($todayTime) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="ctd-stats">
                        <span class="ctd-count"><i class="fa-solid fa-calendar-check"></i> <?= (int)($s['checkin_count'] ?? 0) ?>/<?= (int)$task['days'] ?></span>
                        <?php if ((int)($s['checkin_count'] ?? 0) > 0): ?>
                            <?php if ($needReview): ?>
                            <span class="ctd-pill is-danger"><i class="fa-solid fa-exclamation-circle"></i> <?= (int)$s['unrated_count'] ?>条待点评</span>
                            <?php endif; ?>
                            <?php if ($statDate !== null && empty($s['checked_today'])): ?>
                            <span class="ctd-pill <?= $todayIsRest ? 'is-rest' : 'is-warn' ?>"><i class="fa-solid fa-clock"></i> <?= $e($uncheckedPillText) ?></span>
                            <?php elseif (!$needReview): ?>
                            <span class="ctd-pill is-ok"><i class="fa-solid fa-check"></i> 已点评</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <a class="ctd-view" href="<?= $e(TenantResolver::url('checkin/student-records/' . $sid, ['task_id' => $task['id']])) ?>">详情</a>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    var list = document.querySelector('.ctd-list');
    if (!list) { return; }
    var items = Array.prototype.slice.call(list.children);
    var search = document.getElementById('ctdSearch');
    var recent = document.getElementById('ctdRecent');
    var hint = document.getElementById('ctdHint');
    var initial = <?= json_encode($filter) ?>;
    var state = { filter: initial || 'all', q: '', recent: !!(recent && recent.checked) };

    function apply() {
        var shown = 0;
        items.forEach(function (el) {
            var name = (el.getAttribute('data-name') || '').toLowerCase();
            var st = el.getAttribute('data-state');
            var rv = el.getAttribute('data-review') === '1';
            var okQ = !state.q || name.indexOf(state.q) !== -1;
            var okF = state.filter === 'all'
                || (state.filter === 'checked' && st === 'checked')
                || (state.filter === 'unchecked' && st === 'unchecked')
                || (state.filter === 'review' && rv);
            var show = okQ && okF;
            el.style.display = show ? '' : 'none';
            if (show) { shown++; }
        });
        if (hint) { hint.textContent = '显示 ' + shown + ' / ' + items.length + ' 人'; }
    }

    function sortList() {
        var arr = items.slice();
        arr.sort(function (a, b) {
            var la = Number(a.getAttribute('data-last') || 0);
            var lb = Number(b.getAttribute('data-last') || 0);
            if (state.recent) { return lb - la; }
            return la - lb;
        });
        arr.forEach(function (el) { list.appendChild(el); });
    }

    if (search) {
        search.addEventListener('input', function () {
            state.q = this.value.trim().toLowerCase();
            apply();
        });
    }

    if (recent) {
        recent.addEventListener('change', function () {
            state.recent = this.checked;
            sortList();
            apply();
        });
    }

    sortList();
    apply();
})();
</script>

<?php admin_layout_footer(); ?>
