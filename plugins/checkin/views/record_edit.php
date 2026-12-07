<?php
/** @var array $record @var array $errors */
use App\Tenant\TenantResolver;
?>
<?php require_once __DIR__ . '/../../portal/views/_admin_layout.php'; admin_layout_nav('教务', true); ?>
<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>编辑打卡 · 销课云 v2</title>
<style>body{font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;margin:0;background:#f5f6f8;color:#222}.wrap{max-width:720px;margin:32px auto;padding:0 16px}h1{font-size:22px}.panel{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:18px;margin-bottom:16px}label{display:block;margin:10px 0 4px;color:#475569;font-weight:600}input[type=text],textarea{width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;box-sizing:border-box}button{padding:9px 18px;background:#2563eb;color:#fff;border:none;border-radius:6px;cursor:pointer}a{color:#2563eb;text-decoration:none}.err{background:#fef2f2;color:#b91c1c;padding:8px 12px;border-radius:6px;margin-bottom:10px}</style></head><body>
<div class="wrap">
<h1>编辑打卡（<?= e($record['checkin_date'] ?? '') ?>）</h1>
<div class="panel">
<?php if ($errors !== []): ?><div class="err"><?= e(implode('；', $errors)) ?></div><?php endif; ?>
<form method="post" action="<?= e(TenantResolver::url('checkin/record-edit/' . $record['id'])) ?>">
    <?= \App\Core\Csrf::field() ?>
    <label>打卡内容</label>
    <textarea name="content" rows="4" required><?= e($record['content'] ?? '') ?></textarea>
    <?php for ($i = 1; $i <= 3; $i++): $col = $i === 1 ? 'image_path' : 'image_path' . $i; ?>
        <label>图片 <?= $i ?><?= $i === 1 ? '（必填）' : '' ?></label>
        <input type="text" name="<?= $col ?>" value="<?= e($record[$col] ?? '') ?>" placeholder="图片 URL（可用系统上传端点）">
    <?php endfor; ?>
    <div style="margin-top:16px"><button type="submit">保存</button> &nbsp; <a href="<?= e(TenantResolver::url('checkin/mine')) ?>">返回</a></div>
</form>
</div>
</div>
</body></html>
