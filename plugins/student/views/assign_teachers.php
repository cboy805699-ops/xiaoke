<?php
/**
 * 分配学员给老师（R3-3 视觉还原 · 旧 pages/assign_teachers.php:67-151 + css/pages/assign_teachers.css?v=pages-1）。
 * 功能契约不变：POST student/assign-teachers（round-robin，CSRF 保留）。
 * 差异备案：旧页「当前老师列表」卡（$teachers）与未分配学员计数（$students）新控制器未提供，
 * 保留「分配统计 / 随机分配 / 分配结果」三卡；旧确认文案按新 service 语义沿用轮转表述。
 *
 * @var string $message @var array $results @var array $stats @var string $csrfField @var string $backUrl
 */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('分配学生给老师', $backUrl, '/assets/portal/css/pages/assign_teachers.css?v=pages-1');
?>
<!-- 页面标题区域 -->
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-user-plus"></i>分配老师
        </div>
        <div class="page-title-actions">
        </div>
    </div>
</div>

<div class="container">
    <div class="card" style="background: white; border-radius: 10px; padding: 15px;">
        <div style="font-size: 16px; font-weight: 600; color: #333; padding-bottom: 10px; border-bottom: 1px solid #f0f0f0;">
            <i class="fa-solid fa-chart-pie" style="color: #4e73df; margin-right: 6px;"></i> 当前分配统计
        </div>
        <div class="stats-list">
            <?php if ($stats === []): ?>
            <div class="empty-state"><i class="fa-solid fa-user-tie"></i><p>暂无在职老师</p></div>
            <?php endif; ?>
            <?php foreach ($stats as $s): ?>
            <div class="stat-item">
                <span class="stat-name"><?= e((string)$s['real_name']) ?></span>
                <span class="stat-count"><i class="fa-solid fa-users"></i> <?= (int)$s['student_count'] ?> 个学生</span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($message !== ''): ?>
    <div class="alert <?= $results !== [] ? 'alert-success' : 'alert-danger' ?>"><i class="fa-solid fa-<?= $results !== [] ? 'check-circle' : 'exclamation-circle' ?>"></i> <?= e($message) ?></div>
    <?php endif; ?>

    <div class="card" style="background: white; border-radius: 10px; padding: 15px;">
        <div style="font-size: 16px; font-weight: 600; color: #333; padding-bottom: 10px; border-bottom: 1px solid #f0f0f0;">
            <i class="fa-solid fa-random" style="color: #4e73df; margin-right: 6px;"></i> 随机分配
        </div>
        <form method="POST" action="<?= e(TenantResolver::url('student/assign-teachers')) ?>">
            <?= $csrfField ?>
            <p class="info-text"><i class="fa-solid fa-info-circle"></i> 将未分配老师的在职学员（含新录入/期初迁入的学员）按顺序轮转分配给在职老师，并同步更新其全部课程的授课老师；单个学员也可在学员详情 →「上课时间」页单独指定老师</p>
            <button type="submit" name="assign" class="btn btn-primary" onclick="return confirm('确定要随机分配吗？')"><i class="fa-solid fa-random"></i> 执行随机分配</button>
        </form>
    </div>

    <?php if ($results !== []): ?>
    <div class="card" style="background: white; border-radius: 10px; padding: 15px;">
        <div style="font-size: 16px; font-weight: 600; color: #333; padding-bottom: 10px; border-bottom: 1px solid #f0f0f0;">
            <i class="fa-solid fa-list-check" style="color: #4e73df; margin-right: 6px;"></i> 分配结果
        </div>
        <div class="result-list">
            <table class="table">
                <thead>
                    <tr>
                        <th><i class="fa-solid fa-user"></i> 学生</th>
                        <th><i class="fa-solid fa-user-tie"></i> 分配给老师</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($results as $r): ?>
                    <tr>
                        <td><?= e((string)$r['student']) ?></td>
                        <td><?= e((string)$r['teacher']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php student_admin_footer(); ?>
