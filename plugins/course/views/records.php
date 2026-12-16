<?php
/**
 * 消课记录（R3-4k 视觉还原 · 旧 pages/course_record.php:496-1126 msg-bar + cr-stats + 日历 + 日卡 + 弹层结构）。
 * 功能契约不变：筛选走 GET 新链接（filterUrl）、当日明细 ajax_day_detail GET、
 * 撤销 ajax_undo_deduct POST+CSRF、导出 export=1 GET，与 CourseRecordController 逐字段等价。
 * 差异备案：旧 renderPagination 依赖旧控制器分页口径，新控制器按月汇总不分页，故不渲染。
 *
 * @var string $pageTitle
 * @var bool $isStudent
 * @var bool $canEdit
 * @var bool $isAdmin
 */
use App\Core\Csrf;
use App\Tenant\TenantResolver;
use Plugin\course\CourseRecordService as R;

require_once __DIR__ . '/../../student/views/_layout.php';

/** 旧 formatCrDayLabel：Y.n.j */
$crDay = static function ($day): string {
    $ts = strtotime((string)$day);
    return $ts ? date('Y.n.j', $ts) : (string)$day;
};

// 构造带筛选参数的列表 URL（旧 buildFilterUrl）；stat_unit 随链保持达成率周期
$filterUrl = static function (array $extra = []) use ($teacherId, $startDate, $endDate, $studentSearch, $filterStudentId, $statUnit, $listUrl): string {
    $params = array_filter([
        'teacher_id' => $teacherId > 0 ? $teacherId : 0,
        'start_date' => $startDate,
        'end_date' => $endDate,
        'student_search' => $studentSearch,
        'student_id' => $filterStudentId > 0 ? $filterStudentId : 0,
        'stat_unit' => $statUnit,
    ], static fn($v) => $v !== 0 && $v !== '');
    return $listUrl . (str_contains($listUrl, '?') ? '&' : '?') . http_build_query(array_merge($params, $extra));
};

$e = 'htmlspecialchars';
$canAddRecord = !$isStudent;
$canEditRecords = !$isStudent;
$today = date('Y-m-d');

/* 页级 CSS：旧 css/list-pages.css（msg-bar + cr-* 段）拷贝至 pages/（品牌色 token 化）；自带 cr-* 页头，关内置页头 */
admin_layout_header($pageTitle, '教务', '', false, '/assets/portal/css/pages/list_pages.css?v=pages-1');
admin_layout_flash($flash);
?>
<style>
/* 上课达成率面板（2026-12-16）：与 cr-stats 卡形态一致 */
.cr-rate-card { background: var(--xk-surface); border-radius: 12px; padding: 14px 16px 16px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; margin: 0 0 12px; }
.cr-rate-hd { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.cr-rate-title { font-size: 15px; font-weight: 700; color: var(--xk-text); }
.cr-rate-title i { color: var(--xk-primary-hover); margin-right: 6px; }
.cr-rate-units { display: inline-flex; background: #f2f4f8; border-radius: 999px; padding: 3px; gap: 2px; }
.cr-rate-unit { display: inline-block; padding: 4px 14px; border-radius: 999px; font-size: 12px; font-weight: 600; color: #64748b; text-decoration: none; }
.cr-rate-unit:hover { color: var(--xk-primary-hover); text-decoration: none; }
.cr-rate-unit.is-on { background: var(--xk-primary); color: #fff; box-shadow: 0 1px 4px rgba(78,115,223,.35); }
.cr-rate-sum { display: flex; gap: 18px; flex-wrap: wrap; margin: 10px 0 12px; font-size: 12px; color: #64748b; }
.cr-rate-range { margin: -4px 0 10px; font-size: 12px; color: #94a3b8; }
/* 头部概览：节数/金额/学生三卡 + 课程明细按钮（4 项）网格；窄屏 2 列 */
.cr-stats.is-four { grid-template-columns: repeat(4, minmax(0, 1fr)); }
@media (max-width: 480px) { .cr-stats.is-four { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.cr-rate-sum strong { font-size: 16px; color: var(--xk-text); margin-left: 2px; }
.cr-rate-sum .cr-rate-pct { color: var(--xk-success); }
.cr-rate-chart-wrap { position: relative; width: 100%; max-width: 900px; margin: 0 auto; }
.cr-canvas { width: 100%; height: 300px; }
.cr-rate-tools { display: flex; align-items: center; justify-content: flex-end; gap: 12px; flex-wrap: wrap; margin: 0 0 10px; }
.cr-rate-tip { margin-right: auto; font-size: 12px; color: #94a3b8; }
.cr-type-tabs { display: inline-flex; background: #f2f4f8; border-radius: 999px; padding: 3px; gap: 2px; }
.cr-type-tab { border: none; background: transparent; padding: 4px 13px; border-radius: 999px; font-size: 12px; font-weight: 600; color: #64748b; cursor: pointer; }
.cr-type-tab.is-on { background: var(--xk-primary); color: #fff; box-shadow: 0 1px 4px rgba(78,115,223,.35); }
.xkc-switcher { display: inline-flex; background: #f2f4f8; border-radius: 999px; padding: 3px; gap: 2px; }
.xkc-sw { display: inline-flex; align-items: center; gap: 5px; border: none; background: transparent; padding: 4px 11px; border-radius: 999px; font-size: 12px; font-weight: 600; color: #64748b; cursor: pointer; }
.xkc-sw-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.xkc-sw.is-on { background: #fff; color: var(--xk-text); box-shadow: 0 1px 4px rgba(0,0,0,.12); }
.cr-rate-card.is-dark { background: linear-gradient(160deg,#171e2e 0%,#101624 100%); border-color: #232c42; }
.cr-rate-card.is-dark .cr-rate-title,
.cr-rate-card.is-dark .cr-rate-sum strong { color: #e8edf7; }
.cr-rate-card.is-dark .cr-rate-sum { color: #8b97ad; }
/* 消课排行卡（2026-12-16）：独立 class，避免达成率图 is-dark 切换误抓 */
.cr-rank-card { background: var(--xk-surface); border-radius: 12px; padding: 14px 16px 16px; box-shadow: var(--xk-shadow); border: 1px solid #eef0f3; margin: 0 0 12px; }
.cr-rank-card .xk-table { margin: 10px 0 0; }
.cr-rank-card .xk-table td { vertical-align: middle; }
@media (max-width: 480px) { .cr-rank-card { padding: 12px 10px 14px; } }
.cr-rate-empty { text-align: center; color: #94a3b8; font-size: 13px; padding: 26px 0 18px; }
@media (max-width: 480px) { .cr-rate-chart-wrap .cr-canvas { height: 240px; } .cr-rate-sum { gap: 12px; } }
</style>

<div class="lp">
    <div class="lp-bar msg-bar">
        <div class="msg-bar-bg" aria-hidden="true"></div>
        <div class="msg-bar-inner">
            <div class="msg-bar-left">
                <h1 class="lp-title"><i class="fa-solid fa-chart-bar"></i><?= $e($pageTitle) ?></h1>
            </div>
            <div class="lp-tools">
                <?php if (!$isStudent): ?>
                <button type="button" class="lp-icon-btn<?= $hasFilter ? ' is-on' : '' ?>" id="crFilterOpen" title="筛选" aria-label="筛选">
                    <i class="fa-solid fa-filter"></i>
                </button>
                <?php endif; ?>
                <a class="lp-icon-btn" href="<?= $e($filterUrl(['export' => '1'])) ?>" title="导出">
                    <i class="fa-solid fa-download"></i>
                </a>
                <?php if ($canAddRecord): ?>
                <a class="lp-icon-btn is-primary" href="<?= $e($addUrl) ?>" title="销课录入">
                    <i class="fa-solid fa-plus"></i>
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php
    /* 头部概览三卡（2026-12-16 校长裁定）：节数/金额/学生数，替代节数/次数；标题旁重复小字已删。
       学生端只放节数/金额两卡；管理端带课程明细按钮或提成卡时 4 项走 is-four。 */
    $hasDetailBtn = !$isStudent && $courseStats !== [];
    $hasCommission = ($role === 2 || ($isAdmin && $teacherId > 0)) && $totalCommission > 0;
    $crStatsCls = $isStudent ? 'is-two' : (($hasDetailBtn || $hasCommission) ? 'is-four' : 'is-three');
    ?>
    <div class="cr-stats <?= $crStatsCls ?>">
        <div class="cr-stat">
            <div class="cr-stat-n"><?= e((string)R::hours((float)$totalStats['total_hours'])) ?></div>
            <div class="cr-stat-l">消课节数</div>
        </div>
        <div class="cr-stat is-money">
            <div class="cr-stat-n">¥<?= number_format((float)($totalStats['total_cost_amount'] ?? 0), 0, '.', '') ?></div>
            <div class="cr-stat-l">消课金额</div>
        </div>
        <?php if (!$isStudent): ?>
        <div class="cr-stat">
            <div class="cr-stat-n"><?= (int)($totalStats['total_students'] ?? 0) ?></div>
            <div class="cr-stat-l">消课学生</div>
        </div>
        <?php endif; ?>
        <?php if (!$isStudent && $courseStats !== []): ?>
        <button type="button" class="cr-stat is-btn" id="crStatsToggle" aria-expanded="false">
            <div class="cr-stat-n"><?= count($courseStats) ?></div>
            <div class="cr-stat-l">课程明细 <i class="fa-solid fa-chevron-down"></i></div>
        </button>
        <?php elseif (($role === 2 || ($isAdmin && $teacherId > 0)) && $totalCommission > 0): ?>
        <div class="cr-stat is-money">
            <div class="cr-stat-n">¥<?= number_format($totalCommission, 0) ?></div>
            <div class="cr-stat-l">提成合计</div>
        </div>
        <?php else: ?>
        <div class="cr-stat">
            <div class="cr-stat-n"><?= (int)$total ?></div>
            <div class="cr-stat-l">上课天数</div>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!$isStudent && $courseStats !== []): ?>
    <div class="cr-course-panel" id="crCoursePanel" hidden>
        <div class="cr-course-hd">按课程汇总（跟随当前筛选）</div>
        <div class="cr-course-list">
            <?php foreach ($courseStats as $cs): ?>
            <div class="cr-course-row">
                <div class="cr-course-name"><?= $e($cs['course_name'] ?: '未命名课程') ?></div>
                <div class="cr-course-meta">
                    <span><?= e((string)(float)$cs['total_hours']) ?> 节</span>
                    <?php if ($role === 2 || $teacherId > 0): ?>
                    <span>¥<?= e(number_format((float)$cs['commission_per_lesson'], 0)) ?>/节</span>
                    <span class="is-money">¥<?= number_format((float)$cs['total_hours'] * (float)$cs['commission_per_lesson'], 0) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($hasFilter && !$isStudent): ?>
    <div class="cr-chips">
        <?php if ($teacherId > 0): ?>
        <a class="cr-chip" href="<?= $e($filterUrl(['teacher_id' => 0])) ?>">
            老师：<?= $e($teacherNameMap[$teacherId] ?? ('#' . $teacherId)) ?> <i class="fa-solid fa-xmark"></i>
        </a>
        <?php endif; ?>
        <?php if ($filterStudentId > 0): ?>
        <a class="cr-chip" href="<?= $e($filterUrl(['student_id' => 0])) ?>">
            学生：<?= $e($filterStudentName) ?> <i class="fa-solid fa-xmark"></i>
        </a>
        <?php endif; ?>
        <?php if ($studentSearch !== ''): ?>
        <a class="cr-chip" href="<?= $e($filterUrl(['student_search' => ''])) ?>">
            搜索：<?= $e($studentSearch) ?> <i class="fa-solid fa-xmark"></i>
        </a>
        <?php endif; ?>
        <?php if ($startDate !== '' || $endDate !== ''): ?>
        <a class="cr-chip" href="<?= $e($filterUrl(['start_date' => '', 'end_date' => ''])) ?>">
            <?= $e(($startDate ?: '…') . ' ~ ' . ($endDate ?: '…')) ?> <i class="fa-solid fa-xmark"></i>
        </a>
        <?php endif; ?>
        <a class="cr-chip is-clear" href="<?= $e($listUrl) ?>">清除全部</a>
    </div>
    <?php endif; ?>

    <?php /* 消课排行（2026-12-16 运营报表 P1-4）：课程/老师双维度 Top10，跟随当前筛选 */ ?>
    <div class="cr-rank-card" id="crRankCard">
        <div class="cr-rate-hd">
            <div class="cr-rate-title"><i class="fa-solid fa-trophy" style="color:#f59e0b;"></i>消课排行（当前筛选 Top10）</div>
            <div class="cr-rate-units" id="crRankTabs">
                <button type="button" class="cr-rate-unit is-on" data-rank="course">按课程</button>
                <button type="button" class="cr-rate-unit" data-rank="teacher">按老师</button>
            </div>
        </div>
        <?php
        $rankMaxCourse = 0.0;
        foreach ($rankCourses as $r) { $rankMaxCourse = max($rankMaxCourse, (float)$r['lessons']); }
        $rankMaxTeacher = 0.0;
        foreach ($rankTeachers as $r) { $rankMaxTeacher = max($rankMaxTeacher, (float)$r['lessons']); }
        $rankMoney = static fn($v): string => '¥' . number_format((float)$v, 0, '.', '');
        $rankRow = static function (array $rows, float $max, bool $showTeacherCol) use ($e, $rankMoney): string {
            if ($rows === []) {
                return '<div class="cr-rate-empty">当前筛选下暂无消课数据</div>';
            }
            $html = '<table class="xk-table"><thead><tr><th style="width:34px">#</th><th>' . ($showTeacherCol ? '老师' : '课程') . '</th><th class="num">节数</th><th class="num">金额</th><th class="num">笔数</th><th style="width:26%">占比</th></tr></thead><tbody>';
            $i = 0;
            foreach ($rows as $r) {
                $i++;
                $pct = $max > 0 ? round((float)$r['lessons'] / $max * 100, 1) : 0;
                $medal = $i <= 3 ? '<i class="fa-solid fa-medal" style="color:' . ['#f59e0b', '#94a3b8', '#d97706'][$i - 1] . '"></i>' : (string)$i;
                $html .= '<tr><td>' . $medal . '</td>'
                    . '<td style="font-weight:600;color:var(--xk-text);max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' . $e((string)$r['name']) . '</td>'
                    . '<td class="num">' . $e((string)R::hours((float)$r['lessons'])) . '</td>'
                    . '<td class="num">' . $e($rankMoney($r['amount'])) . '</td>'
                    . '<td class="num">' . (int)$r['cnt'] . '</td>'
                    . '<td><div style="background:#eef2f7;border-radius:6px;height:12px;overflow:hidden"><div style="height:12px;border-radius:6px;width:' . $pct . '%;background:linear-gradient(90deg,var(--xk-primary-hover),var(--xk-primary))"></div></div></td></tr>';
            }
            return $html . '</tbody></table>';
        };
        ?>
        <div class="cr-rate-sum" style="margin:8px 0 10px">
            <span>合计 <strong><?= e((string)R::hours($rankSummary['lessons'])) ?></strong> 节</span>
            <span>金额 <strong><?= $e($rankMoney($rankSummary['amount'])) ?></strong></span>
            <span>月均课耗 <strong><?= e((string)$rankSummary['monthly_avg']) ?></strong> 节/月（近 <?= (int)$rankSummary['months'] ?> 个月）</span>
        </div>
        <div id="crRankCourse"><?= $rankRow($rankCourses, $rankMaxCourse, false) ?></div>
        <div id="crRankTeacher" style="display:none"><?= $rankRow($rankTeachers, $rankMaxTeacher, true) ?></div>
    </div>

    <?php /* 上课达成率（2026-12-16：按报课排期口径，周/月/年切换，跟随当前老师/学生筛选） */ ?>
    <div class="cr-rate-card">
        <div class="cr-rate-hd">
            <div class="cr-rate-title"><i class="fa-solid fa-gauge-high"></i>上课达成率</div>
            <div class="cr-rate-units">
                <a class="cr-rate-unit<?= $statUnit === 'week' ? ' is-on' : '' ?>" href="<?= $e($filterUrl(['stat_unit' => 'week'])) ?>">周</a>
                <a class="cr-rate-unit<?= $statUnit === 'month' ? ' is-on' : '' ?>" href="<?= $e($filterUrl(['stat_unit' => 'month'])) ?>">月</a>
                <a class="cr-rate-unit<?= $statUnit === 'year' ? ' is-on' : '' ?>" href="<?= $e($filterUrl(['stat_unit' => 'year'])) ?>">年</a>
            </div>
        </div>
        <?php if ($startDate !== '' || $endDate !== ''): ?>
        <div class="cr-rate-range">已按筛选时间段显示：<?= $e($startDate !== '' ? $startDate : '最早') ?> ~ <?= $e($endDate !== '' ? $endDate : '今天') ?></div>
        <?php endif; ?>
        <?php $attAllZero = (float)$attendance['totals']['planned'] <= 0 && (float)$attendance['totals']['actual'] <= 0; ?>
        <div class="cr-rate-sum">
            <span>应上 <strong><?= e((string)R::hours((float)$attendance['totals']['planned'])) ?></strong> 节</span>
            <span>实际上 <strong><?= e((string)R::hours((float)$attendance['totals']['actual'])) ?></strong> 节</span>
            <span>平均达成率 <strong class="cr-rate-pct"><?= (float)$attendance['totals']['planned'] > 0 ? e((string)round((float)$attendance['totals']['actual'] / (float)$attendance['totals']['planned'] * 100, 1)) . '%' : '—' ?></strong></span>
        </div>
        <?php if ($attAllZero): ?>
        <div class="cr-rate-empty">当前筛选下暂无排课与消课数据</div>
        <?php else: ?>
        <div class="cr-rate-tools">
            <span class="cr-rate-tip">点击上方图例名称显示 / 隐藏对应数据</span>
            <div class="cr-type-tabs" id="crRateTypeTabs">
                <button type="button" class="cr-type-tab is-on" data-type="barline">柱线</button>
                <button type="button" class="cr-type-tab" data-type="area">面积</button>
                <button type="button" class="cr-type-tab" data-type="progress">达成条</button>
            </div>
            <div id="crStyleSwitcher"></div>
        </div>
        <div class="cr-rate-chart-wrap"><div id="crRateChart" class="cr-canvas"></div></div>
        <?php endif; ?>
    </div>

    <div class="cr-cal" id="crCalendar">
        <div class="cr-cal-hd">
            <a class="cr-cal-nav" href="<?= $e($filterUrl(['month' => $calPrevMonth])) ?>" title="上一月" aria-label="上一月">
                <i class="fa-solid fa-chevron-left"></i>
            </a>
            <button type="button" class="cr-cal-title" id="crCalTitleBtn" aria-haspopup="dialog" aria-expanded="false" title="选择年月">
                <span id="crCalTitleText"><?= $e($calMonthLabel) ?></span>
                <i class="fa-solid fa-caret-down" aria-hidden="true"></i>
            </button>
            <a class="cr-cal-nav" href="<?= $e($filterUrl(['month' => $calNextMonth])) ?>" title="下一月" aria-label="下一月">
                <i class="fa-solid fa-chevron-right"></i>
            </a>
        </div>
        <div class="cr-cal-week">
            <span>日</span><span>一</span><span>二</span><span>三</span><span>四</span><span>五</span><span>六</span>
        </div>
        <div class="cr-cal-grid">
            <?php foreach ($calCells as $cell): ?>
                <?php if ($cell === null): ?>
                <span class="cr-cal-cell is-empty"></span>
                <?php elseif ($cell['has']): ?>
                <a class="cr-cal-cell has-record<?= $cell['selected'] ? ' is-selected' : '' ?><?= $cell['today'] ? ' is-today' : '' ?>"
                   href="<?= $e($filterUrl(['month' => $calMonth, 'day' => $cell['date']])) ?>"
                   title="<?= $e($crDay($cell['date']) . ' · ' . R::hours((float)$cell['hours']) . '节') ?>">
                    <span class="cr-cal-num"><?= (int)$cell['day'] ?></span>
                    <span class="cr-cal-dot" aria-hidden="true"></span>
                </a>
                <?php elseif ($cell['date'] <= $today && !$isStudent): ?>
                <?php // 无记录但可回看/补录的日期（不晚于今天），也可点选 ?>
                <a class="cr-cal-cell is-blank<?= $cell['selected'] ? ' is-selected' : '' ?><?= $cell['today'] ? ' is-today' : '' ?>"
                   href="<?= $e($filterUrl(['month' => $calMonth, 'day' => $cell['date']])) ?>"
                   title="<?= $e($crDay($cell['date']) . ' · 无消课记录') ?>">
                    <span class="cr-cal-num"><?= (int)$cell['day'] ?></span>
                </a>
                <?php else: ?>
                <span class="cr-cal-cell<?= $cell['today'] ? ' is-today' : '' ?>">
                    <span class="cr-cal-num"><?= (int)$cell['day'] ?></span>
                </span>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <div class="cr-cal-legend">
            <span class="cr-cal-legend-item"><i class="cr-cal-dot"></i>有消课记录</span>
            <?php if ($selectedDay !== ''): ?>
            <span class="cr-cal-legend-sel">已选 <?= $e($crDay($selectedDay)) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="cr-day-list-hd">
        <?php if ($selectedDay !== ''): ?>
        <h2><?= $e($crDay($selectedDay)) ?> 消课汇总</h2>
        <?php // 仅过去日期才「补录」；当天正常消课走消课录入页，无需补录按钮 ?>
        <?php if ($isAdmin && $selectedDay < $today): ?>
        <a class="cr-empty-btn" style="float:right;" href="<?= $e($addUrl . (str_contains($addUrl, '?') ? '&' : '?') . 'course_id=0') ?>"><i class="fa-solid fa-plus"></i> 补录该日</a>
        <?php endif; ?>
        <?php else: ?>
        <h2>消课汇总</h2>
        <?php endif; ?>
    </div>

    <?php if ($selectedDay === ''): ?>
    <div class="lp-empty">
        <i class="fa-solid fa-calendar-days"></i>
        <p><?= $markedDays === [] ? ($hasFilter ? '本月当前筛选下暂无消课' : '本月暂无消课记录') : '请点击日历中有标记的日期查看' ?></p>
        <?php if ($canAddRecord && $markedDays === []): ?>
        <a class="cr-empty-btn" href="<?= $e($addUrl) ?>"><i class="fa-solid fa-plus"></i> 去销课</a>
        <?php endif; ?>
    </div>
    <?php elseif ($dayGroups === []): ?>
    <div class="lp-empty">
        <i class="fa-solid fa-clipboard-list"></i>
        <p>当天暂无消课记录</p>
    </div>
    <?php else: ?>
    <div class="lp-stack">
        <?php foreach ($dayGroups as $g):
            $day = (string)$g['day'];
            $tid = (int)($g['teacher_id'] ?? 0);
            $tname = trim((string)($g['teacher_name'] ?? ''));
            $opRole = (int)($g['operator_role'] ?? 0);
            if ($opRole === 3) {
                $opLabel = '管理';
                $opKind = 'admin';
            } elseif ($opRole === 2) {
                $opLabel = '老师';
                $opKind = 'teacher';
            } else {
                $opLabel = '';
                $opKind = 'other';
            }
            $hours = (float)$g['total_hours'];
        ?>
        <article class="lp-card cr-day-card">
            <div class="cr-day-top">
                <div class="cr-day-main">
                    <div class="cr-day-date"><?= $e($crDay($day)) ?></div>
                    <?php if (($tname !== '' || $opLabel !== '') && !$isStudent): ?>
                    <div class="cr-day-teacher">
                        <i class="fa-solid fa-chalkboard-user"></i>
                        <?php if ($tname !== ''): ?><span class="cr-day-teacher-name"><?= $e($tname) ?></span><?php endif; ?>
                        <?php if ($opLabel !== ''): ?>
                        <span class="cr-op-tag is-<?= $e($opKind) ?>"><?= $e($opLabel) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="cr-day-actions">
                    <?php if ($canEditRecords): ?>
                    <button type="button"
                        class="cr-day-edit-btn"
                        data-day="<?= $e($day) ?>"
                        data-teacher-id="<?= $tid ?>"
                        data-title="<?= $e($crDay($day) . ($tname !== '' ? ' · ' . $tname : '') . ' · 编辑') ?>">
                        编辑
                    </button>
                    <?php endif; ?>
                    <button type="button"
                        class="cr-day-detail-btn"
                        data-day="<?= $e($day) ?>"
                        data-teacher-id="<?= $tid ?>"
                        data-title="<?= $e($crDay($day) . ($tname !== '' ? ' · ' . $tname : '')) ?>">
                        详情
                    </button>
                </div>
            </div>
            <div class="cr-day-stats">
                <span>上课消课 <strong><?= e(R::hours($hours)) ?></strong> 节</span>
                <span>学生 <strong><?= (int)$g['student_count'] ?></strong> 人</span>
                <span>记录 <strong><?= (int)$g['record_count'] ?></strong> 次</span>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div class="cr-detail-modal" id="crDetailModal" aria-hidden="true">
    <div class="cr-detail-mask" id="crDetailMask"></div>
    <div class="cr-detail-panel" role="dialog" aria-modal="true" aria-labelledby="crDetailTitle">
        <?= Csrf::field() /* 撤销消课 POST 的 _csrf 载体（旧 csrfToken 同源），p11c 回归锚点 */ ?>
        <div class="cr-detail-hd">
            <h3 id="crDetailTitle">消课详情</h3>
            <button type="button" class="cr-detail-close" id="crDetailClose" aria-label="关闭"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="cr-detail-summary" id="crDetailSummary"></div>
        <div class="cr-detail-body" id="crDetailBody">
            <div class="cr-detail-loading">加载中…</div>
        </div>
    </div>
</div>

<div class="cr-sheet" id="crMonthSheet" aria-hidden="true">
    <div class="cr-sheet-mask" id="crMonthMask"></div>
    <div class="cr-sheet-panel cr-month-panel" role="dialog" aria-modal="true" aria-labelledby="crMonthTitle">
        <div class="cr-sheet-hd">
            <h3 id="crMonthTitle">选择年月</h3>
            <button type="button" class="cr-sheet-close" id="crMonthClose" aria-label="关闭"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="cr-month-picker">
            <div class="cr-year-hd">
                <button type="button" class="cr-cal-nav" id="crYearPrev" aria-label="上一年"><i class="fa-solid fa-chevron-left"></i></button>
                <div class="cr-year-label" id="crYearLabel"></div>
                <button type="button" class="cr-cal-nav" id="crYearNext" aria-label="下一年"><i class="fa-solid fa-chevron-right"></i></button>
            </div>
            <div class="cr-month-grid" id="crMonthGrid"></div>
            <div class="cr-cal-legend cr-month-legend">
                <span class="cr-cal-legend-item"><i class="cr-cal-dot"></i>该月有消课记录</span>
            </div>
        </div>
    </div>
</div>

<?php if (!$isStudent): ?>
<div class="cr-sheet" id="crFilterSheet" aria-hidden="true">
    <div class="cr-sheet-mask" id="crFilterMask"></div>
    <div class="cr-sheet-panel" role="dialog" aria-modal="true" aria-labelledby="crFilterTitle">
        <div class="cr-sheet-hd">
            <h3 id="crFilterTitle">筛选条件</h3>
            <button type="button" class="cr-sheet-close" id="crFilterClose" aria-label="关闭"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="GET" class="cr-sheet-form" action="<?= $e(TenantResolver::formAction()) ?>">
            <?= TenantResolver::formFields('course/records') ?>
            <input type="hidden" name="month" value="<?= $e($calMonth) ?>">
            <?php if ($selectedDay !== ''): ?>
            <input type="hidden" name="day" value="<?= $e($selectedDay) ?>">
            <?php endif; ?>

            <?php if ($isAdmin): ?>
            <div class="ce-field">
                <label class="ce-label">授课老师</label>
                <select class="ce-select" name="teacher_id">
                    <option value="0">全部老师</option>
                    <?php foreach ($teachers as $t): ?>
                    <option value="<?= (int)$t['id'] ?>" <?= $teacherId === (int)$t['id'] ? 'selected' : '' ?>>
                        <?= $e($t['real_name']) ?>（<?= (int)$t['student_count'] ?>人）
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="ce-field">
                <label class="ce-label">学生姓名 / 手机号</label>
                <input type="text" class="ce-input" name="student_search" value="<?= $e($studentSearch) ?>" placeholder="输入后筛选" autocomplete="off">
            </div>

            <div class="ce-row">
                <div class="ce-field">
                    <label class="ce-label">开始日期</label>
                    <input type="date" class="ce-input" name="start_date" value="<?= $e($startDate) ?>">
                </div>
                <div class="ce-field">
                    <label class="ce-label">结束日期</label>
                    <input type="date" class="ce-input" name="end_date" value="<?= $e($endDate) ?>">
                </div>
            </div>

            <div class="cr-sheet-actions">
                <a class="ce-btn-ghost" href="<?= $e($listUrl) ?>">重置</a>
                <button type="submit" class="ce-btn-save">应用筛选</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    var monthSheet = document.getElementById('crMonthSheet');
    var titleBtn = document.getElementById('crCalTitleBtn');
    var monthClose = document.getElementById('crMonthClose');
    var monthMask = document.getElementById('crMonthMask');
    var yearPrev = document.getElementById('crYearPrev');
    var yearNext = document.getElementById('crYearNext');
    var yearLabel = document.getElementById('crYearLabel');
    var monthGrid = document.getElementById('crMonthGrid');
    var monthBaseUrl = <?= json_encode($filterUrl(), JSON_UNESCAPED_UNICODE) ?>;
    var pickYear = <?= (int)substr($calMonth, 0, 4) ?>;
    var currentYm = <?= json_encode($calMonth, JSON_UNESCAPED_UNICODE) ?>;
    var markedMonths = <?= json_encode($markedMonths, JSON_UNESCAPED_UNICODE) ?> || {};
    var markedYearList = <?= json_encode($markedYearList, JSON_UNESCAPED_UNICODE) ?> || [];
    var nowYear = <?= (int)date('Y') ?>;
    var minYear = Math.min(pickYear - 8, nowYear - 8);
    var maxYear = Math.max(pickYear + 1, nowYear + 1);
    if (markedYearList.length) {
        minYear = Math.min(minYear, Math.min.apply(null, markedYearList));
        maxYear = Math.max(maxYear, Math.max.apply(null, markedYearList));
    }

    function openMonthSheet() {
        if (!monthSheet) return;
        pickYear = parseInt(String(currentYm).slice(0, 4), 10) || pickYear;
        renderMonthGrid();
        monthSheet.classList.add('is-open');
        monthSheet.setAttribute('aria-hidden', 'false');
        if (titleBtn) titleBtn.setAttribute('aria-expanded', 'true');
    }
    function closeMonthSheet() {
        if (!monthSheet) return;
        monthSheet.classList.remove('is-open');
        monthSheet.setAttribute('aria-hidden', 'true');
        if (titleBtn) titleBtn.setAttribute('aria-expanded', 'false');
    }
    function yearHasRecords(y) {
        for (var m = 1; m <= 12; m++) {
            var ym = y + '-' + (m < 10 ? '0' : '') + m;
            if (markedMonths[ym]) return true;
        }
        return false;
    }
    function renderMonthGrid() {
        if (yearLabel) {
            yearLabel.innerHTML = pickYear + '年'
                + (yearHasRecords(pickYear) ? '<i class="cr-cal-dot cr-year-dot" aria-hidden="true"></i>' : '');
        }
        if (!monthGrid) return;
        var html = '';
        for (var m = 1; m <= 12; m++) {
            var ym = pickYear + '-' + (m < 10 ? '0' : '') + m;
            var info = markedMonths[ym];
            var cls = 'cr-month-item';
            if (ym === currentYm) cls += ' is-current';
            if (info) cls += ' has-record';
            var title = info
                ? (m + '月 · 消课 ' + (info.hours || 0) + ' 节 · ' + (info.count || 0) + ' 次')
                : (m + '月');
            html += '<button type="button" class="' + cls + '" data-month="' + ym + '" title="' + title + '">';
            html += '<span class="cr-month-num">' + m + '月</span>';
            if (info) html += '<span class="cr-cal-dot" aria-hidden="true"></span>';
            html += '</button>';
        }
        monthGrid.innerHTML = html;
    }
    function goMonth(ym) {
        var url = monthBaseUrl + (monthBaseUrl.indexOf('?') >= 0 ? '&' : '?') + 'month=' + encodeURIComponent(ym);
        window.location.href = url;
    }
    if (titleBtn) titleBtn.addEventListener('click', openMonthSheet);
    if (monthClose) monthClose.addEventListener('click', closeMonthSheet);
    if (monthMask) monthMask.addEventListener('click', closeMonthSheet);
    if (yearPrev) yearPrev.addEventListener('click', function () {
        if (pickYear <= minYear) return;
        pickYear -= 1;
        renderMonthGrid();
    });
    if (yearNext) yearNext.addEventListener('click', function () {
        if (pickYear >= maxYear) return;
        pickYear += 1;
        renderMonthGrid();
    });
    if (monthGrid) monthGrid.addEventListener('click', function (e) {
        var btn = e.target.closest('.cr-month-item');
        if (!btn) return;
        goMonth(btn.getAttribute('data-month'));
    });

    var toggle = document.getElementById('crStatsToggle');
    var panel = document.getElementById('crCoursePanel');
    if (toggle && panel) {
        toggle.addEventListener('click', function () {
            var open = panel.hasAttribute('hidden');
            if (open) {
                panel.removeAttribute('hidden');
                toggle.setAttribute('aria-expanded', 'true');
                toggle.classList.add('is-open');
            } else {
                panel.setAttribute('hidden', '');
                toggle.setAttribute('aria-expanded', 'false');
                toggle.classList.remove('is-open');
            }
        });
    }

    var sheet = document.getElementById('crFilterSheet');
    var openBtn = document.getElementById('crFilterOpen');
    var closeBtn = document.getElementById('crFilterClose');
    var mask = document.getElementById('crFilterMask');
    if (sheet) {
        function openSheet() {
            sheet.classList.add('is-open');
            sheet.setAttribute('aria-hidden', 'false');
        }
        function closeSheet() {
            sheet.classList.remove('is-open');
            sheet.setAttribute('aria-hidden', 'true');
        }
        if (openBtn) openBtn.addEventListener('click', openSheet);
        if (closeBtn) closeBtn.addEventListener('click', closeSheet);
        if (mask) mask.addEventListener('click', closeSheet);
    }

    var detailModal = document.getElementById('crDetailModal');
    var detailTitle = document.getElementById('crDetailTitle');
    var detailSummary = document.getElementById('crDetailSummary');
    var detailBody = document.getElementById('crDetailBody');
    var detailClose = document.getElementById('crDetailClose');
    var detailMask = document.getElementById('crDetailMask');
    var detailBase = <?= json_encode($filterUrl(['month' => $calMonth, 'day' => $selectedDay !== '' ? $selectedDay : null]), JSON_UNESCAPED_UNICODE) ?>;
    var csrfToken = <?= json_encode(Csrf::token(), JSON_UNESCAPED_UNICODE) ?>;
    var currentDay = '';
    var currentTid = '0';

    function openDetail() {
        if (!detailModal) return;
        detailModal.classList.add('is-open');
        detailModal.setAttribute('aria-hidden', 'false');
    }
    function closeDetail() {
        if (!detailModal) return;
        detailModal.classList.remove('is-open');
        detailModal.setAttribute('aria-hidden', 'true');
    }
    if (detailClose) detailClose.addEventListener('click', closeDetail);
    if (detailMask) detailMask.addEventListener('click', closeDetail);

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderDayRows(data) {
        if (detailSummary) {
            detailSummary.textContent = '共消课 ' + (data.total_hours || 0) + ' 节 · ' + (data.total_count || 0) + ' 条记录'
                + (data.edit ? '（可撤销误操作）' : '');
        }
        var rows = data.rows || [];
        if (!rows.length) {
            detailBody.innerHTML = '<div class="cr-detail-empty">当天暂无消课学生</div>';
            return;
        }
        var html = '<ul class="cr-detail-list">';
        rows.forEach(function (row) {
            html += '<li class="cr-detail-item" data-id="' + escapeHtml(row.id) + '">';
            html += '<div class="cr-detail-item-main">';
            html += '<div class="cr-detail-name">' + escapeHtml(row.student) + '</div>';
            html += '<div class="cr-detail-meta">' + escapeHtml(row.course);
            if (row.time) html += ' · ' + escapeHtml(row.time);
            html += '</div>';
            if (row.remark) {
                html += '<div class="cr-detail-remark">' + escapeHtml(row.remark) + '</div>';
            }
            html += '</div>';
            html += '<div class="cr-detail-right">';
            html += '<div class="cr-detail-hours">-' + escapeHtml(row.hours) + '节</div>';
            if (data.edit && row.can_undo) {
                html += '<button type="button" class="cr-undo-btn" data-id="' + escapeHtml(row.id) + '" data-name="' + escapeHtml(row.student) + '" data-hours="' + escapeHtml(row.hours) + '">撤销</button>';
            }
            html += '</div>';
            html += '</li>';
        });
        html += '</ul>';
        detailBody.innerHTML = html;
    }

    function loadDayDetail(day, tid, title, edit) {
        currentDay = day;
        currentTid = tid;
        if (detailTitle) detailTitle.textContent = title || (edit ? '编辑消课' : '消课详情');
        if (detailSummary) detailSummary.textContent = '';
        if (detailBody) detailBody.innerHTML = '<div class="cr-detail-loading">加载中…</div>';
        openDetail();

        var url = detailBase + (detailBase.indexOf('?') >= 0 ? '&' : '?')
            + 'ajax_day_detail=1&day=' + encodeURIComponent(day)
            + '&detail_teacher_id=' + encodeURIComponent(tid)
            + (edit ? '&edit=1' : '');
        fetch(url, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    detailBody.innerHTML = '<div class="cr-detail-empty">加载失败</div>';
                    return;
                }
                renderDayRows(data);
            })
            .catch(function () {
                detailBody.innerHTML = '<div class="cr-detail-empty">加载失败</div>';
            });
    }

    document.querySelectorAll('.cr-day-detail-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            loadDayDetail(
                btn.getAttribute('data-day') || '',
                btn.getAttribute('data-teacher-id') || '0',
                btn.getAttribute('data-title') || '消课详情',
                false
            );
        });
    });

    document.querySelectorAll('.cr-day-edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            loadDayDetail(
                btn.getAttribute('data-day') || '',
                btn.getAttribute('data-teacher-id') || '0',
                btn.getAttribute('data-title') || '编辑消课',
                true
            );
        });
    });

    if (detailBody) {
        detailBody.addEventListener('click', function (e) {
            var undoBtn = e.target.closest('.cr-undo-btn');
            if (!undoBtn) return;
            var id = undoBtn.getAttribute('data-id');
            var name = undoBtn.getAttribute('data-name') || '该学生';
            var hours = undoBtn.getAttribute('data-hours') || '';
            if (!id) return;
            if (!window.confirm('确定撤销【' + name + '】的消课（' + hours + ' 节）吗？\n撤销后课时将退回学生。')) {
                return;
            }
            undoBtn.disabled = true;
            undoBtn.textContent = '撤销中…';
            var body = new URLSearchParams();
            body.set('ajax_undo_deduct', '1');
            body.set('record_id', id);
            if (csrfToken) body.set('_csrf', csrfToken);
            fetch(detailBase, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' },
                body: body.toString()
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data || !data.ok) {
                        alert((data && data.message) ? data.message : '撤销失败');
                        undoBtn.disabled = false;
                        undoBtn.textContent = '撤销';
                        return;
                    }
                    // 重新加载当天列表；若已空则刷新整页
                    var url = detailBase + (detailBase.indexOf('?') >= 0 ? '&' : '?')
                        + 'ajax_day_detail=1&day=' + encodeURIComponent(currentDay)
                        + '&detail_teacher_id=' + encodeURIComponent(currentTid)
                        + '&edit=1';
                    return fetch(url, { credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (dayData) {
                            if (!dayData || !dayData.ok || !(dayData.rows || []).length) {
                                window.location.reload();
                                return;
                            }
                            renderDayRows(dayData);
                        });
                })
                .catch(function () {
                    alert('撤销失败，请稍后重试');
                    undoBtn.disabled = false;
                    undoBtn.textContent = '撤销';
                });
        });
    }
})();
</script>

<?php if (!$attAllZero): ?>
<script src="/assets/portal/js/vendor/echarts.min.js"></script>
<script src="/assets/portal/js/xk-charts.js"></script>
<script>
(function () {
    var att = <?= json_encode($attendance, JSON_UNESCAPED_UNICODE) ?>;
    if (typeof echarts === 'undefined' || !att || !att.periods || !att.periods.length) return;
    var el = document.getElementById('crRateChart');
    var card = document.querySelector('.cr-rate-card');
    var chart = echarts.init(el);
    var chartType = 'barline';
    // 默认只显示达成率线，应上/实际上点击叠加（2026-12-16 校长裁定）；切图型保留勾选状态
    var legendSel = {'应上': false, '实际上': false, '达成率': true};
    // 达成率图专属配色（2026-12-16 校长反馈「别太像表格」）：脱离品牌蓝，灰/青/绿三色区分计划与实际
    var C = { plannedEnd: '#cbd5e1', planned: '#94a3b8', actualEnd: '#22d3ee', actual: '#0891b2', rate: '#10b981' };

    function legendOpt(t) {
        return Object.assign(XkCharts.legend(t), {
            data: ['应上', '实际上', '达成率'],
            selected: legendSel || undefined,
            textStyle: { color: t.text, fontSize: 13 }
        });
    }

    function readLegendSel() {
        try {
            var o = chart.getOption();
            if (o && o.legend && o.legend[0] && o.legend[0].selected) legendSel = o.legend[0].selected;
        } catch (err) { /* init 前无 option，忽略 */ }
    }

    function render(styleName) {
        var t = XkCharts.tokens(styleName);
        if (card) card.classList.toggle('is-dark', !!t.dark);
        var labels = att.periods.map(function (p) { return p.label; });
        var pctTip = {
            formatter: function (ps) {
                var s = ps[0].name;
                ps.forEach(function (p2) {
                    var v = p2.value;
                    s += '<br/>' + p2.marker + p2.seriesName + '：<b>'
                        + (p2.seriesName.indexOf('率') >= 0 ? (v == null ? '—' : v + '%')
                            : (v == null ? '—' : v + ' 节')) + '</b>';
                });
                return s;
            }
        };
        var opt;
        if (chartType === 'progress') {
            // 横向达成条：轨道 100% + 达成率填充（按阈值变色）
            var rows = att.periods.slice().reverse();
            opt = {
                backgroundColor: 'transparent', textStyle: { color: t.text, fontFamily: XkCharts.font() },
                tooltip: Object.assign({}, XkCharts.tooltip(t, false), { trigger: 'item', axisPointer: { type: 'none' } }, pctTip),
                grid: { left: 8, right: 46, top: 10, bottom: 4, containLabel: true },
                xAxis: { type: 'value', max: 100, show: false },
                yAxis: { type: 'category', data: rows.map(function (p) { return p.label; }),
                    axisLine: { show: false }, axisTick: { show: false },
                    axisLabel: { color: t.muted, fontSize: 11 } },
                series: [
                    { name: '轨道', type: 'bar', stack: 'r', barWidth: 12, silent: true,
                      itemStyle: { color: t.dark ? 'rgba(148,163,184,0.14)' : 'rgba(148,163,184,0.16)', borderRadius: 6 },
                      data: rows.map(function () { return 100; }), z: 1 },
                    { name: '达成率', type: 'bar', stack: 'r', barWidth: 12,
                      itemStyle: { borderRadius: 6 },
                      data: rows.map(function (p) {
                          var rate = p.rate == null ? 0 : p.rate;
                          var c = rate >= 80 ? [t.successEnd, t.success] : (rate >= 50 ? [t.warnEnd, t.warn] : [t.dangerEnd, t.danger]);
                          return { value: Math.min(rate, 100),
                              itemStyle: { color: XkCharts.gradV(c[0], c[1]) } };
                      }), z: 2,
                      label: { show: true, position: 'right', fontSize: 11, fontWeight: 700,
                          color: t.text,
                          formatter: function (ps) { return ps.value > 0 ? ps.value + '%' : '—'; } } }
                ]
            };
        } else if (chartType === 'area') {
            opt = {
                backgroundColor: 'transparent', textStyle: { color: t.text, fontFamily: XkCharts.font() },
                tooltip: Object.assign({}, XkCharts.tooltip(t, false), { axisPointer: { type: 'line' } }, pctTip),
                legend: legendOpt(t),
                grid: XkCharts.grid(),
                xAxis: XkCharts.axisX(t, labels),
                yAxis: [
                    XkCharts.axisY(t, false),
                    { type: 'value', position: 'right', max: 120, splitLine: { show: false },
                        axisLabel: { color: t.muted, fontSize: 11, formatter: '{value}%' } }
                ],
                series: [
                    { name: '应上', type: 'line', smooth: true, symbol: 'circle', symbolSize: 5,
                      data: att.periods.map(function (p) { return p.planned; }),
                      lineStyle: { width: 2.5, color: C.planned }, itemStyle: { color: C.planned },
                      areaStyle: { color: XkCharts.gradArea('rgba(148,163,184,0.25)', 'rgba(148,163,184,0)') } },
                    { name: '实际上', type: 'line', smooth: true, symbol: 'circle', symbolSize: 5,
                      data: att.periods.map(function (p) { return p.actual; }),
                      lineStyle: { width: 2.5, color: C.actual }, itemStyle: { color: C.actual },
                      areaStyle: { color: XkCharts.gradArea('rgba(8,145,178,0.30)', 'rgba(8,145,178,0)') } },
                    { name: '达成率', type: 'line', yAxisIndex: 1, smooth: true, symbol: 'circle', symbolSize: 5,
                      data: att.periods.map(function (p) { return p.rate; }), spanGaps: true, z: 5,
                      lineStyle: { width: 2.5, color: C.rate, type: 'dashed', shadowColor: C.rate, shadowBlur: t.dark ? 12 : 0 },
                      itemStyle: { color: C.rate } }
                ]
            };
        } else {
            opt = {
                backgroundColor: 'transparent', textStyle: { color: t.text, fontFamily: XkCharts.font() },
                tooltip: Object.assign({}, XkCharts.tooltip(t, false), pctTip),
                legend: legendOpt(t),
                grid: XkCharts.grid(),
                xAxis: XkCharts.axisX(t, labels),
                yAxis: [
                    XkCharts.axisY(t, false),
                    { type: 'value', position: 'right', max: 120, splitLine: { show: false },
                        axisLabel: { color: t.muted, fontSize: 11, formatter: '{value}%' } }
                ],
                series: [
                    { name: '应上', type: 'bar', barMaxWidth: 20, itemStyle: { borderRadius: [4, 4, 0, 0] },
                      data: att.periods.map(function (p) { return p.planned; }),
                      color: XkCharts.gradV(C.plannedEnd, C.planned) },
                    { name: '实际上', type: 'bar', barMaxWidth: 20, itemStyle: { borderRadius: [4, 4, 0, 0] },
                      data: att.periods.map(function (p) { return p.actual; }),
                      color: XkCharts.gradV(C.actualEnd, C.actual) },
                    { name: '达成率', type: 'line', yAxisIndex: 1, smooth: true, symbol: 'circle', symbolSize: 6,
                      data: att.periods.map(function (p) { return p.rate; }), spanGaps: true, z: 5,
                      lineStyle: { width: 3, color: C.rate, shadowColor: C.rate, shadowBlur: t.dark ? 12 : 0 },
                      itemStyle: { color: C.rate } }
                ]
            };
        }
        chart.setOption(opt, true);
    }

    document.getElementById('crRateTypeTabs').addEventListener('click', function (e) {
        var b = e.target.closest('.cr-type-tab');
        if (!b) return;
        readLegendSel();
        chartType = b.getAttribute('data-type');
        this.querySelectorAll('.cr-type-tab').forEach(function (x) { x.classList.toggle('is-on', x === b); });
        render(XkCharts.current());
    });
    XkCharts.mountSwitcher(document.getElementById('crStyleSwitcher'), render);
    window.addEventListener('resize', function () { chart.resize(); });
    render(XkCharts.current());
})();
</script>
<?php endif; ?>

<?php /* 消课排行：按课程/按老师 切换（前端纯展示切换，两份数据均随当前筛选下发） */ ?>
<script>
(function () {
    var tabs = document.getElementById('crRankTabs');
    if (!tabs) return;
    tabs.addEventListener('click', function (e) {
        var b = e.target.closest('button[data-rank]');
        if (!b) return;
        var rank = b.getAttribute('data-rank');
        tabs.querySelectorAll('button[data-rank]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
        document.getElementById('crRankCourse').style.display = rank === 'course' ? '' : 'none';
        document.getElementById('crRankTeacher').style.display = rank === 'teacher' ? '' : 'none';
    });
})();
</script>

<?php student_admin_footer(); ?>
