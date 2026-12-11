<?php
/** 我的课程（迁移自旧 pages/my_courses.php，P10b） */
require_once __DIR__ . '/../../portal/views/_layout.php';
use App\Core\Csrf;
use Plugin\course\CourseStudentService as S;
use Plugin\portal\PortalPlugin;

portal_layout_header('我的课程', 'page-student', '/assets/portal/css/my_courses.css?v=20261211s');
?>
<div class="mc-page">
    <div class="page-title-box">
        <div class="page-title-row">
            <div class="page-title">
                <i class="fa-solid fa-book-open"></i>我的课程
            </div>
            <div class="page-title-actions">
                <a href="<?= e(PortalPlugin::menuUrl('index.php?action=course_list')) ?>" class="page-title-btn">选课</a>
            </div>
        </div>
    </div>

    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : e($flash['type']) ?>">
        <i class="fa-solid fa-<?= $flash['type'] === 'error' ? 'exclamation-circle' : 'check-circle' ?>"></i>
        <?= e($flash['message']) ?>
    </div>
    <?php endif; ?>

    <?php if ($needReminder): ?>
    <div class="mc-alert">
        <div class="mc-alert-icon"><i class="fa-solid fa-bell"></i></div>
        <div>
            <div class="mc-alert-title">课程提醒</div>
            <ul class="mc-alert-list">
                <?php foreach ($reasons as $reason): ?>
                <li><?= $reason ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="mc-alert-tip">请及时续费或联系老师</div>
        </div>
    </div>
    <?php endif; ?>

    <div class="mc-card">
        <div class="mc-card-title">我的课时</div>
        <div class="mc-stats is-four">
            <div class="mc-stat"><div class="mc-stat-value"><?= e(S::hours($hours['total'])) ?>节</div><div class="mc-stat-label">总课</div></div>
            <div class="mc-stat"><div class="mc-stat-value"><?= e(S::hours($hours['main'])) ?>节</div><div class="mc-stat-label">主课</div></div>
            <div class="mc-stat"><div class="mc-stat-value"><?= e(S::hours($hours['gift'])) ?>节</div><div class="mc-stat-label">赠课</div></div>
            <div class="mc-stat"><div class="mc-stat-value"><?= e(S::hours($hours['used'])) ?>节</div><div class="mc-stat-label">已上</div></div>
        </div>
    </div>

    <?php if ($activeTask): ?>
    <a class="mc-card mc-task" href="<?= e(PortalPlugin::menuUrl('index.php?action=checkin_record&task_id=' . (int)$activeTask['id'])) ?>">
        <div class="mc-task-icon"><i class="fa-solid fa-calendar-check"></i></div>
        <div class="mc-task-text">
            <div class="mc-task-title">进行中的打卡任务</div>
            <div class="mc-task-sub">点击查看并完成打卡</div>
        </div>
        <div class="mc-arrow"><i class="fa-solid fa-chevron-right"></i></div>
    </a>
    <?php endif; ?>

    <?php if ($pending !== []): ?>
    <div class="mc-card">
        <div class="mc-card-title">待审核 <span class="mc-title-count"><?= count($pending) ?></span></div>
        <div class="mc-list">
            <?php foreach ($pending as $item): ?>
            <div class="mc-item is-pending">
                <div class="mc-cover is-pending"><i class="fa-solid fa-hourglass-half"></i></div>
                <div class="mc-info">
                    <div class="mc-name">
                        <?= e($item['course_name']) ?>
                        <span class="mc-badge-pending">待审核</span>
                    </div>
                    <?php if ($item['is_renewal'] && $item['renewal_name'] !== ''): ?>
                    <div class="mc-teacher"><i class="fa-solid fa-box"></i><?= e($item['renewal_name']) ?></div>
                    <?php endif; ?>
                    <div class="mc-time"><i class="fa-solid fa-clock"></i> 提交于 <?= e(S::date($item['created_at'])) ?></div>
                    <div class="mc-meta">
                        <span class="mc-hours">申请 <?= (int)$item['hours'] ?> 节</span>
                        <span class="mc-amount">¥<?= e(S::money($item['amount'])) ?></span>
                    </div>
                    <?php if ($item['remark'] !== ''): ?>
                    <div class="mc-time">备注：<?= e($item['remark']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <p class="mc-pending-tip"><i class="fa-solid fa-circle-info"></i> 线下缴费后由校区管理确认，确认后课时才会到账。</p>
    </div>
    <?php endif; ?>

    <div class="mc-card">
        <div class="mc-card-title">已购买课程</div>

        <?php if ($stats === []): ?>
        <div class="mc-empty">
            <i class="fa-solid fa-book-open"></i>
            <?php if ($pending !== []): ?>
            <p>暂无已通过课程，上方申请等待审核中</p>
            <?php else: ?>
            <p>暂未购买任何课程</p>
            <a href="<?= e(PortalPlugin::menuUrl('index.php?action=course_list')) ?>" class="mc-empty-btn"><i class="fa-solid fa-plus"></i> 去选购课程</a>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="mc-list">
            <?php foreach ($stats as $course):
                $cid = (int)$course['course_id'];
                $selectedIds = json_decode((string)($times[$cid] ?? ''), true);
                $timeNames = [];
                if (is_array($selectedIds)) {
                    foreach ($selectedIds as $tid) {
                        if (isset($classTimeNames[(int)$tid])) {
                            $timeNames[] = $classTimeNames[(int)$tid];
                        }
                    }
                }
                $timeDisplay = implode('、', $timeNames);
            ?>
            <a class="mc-item" href="<?= e(\App\Tenant\TenantResolver::url('course/mine/' . $cid)) ?>">
                <div class="mc-cover"><i class="fa-solid fa-book"></i></div>
                <div class="mc-info">
                    <div class="mc-name"><?= e($course['course_name']) ?></div>
                    <?php if (!empty($teachers[$cid])): ?>
                    <div class="mc-teacher"><i class="fa-solid fa-user"></i><?= e($teachers[$cid]) ?></div>
                    <?php endif; ?>
                    <?php if ($timeDisplay !== ''): ?>
                    <div class="mc-time"><i class="fa-solid fa-clock"></i> <?= e($timeDisplay) ?></div>
                    <?php endif; ?>
                    <div class="mc-meta">
                        <span class="mc-hours">已购 <?= e(S::hours($course['total_purchased'])) ?> 节</span>
                        <span class="mc-amount">¥<?= e(S::money($course['total_amount'])) ?></span>
                    </div>
                </div>
                <div class="mc-arrow"><i class="fa-solid fa-chevron-right"></i></div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php portal_layout_footer('my_courses'); ?>
