<?php
/**
 * 存量文件迁移到云存储（迁移自旧 platform/pages/admin/cloud_migrate.php）：
 * 分批上传 uploads/ 历史文件，进度存 platform_settings（可中断续传），支持失败重试与重置。
 * 变量：$pageTitle,$active,$error,$success,$infoMsg,$criticalErr,$uploadedThisRun,$failedThisRun,
 *       $storageType,$remaining,$totalDone,$totalFail,$finished,$percent,$migBatch,$csrfField
 */
require __DIR__ . '/_layout.php';
platform_layout_header($pageTitle, $active);
?>
<?php if ($criticalErr): ?><div style="background:#fdf0ef;border:1px solid #e74a3b;border-radius:8px;padding:12px 16px;color:#c0392b;margin-bottom:16px;"><?= e($criticalErr) ?></div><?php endif; ?>
<?php if ($uploadedThisRun): ?>
<div style="background:#eafaf3;border:1px solid #1cc88a;border-radius:8px;padding:12px 16px;color:#13855c;margin-bottom:16px;white-space:pre-wrap;">本批上传成功 <?= count($uploadedThisRun) ?> 个：
<?= e(implode("\n", array_slice($uploadedThisRun, 0, 10))) ?><?= count($uploadedThisRun) > 10 ? "\n…" : '' ?></div>
<?php endif; ?>
<?php if ($failedThisRun): ?>
<div style="background:#fdf0ef;border:1px solid #e74a3b;border-radius:8px;padding:12px 16px;color:#c0392b;margin-bottom:16px;white-space:pre-wrap;">本批失败 <?= count($failedThisRun) ?> 个：
<?= e(implode("\n", array_slice($failedThisRun, 0, 10))) ?><?= count($failedThisRun) > 10 ? "\n…" : '' ?></div>
<?php endif; ?>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-bottom:16px;">
    <div style="padding:16px 20px;color:#64748b;font-size:13px;line-height:1.6;">
        把服务器 <code style="background:#f1f5f9;padding:2px 6px;border-radius:4px;">uploads/</code> 目录里<strong>已有的历史文件</strong>（打卡照片、作业图片/视频、轮播图等）按原目录结构上传到云存储。<br>
        · 上传后网页里自动变为云存储地址，<strong>无需修改数据库</strong>。<br>
        · 每批 <?= (int)$migBatch ?> 个文件，点击按钮后逐批执行，中途关掉页面可随时回来续传。<br>
        · 本地文件不会被删除；确认线上显示正常后，可自行在服务器上备份/清理 uploads 目录。
    </div>
</div>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;">
    <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">迁移进度（<?= $storageType === STORAGE_TYPE_QINIU ? '七牛云' : '腾讯云 COS' ?>）</h2></div>
    <div style="padding:8px 20px 16px;">
        <div style="display:flex;gap:24px;flex-wrap:wrap;font-size:14px;margin-bottom:10px;">
            <span>待迁移：<strong><?= (int)$remaining ?></strong> 个</span>
            <span>已上传：<strong style="color:#16a34a;"><?= (int)($totalDone - $totalFail) ?></strong> 个</span>
            <?php if ($totalFail > 0): ?><span>失败：<strong style="color:#dc2626;"><?= (int)$totalFail ?></strong> 个</span><?php endif; ?>
            <span>进度：<strong><?= (int)$percent ?>%</strong></span>
        </div>
        <div style="background:#e2e8f0;border-radius:99px;height:10px;overflow:hidden;margin-bottom:16px;">
            <div style="width:<?= max(2, (int)$percent) ?>%;height:100%;background:#2563eb;border-radius:99px;"></div>
        </div>

        <?php if ($finished): ?>
        <?php if ($totalFail > 0): ?>
        <div style="background:#fdf0ef;border:1px solid #e74a3b;border-radius:8px;padding:12px 16px;color:#c0392b;white-space:pre-wrap;margin-bottom:12px;">迁移执行完毕：成功 <?= (int)($totalDone - $totalFail) ?> 个，失败 <?= (int)$totalFail ?> 个。失败文件见下方清单（多为网络超时或密钥权限问题），可点「重置失败记录并重试」。</div>
        <?php else: ?>
        <div style="background:#eafaf3;border:1px solid #1cc88a;border-radius:8px;padding:12px 16px;color:#13855c;margin-bottom:12px;">全部文件已迁移完成。可回到「上传设置」点「测试云上传」验证，再抽查几个学生的打卡/作业图片是否正常显示。</div>
        <?php endif; ?>
        <?php else: ?>
        <form method="POST" action="/v2.php?_r=platform/cloud-migrate">
            <?= $csrfField ?>
            <input type="hidden" name="migrate_run" value="1">
            <button type="submit" style="background:#4e73df;color:#fff;border:none;padding:9px 18px;border-radius:6px;font-size:13px;cursor:pointer;">执行一批（剩 <?= (int)$remaining ?> 个）</button>
        </form>
        <?php endif; ?>

        <?php if ($totalFail > 0): ?>
        <div style="margin-top:14px;padding:12px;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;font-size:12px;color:#b91c1c;white-space:pre-wrap"><?= e("失败清单（排除网络问题后可点「重置失败记录」重试）：\n" . implode("\n", array_keys($failMap ?? []))) ?></div>
        <?php endif; ?>
    </div>
</div>

<?php if ($totalFail > 0): ?>
<form method="POST" action="/v2.php?_r=platform/cloud-migrate" style="margin-top:12px;">
    <?= $csrfField ?>
    <input type="hidden" name="migrate_retry_fail" value="1">
    <button type="submit" style="background:#fff;color:#4a5866;border:1px solid #d6dde5;padding:9px 18px;border-radius:6px;font-size:13px;cursor:pointer;">重置失败记录并重试</button>
</form>
<?php endif; ?>

<?php if ($finished): ?>
<div style="background:#fff;border:1px solid #e3e8ee;border-radius:10px;margin-top:16px;">
    <div style="padding:14px 20px;border-bottom:1px solid #e3e8ee;"><h2 style="margin:0;font-size:15px;">重置全部迁移记录</h2></div>
    <form method="POST" action="/v2.php?_r=platform/cloud-migrate" style="padding:8px 20px 16px;"
          onsubmit="return confirm('确定清空迁移记录重新扫描吗？已上传到云上的文件不会被删除，清单会重新统计。')">
        <?= $csrfField ?>
        <input type="hidden" name="migrate_reset" value="1">
        <button type="submit" style="background:#fff;color:#4a5866;border:1px solid #d6dde5;padding:9px 18px;border-radius:6px;font-size:13px;cursor:pointer;">重置迁移记录</button>
    </form>
</div>
<?php endif; ?>

<?php if ($infoMsg): ?><div style="background:#eafaf3;border:1px solid #1cc88a;border-radius:8px;padding:12px 16px;color:#13855c;margin-top:16px;"><?= e($infoMsg) ?></div><?php endif; ?>
<?php platform_layout_footer();
