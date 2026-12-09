<?php
/** @var array $task @var array $student @var array $rows @var int $total_score @var array $dates @var array $have @var array $errors */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务'); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>学生打卡记录 · 销课云 v2</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:1080px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:16px}table{width:100%;border-collapse:collapse}th,td{padding:9px;border-bottom:1px solid #eee;text-align:left;vertical-align:top}th{background:#fafafa}a{color:var(--xk-link-blue);text-decoration:none}.empty{padding:28px;text-align:center;color:#888}.tag{display:inline-block;padding:2px 8px;border-radius:10px;background:#e0f2fe;color:#075985;font-size:12px}.miss{background:#fee2e2;color:#b91c1c}.ok{background:#dcfce7;color:#166534}.err{background:#fef2f2;color:#b91c1c;padding:8px 12px;border-radius:6px;margin-bottom:10px}label{display:block;margin:5px 0}input,textarea{padding:6px 8px;border:1px solid #d1d5db;border-radius:5px}button{padding:7px 14px;background:var(--xk-link-blue);color:#fff;border:none;border-radius:5px;cursor:pointer}</style></head><body>
<div class="wrap">
<h1>学生打卡记录：<?= e($student['real_name']) ?> · <?= e($task['title']) ?></h1>
<div class="panel">
    <p>应打卡区间：<b><?= e($task['start_date']) ?></b> ~ <b><?= e($task['end_date']) ?></b>；累计评分：<b><?= (int)$total_score ?></b></p>
    <p><b>日期矩阵</b>（无记录标红）：</p>
    <div>
    <?php if ($dates === []): ?><span class="empty">暂无日期</span><?php endif; ?>
    <?php foreach ($dates as $d): ?>
        <span class="tag <?= isset($have[$d]) ? 'ok' : 'miss' ?>"><?= e($d) ?><?= isset($have[$d]) ? ' ✓' : ' 缺' ?></span>
    <?php endforeach; ?>
    </div>
</div>
<?php if ($errors !== []): ?><div class="err"><?= e(implode('；', $errors)) ?></div><?php endif; ?>
<div class="panel">
<h2>打卡明细</h2>
<?php if ($rows === []): ?><div class="empty">尚无打卡记录</div><?php else: ?>
<table><thead><tr><th>日期</th><th>内容</th><th>图片</th><th>评级</th><th>评分</th><th>点评</th><th>操作</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr>
<td><?= e($r['checkin_date']) ?><?= (int)($r['is_makeup'] ?? 0) === 1 ? ' <span class="tag">补卡</span>' : '' ?></td>
<td><?= e($r['content']) ?></td>
<td><?php foreach (['image_path', 'image_path2', 'image_path3'] as $col): if (!empty($r[$col])): ?><a href="<?= e($r[$col]) ?>" target="_blank">图</a> <?php endif; endforeach; ?></td>
<td><?= e($r['rating'] ?? '-') ?></td>
<td><?= e($r['score'] ?? '-') ?></td>
<td><?= e($r['comment'] ?? '') ?></td>
<td><a href="<?= e(TenantResolver::url('checkin/review/' . $r['id'])) ?>">点评</a></td>
</tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
</div>
<p><a href="<?= e(TenantResolver::url('checkin/detail/' . $task['id'])) ?>">返回对账页</a></p>
</div>
</body></html>
