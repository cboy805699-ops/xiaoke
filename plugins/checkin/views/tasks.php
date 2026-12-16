<?php
/**
 * 打卡任务列表（R3-4c 视觉还原 · 旧 pages/checkin_task_list.php:92-180 白卡片 ctl-* 结构）。
 * 功能契约不变：toggle-makeup POST+CSRF（DF-007）、编辑/记录/结束/删除新路由、flash 渲染。
 * 差异备案：旧列表分页（renderPagination）与「N 条待点评」徽标依赖旧控制器 SQL 口径，
 * 新控制器不分页且无 pending_review 字段，故不渲染（结构对齐，数据口径保持新框架）。
 *
 * @var array $rows
 */
use App\Tenant\TenantResolver;
use App\Core\Csrf;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* 页级 CSS：旧 css/checkin_task_list.css 拷贝至 pages/（品牌色 token 化） */
admin_layout_header('打卡任务', '教务', '', false, '/assets/portal/css/pages/checkin_task_list.css?v=pages-1');
$e = 'htmlspecialchars';
$total = count($rows);
?>
<div class="ctl-page">
    <div class="page-title-box">
        <div class="page-title-row">
            <div class="page-title">
                <i class="fa-solid fa-calendar-check"></i>打卡任务
                <span class="ctl-count"><?= (int)$total ?></span>
            </div>
            <div class="page-title-actions">
                <a href="<?= $e(TenantResolver::url('checkin/create')) ?>" class="xk-btn xk-btn-success xk-btn-sm">
                    <i class="fa-solid fa-plus"></i> 创建打卡任务
                </a>
            </div>
        </div>
    </div>

    <?php admin_layout_flash(\Plugin\course\CourseStudentService::flashGet() /* DF-007/008：旧列表页渲染 flash 提示 */); ?>

    <?php if ($rows === []): ?>
    <div class="ctl-empty">
        <i class="fa-solid fa-calendar-check"></i>
        <p>暂无打卡任务</p>
        <a href="<?= $e(TenantResolver::url('checkin/create')) ?>" class="ctl-empty-btn">创建打卡任务</a>
    </div>
    <?php else: ?>
    <?php foreach ($rows as $r): ?>
    <?php
        $isActive = (int)($r['status'] ?? 1) === 1;
        $allowMakeup = (int)($r['allow_makeup'] ?? 1) === 1;
    ?>
    <article class="ctl-card">
        <div class="ctl-body">
            <div class="ctl-cover">
                <?php if (!empty($r['cover_image'])): ?>
                <img src="<?= $e($r['cover_image']) ?>" alt="">
                <?php else: ?>
                <i class="fa-solid fa-calendar-check"></i>
                <?php endif; ?>
            </div>
            <div class="ctl-main">
                <div class="ctl-name-row">
                    <h3 class="ctl-name"><?= $e($r['title']) ?></h3>
                    <span class="ctl-badge <?= $isActive ? '' : 'is-off' ?>"><?= $isActive ? '进行中' : '已结束' ?></span>
                </div>
                <p class="ctl-meta">
                    <span><?= (int)$r['days'] ?> 天</span>
                    <span><?= (int)$r['record_count'] ?>/<?= (int)$r['student_count'] ?> 人已打卡</span>
                </p>
                <p class="ctl-sub">
                    <?= $e((string)$r['start_date']) ?> ~ <?= $e((string)$r['end_date']) ?>
                </p>
            </div>
        </div>
        <div class="ctl-makeup-row">
            <form method="POST" class="ctl-makeup-form" action="<?= $e(TenantResolver::url('checkin/toggle-makeup/' . $r['id'])) ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="allow_makeup" value="<?= $allowMakeup ? 0 : 1 ?>">
                <label class="ctl-switch">
                    <input type="checkbox" <?= $allowMakeup ? 'checked' : '' ?> onchange="this.form.submit()">
                    <span class="ctl-switch-slider"></span>
                </label>
                <span class="ctl-makeup-text">允许学员补卡</span>
            </form>
        </div>
        <div class="ctl-actions">
            <a href="<?= $e(TenantResolver::url('checkin/detail/' . $r['id'])) ?>" class="ctl-btn is-primary">详情</a>
            <a href="<?= $e(TenantResolver::url('checkin/edit/' . $r['id'])) ?>" class="ctl-btn">编辑</a>
            <a href="<?= $e(TenantResolver::url('checkin/delete/' . $r['id'], ['_csrf' => \App\Core\Csrf::token()])) ?>" class="ctl-btn is-danger" onclick="return confirm('确定要删除此任务吗？相关打卡记录也会被删除。')">删除</a>
        </div>
    </article>
    <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php admin_layout_footer(); ?>
