<?php
/** @var array $active @var array $history */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务', true); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>我的打卡任务 · 销课云 v2</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:900px;margin:32px auto;padding:0 16px}h1{font-size:22px}h2{font-size:17px;margin-top:24px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}.row{display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid #eee}.row:last-child{border-bottom:none}a{color:#2563eb;text-decoration:none}.tag{display:inline-block;padding:2px 8px;border-radius:10px;background:#dcfce7;color:#166534;font-size:12px}.empty{padding:28px;text-align:center;color:#888}.progress{height:6px;background:#e5e7eb;border-radius:3px;margin-top:6px;max-width:220px}.progress i{display:block;height:100%;background:#22c55e;border-radius:3px}</style></head><body>
<div class="wrap">
<h1>我的打卡任务</h1>
<div class="panel">
<h2>进行中</h2>
<?php if ($active === []): ?><div class="empty">暂无进行中的打卡任务</div><?php endif; ?>
<?php foreach ($active as $t): ?>
<div class="row">
    <div>
        <b><?= e($t['title']) ?></b> <span class="tag">进行中</span>
        <div style="color:#64748b;font-size:12px"><?= e($t['start_date']) ?> ~ <?= e($t['end_date']) ?>；已打卡 <?= (int)$t['my_checkin_count'] ?> / <?= (int)$t['days'] ?> 天</div>
        <div class="progress"><i style="width:<?= min(100, (int)$t['days'] > 0 ? (int)($t['my_checkin_count'] / (int)$t['days'] * 100) : 0) ?>%"></i></div>
    </div>
    <a href="<?= e(TenantResolver::url('checkin/checkin/' . $t['id'])) ?>">去打卡</a>
</div>
<?php endforeach; ?>
</div>
<div class="panel">
<h2>历史任务</h2>
<?php if ($history === []): ?><div class="empty">暂无历史打卡</div><?php endif; ?>
<?php foreach ($history as $t): ?>
<div class="row">
    <div><b><?= e($t['title']) ?></b><div style="color:#64748b;font-size:12px"><?= e($t['start_date']) ?> ~ <?= e($t['end_date']) ?>；已打卡 <?= (int)$t['my_checkin_count'] ?> 天</div></div>
    <a href="<?= e(TenantResolver::url('checkin/mine')) ?>">查看详情</a>
</div>
<?php endforeach; ?>
</div>
</div>
</body></html>
