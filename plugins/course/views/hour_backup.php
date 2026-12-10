<?php
/**
 * 课时备份（R3-4k 视觉还原 · 旧 pages/hour_backup.php:488-562 hbk-page 表格结构）。
 * 功能契约不变：预览 preview=1、签名导出 export=xlsx&sig 链接由控制器生成，仅对齐外观。
 *
 * @var array $rows
 * @var float $sumTotal
 * @var string $schoolName
 * @var string $statsText
 * @var string $previewUrl
 * @var string $exportUrl
 * @var bool $inMp
 */
use Plugin\course\CourseRecordService as R;

require_once __DIR__ . '/../../student/views/_layout.php';

$e = 'htmlspecialchars';
/* 页级 CSS：旧 css/hour_backup.css 拷贝至 pages/（品牌色 token 化）；自带 hbk-* 页头，关内置页头 */
admin_layout_header('课时备份', '教务', '', false, '/assets/portal/css/pages/hour_backup.css?v=pages-1');
?>
<div class="hbk-page">
    <div class="page-title-box">
        <div class="page-title-row">
            <div class="page-title">
                <i class="fa-solid fa-database"></i>课时备份
            </div>
            <div class="page-title-actions">
                <a href="<?= $e($previewUrl) ?>" target="_blank" rel="noopener" class="page-title-btn hbk-preview-btn">
                    <i class="fa-regular fa-eye"></i> 预览
                </a>
                <a href="<?= $e($exportUrl) ?>" class="page-title-btn hbk-export-btn">
                    <i class="fa-solid fa-file-excel"></i> 导出 Excel
                </a>
            </div>
        </div>
    </div>

    <div class="hbk-summary">
        <span><i class="fa-solid fa-user-graduate"></i> 学生 <b><?= count($rows) ?></b> 人</span>
        <span><i class="fa-solid fa-layer-group"></i> 合计课时 <b><?= $e(R::backupNum($sumTotal)) ?></b> 节</span>
    </div>

    <?php if ($rows === []): ?>
    <div class="hbk-empty">
        <i class="fa-solid fa-users-slash"></i>
        <p>没有学生数据</p>
    </div>
    <?php else: ?>

    <!-- 仅打印时出现：直接按 Ctrl+P 打印主页时用 -->
    <div class="hbk-print-head">
        <span class="hbk-print-title"><?= $schoolName !== '' ? $e($schoolName) . '　' : '' ?>课时备份</span>
        <span class="hbk-print-date"><?= $e($statsText) ?></span>
    </div>

    <div class="hbk-table-wrap">
        <table class="hbk-table">
            <thead>
                <tr>
                    <th class="hbk-col-name">学生姓名</th>
                    <th class="hbk-col-hour">课时数</th>
                    <th class="hbk-col-dates">上课时间</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="hbk-name"><?= $e($r['name']) ?></td>
                    <td class="hbk-hour" data-label="课时数"><?= $e(R::backupNum($r['total'])) ?><span class="hbk-hour-sub">（<?= $e(R::backupNum($r['main'])) ?>+<?= $e(R::backupNum($r['gift'])) ?>）</span></td>
                    <td class="hbk-dates" data-label="上课时间">
                        <?php if ($r['dates']): ?>
                            <div class="hbk-date-grid">
                            <?php foreach ($r['dates'] as $d): ?>
                                <span class="hbk-date"><?= $e($d) ?></span>
                            <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <span class="hbk-date-none">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <div class="hbk-note">
        <p><i class="fa-solid fa-circle-info"></i> 课时数 = 购买课时 + 赠课课时（已含赠课）。上课时间取销课当天，格式 月.日，同一天上多节标「×2」。</p>
        <p><i class="fa-solid fa-circle-info"></i> 点「预览」另开一个窗口，看 A4 横向的排版效果，在预览页里直接打印；点「导出 Excel」保存 .xlsx（每个上课日期单独占一格，一天一格，方便在表格里逐格抄写）。</p>
        <?php if ($inMp): ?>
        <p><i class="fa-solid fa-circle-info"></i> 微信里点「导出 Excel」会提示「即将离开微信，在浏览器打开」，点「允许」就能直接下载（链接 30 分钟内有效，过期重新点一次即可）。</p>
        <?php endif; ?>
    </div>
</div>

<?php student_admin_footer(); ?>
