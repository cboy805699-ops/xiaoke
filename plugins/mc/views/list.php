<?php
require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('打卡辅助', '教务', \App\Tenant\TenantResolver::url('checkin'));
/** @var array $rows */
?>
<div class="mc-page">
    <div class="page-title-box">
        <div class="page-title-row">
            <div class="page-title">打卡辅助（人工核销）</div>
            <div class="page-title-actions">
                <a class="page-title-btn" href="<?= e(\App\Tenant\TenantResolver::url('mc/edit')) ?>">+ 新建任务</a>
            </div>
        </div>
    </div>
    <div class="mc-card">
        <div class="tbl-scroll">
        <table class="mc-table">
            <thead><tr><th>任务名称</th><th>日期范围</th><th>每日分值</th><th>成员</th><th>记录</th><th>状态</th><th>操作</th></tr></thead>
            <tbody>
            <?php if ($rows === []): ?>
                <tr><td colspan="7" class="mc-empty">还没有打卡辅助任务，点「新建任务」开始</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
                <?php $status = (int)($row['status'] ?? 1) === 1; ?>
                <tr>
                    <td><div class="mc-clip"><a href="<?= e(\App\Tenant\TenantResolver::url('mc/view/' . $row['id'])) ?>" title="<?= e($row['name']) ?>"><?= e($row['name']) ?></a></div></td>
                    <td><div class="mc-clip"><?= e($row['start_date']) ?> ~ <?= e($row['end_date']) ?></div></td>
                    <td><?= e(rtrim(rtrim((string)$row['day_score'], '0'), '.')) ?></td>
                    <td><?= (int)($row['member_count'] ?? 0) ?></td>
                    <td><?= (int)($row['record_count'] ?? 0) ?></td>
                    <td><span class="mc-badge <?= $status ? 'on' : 'off' ?>"><?= $status ? '进行中' : '已结束' ?></span></td>
                    <td class="mc-ops">
                        <a href="<?= e(\App\Tenant\TenantResolver::url('mc/view/' . $row['id'])) ?>">记分表</a>
                        <a href="<?= e(\App\Tenant\TenantResolver::url('mc/edit/' . $row['id'])) ?>">编辑</a>
                        <?php if ($status): ?>
                        <form method="post" action="<?= e(\App\Tenant\TenantResolver::url('mc/end/' . $row['id'])) ?>" style="display:inline" onsubmit="return confirm('确认结束该任务？')">
                            <?= \App\Core\Csrf::field() ?>
                            <button type="submit" class="mc-link-btn">结束</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<style>
.mc-page{max-width:1100px;margin:0 auto;padding:10px 0}
.page-title-box{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px}
.page-title{font-size:20px;font-weight:700}
.page-title-btn{display:inline-block;padding:8px 14px;background:var(--xk-link-blue);color:#fff;text-decoration:none;border-radius:6px}
.mc-card{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:14px}
.mc-table{width:100%;border-collapse:collapse;font-size:14px}
.mc-table th,.mc-table td{padding:9px 10px;border-bottom:1px solid #eef0f3;text-align:left}
.mc-table th{background:#f8fafc;color:#475569;font-weight:600}
.mc-table a{color:var(--xk-link-blue);text-decoration:none}
.mc-badge{padding:3px 9px;border-radius:12px;font-size:12px}
.mc-badge.on{background:#dcfce7;color:#166534}
.mc-badge.off{background:#f1f5f9;color:#64748b}
.mc-ops a,.mc-link-btn{color:var(--xk-link-blue);text-decoration:none;background:none;border:none;cursor:pointer;padding:0 6px;font-size:14px}
.mc-empty{text-align:center;color:#94a3b8;padding:28px}
.mc-clip{max-width:10em;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
/* 手机端：钳制长文本列 + 压缩内边距，操作列（含删除/结束）一屏可见，残余超宽走 .tbl-scroll 横滑 */
@media (max-width:720px){
  .mc-clip{max-width:6em}
  .mc-table{font-size:12px}
  .mc-table th,.mc-table td{padding:8px 6px}
  .mc-ops a,.mc-link-btn{font-size:12px;padding:0 3px}
  .mc-badge{font-size:11px;padding:2px 7px}
  .mc-table th:last-child,.mc-table td:last-child{position:sticky;right:0;background:#fff;box-shadow:-6px 0 8px -6px rgba(0,0,0,.15)}
}
</style>
<?php admin_layout_footer(); ?>
