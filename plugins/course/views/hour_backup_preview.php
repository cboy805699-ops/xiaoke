<?php
/** 课时备份预览：独立输出一张 A4 横向纸，可直接打印（迁移自旧 hour_backup.php 预览分支，P11c） */
/** @var array $rows */
/** @var string $schoolName */
/** @var string $statsText */
/** @var string $exportUrl */
use Plugin\course\CourseRecordService as R;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>课时备份 - 预览</title>
<style>
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #e8edf3; }
    body { font-family: "Microsoft YaHei", "PingFang SC", sans-serif; color: #111; }

    .pv-bar { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; gap: 10px; padding: 10px 16px; background: #fff; border-bottom: 1px solid #dbe3ec; box-shadow: 0 1px 4px rgba(15,23,42,.06); flex-wrap: wrap; }
    .pv-title { font-size: 14px; font-weight: 700; color: #0f172a; margin-right: auto; }
    .pv-title small { font-weight: 400; color: #64748b; margin-left: 8px; font-size: 12px; }
    .pv-btn { display: inline-flex; align-items: center; gap: 6px; height: 34px; padding: 0 16px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #334155; font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; font-family: inherit; }
    .pv-btn:hover { border-color: #94a3b8; }
    .pv-btn-main { background: var(--xk-teal,#0f766e); border-color: var(--xk-teal,#0f766e); color: #fff; }
    .pv-btn-main:hover { background: #0d6a63; border-color: #0d6a63; }

    .pv-scroll { padding: 20px 16px 40px; overflow-x: auto; }
    .sheet { width: 297mm; min-height: 210mm; margin: 0 auto; padding: 10mm 8mm; background: #fff; box-shadow: 0 6px 24px rgba(15,23,42,.16); border-radius: 2px; }
    .sheet-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; padding-bottom: 2mm; margin-bottom: 3mm; border-bottom: 1.2pt solid #111; }
    .sheet-title { font-size: 14pt; font-weight: 700; }
    .sheet-stats { font-size: 9pt; color: #333; white-space: nowrap; }

    .sheet table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .sheet thead th { text-align: left; padding: 1.3mm 2mm; border-bottom: 1pt solid #111; font-size: 9pt; font-weight: 700; }
    .sheet tbody td { padding: 1.1mm 2mm; border-bottom: 0.4pt solid #bbb; font-size: 9.5pt; line-height: 1.35; vertical-align: top; }
    .sheet tr { break-inside: avoid; page-break-inside: avoid; }

    .c-name { width: 19mm; font-weight: 700; white-space: nowrap; }
    .c-hour { width: 30mm; font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .c-hour .sub { font-weight: 400; font-size: 8pt; }
    .c-dates { font-size: 7.6pt; }

    .date-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(8.3mm, 1fr)); column-gap: 0; row-gap: 0.7mm; justify-items: start; }
    .sheet .date-grid span { font-size: 7.6pt; line-height: 1.3; white-space: nowrap; font-variant-numeric: tabular-nums; font-feature-settings: "tnum" 1; }
    .none { color: #999; }

    .pv-empty { padding: 30mm 0; text-align: center; color: #94a3b8; font-size: 13px; }

    @page { size: A4 landscape; margin: 9mm 8mm 8mm; }
    @media print {
        html, body { background: #fff !important; }
        .pv-bar { display: none !important; }
        .pv-scroll { padding: 0 !important; overflow: visible !important; }
        .sheet { width: 100% !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; box-shadow: none !important; border-radius: 0 !important; }
        .sheet thead { display: table-header-group; }
    }
</style>
</head>
<body>

<div class="pv-bar">
    <span class="pv-title">课时备份 <small>预览 · A4 横向</small></span>
    <button type="button" class="pv-btn pv-btn-main" onclick="window.print()">打印</button>
    <a href="<?= e($exportUrl) ?>" class="pv-btn">导出 Excel</a>
    <button type="button" class="pv-btn" onclick="window.close()">关闭</button>
</div>

<div class="pv-scroll">
    <div class="sheet">
        <div class="sheet-head">
            <span class="sheet-title"><?= $schoolName !== '' ? e($schoolName) . '　' : '' ?>课时备份</span>
            <span class="sheet-stats"><?= e($statsText) ?></span>
        </div>

        <?php if ($rows === []): ?>
        <div class="pv-empty">没有学生数据</div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th class="c-name">学生姓名</th>
                    <th class="c-hour">课时数</th>
                    <th class="c-dates">上课时间</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="c-name"><?= e($r['name']) ?></td>
                    <td class="c-hour"><?= e(R::backupNum($r['total'])) ?><span class="sub">（<?= e(R::backupNum($r['main'])) ?>+<?= e(R::backupNum($r['gift'])) ?>）</span></td>
                    <td class="c-dates">
                        <?php if ($r['dates'] !== []): ?>
                        <div class="date-grid">
                            <?php foreach ($r['dates'] as $d): ?><span><?= e($d) ?></span><?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <span class="none">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

</body>
</html>
