<?php
/** 课时备份（迁移自旧 pages/hour_backup.php，P11c） */
/** @var array $rows */
/** @var float $sumTotal */
/** @var string $schoolName */
/** @var string $statsText */
/** @var string $previewUrl */
/** @var string $exportUrl */
/** @var bool $inMp */
use Plugin\course\CourseRecordService as R;

require_once __DIR__ . '/../../student/views/_layout.php';

student_admin_header('课时备份', \App\Tenant\TenantResolver::url('course'));
?>
<div class="panel">
  <strong>课时备份</strong> —
  学生 <b><?= count($rows) ?></b> 人 · 合计课时 <b><?= e(R::backupNum($sumTotal)) ?></b> 节 ·
  <a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener">预览（A4 横向）</a> ·
  <a href="<?= e($exportUrl) ?>">导出 Excel</a>
</div>

<?php if ($rows === []): ?>
<div class="panel"><p class="muted">没有学生数据</p></div>
<?php else: ?>
<div class="panel">
  <table>
    <thead><tr><th>学生姓名</th><th>课时数</th><th>上课时间</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><strong><?= e($r['name']) ?></strong></td>
      <td class="num"><?= e(R::backupNum($r['total'])) ?>（<?= e(R::backupNum($r['main'])) ?>+<?= e(R::backupNum($r['gift'])) ?>）</td>
      <td style="font-size:12px;line-height:1.8">
        <?php if ($r['dates'] !== []): ?>
          <?php foreach ($r['dates'] as $d): ?><span class="num" style="display:inline-block;margin-right:8px"><?= e($d) ?></span><?php endforeach; ?>
        <?php else: ?>
          <span class="muted">—</span>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="panel muted" style="font-size:12px;line-height:1.8">
  <p>课时数 = 购买课时 + 赠课课时（已含赠课）。上课时间取销课当天，格式 月.日，同一天上多节标「×2」。</p>
  <p>点「预览」另开一个窗口，看 A4 横向的排版效果，在预览页里直接打印；点「导出 Excel」保存 .xlsx（每个上课日期单独占一格，一天一格，方便在表格里逐格抄写）。</p>
  <?php if ($inMp): ?>
  <p>微信里点「导出 Excel」会提示「即将离开微信，在浏览器打开」，点「允许」就能直接下载（链接 30 分钟内有效，过期重新点一次即可）。</p>
  <?php endif; ?>
</div>

<?php student_admin_footer(); ?>
