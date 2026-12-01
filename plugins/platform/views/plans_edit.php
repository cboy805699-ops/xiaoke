<?php include __DIR__ . '/_layout.php'; platform_layout_header($pageTitle, $active); ?>

<p><a href="/v2.php?_r=platform/plans" style="color:#4e73df;text-decoration:none;">← 返回套餐列表</a></p>
<?php if ($error): ?><p style="color:#e74a3b;"><b><?= e($error) ?></b></p><?php endif; ?>
<?php if ($success): ?><p style="color:#1cc88a;"><b><?= e($success) ?></b></p><?php endif; ?>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;margin-bottom:16px;">
    <strong style="font-size:16px;"><?= e((string)$plan['name']) ?></strong>
    <code style="margin-left:8px;"><?= e((string)$plan['code']) ?></code>
    <span style="margin-left:12px;color:#666;font-size:13px;">月付 ¥<?= e(number_format((float)$plan['price_monthly'], 2)) ?> · 年付 ¥<?= e(number_format((float)$plan['price_yearly'], 2)) ?></span>
</div>

<form method="post" action="/v2.php?_r=platform/plans/edit/<?= (int)$plan['id'] ?>">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;margin-bottom:16px;">
        <h3 style="margin:0 0 12px;font-size:15px;">人数与分校</h3>
        <label style="margin-right:24px;">学生上限
            <input type="number" name="max_students" min="0" step="1" required value="<?= (int)($plan['max_students'] ?? 50) ?>"
                   style="width:90px;padding:7px 9px;border:1px solid #ccc;border-radius:6px;margin-left:6px;"> 人（0=不允许创建）
        </label>
        <label style="margin-right:24px;">老师上限
            <input type="number" name="max_teachers" min="0" step="1" required value="<?= (int)($plan['max_teachers'] ?? 5) ?>"
                   style="width:90px;padding:7px 9px;border:1px solid #ccc;border-radius:6px;margin-left:6px;"> 人
        </label>
        <label><input type="checkbox" name="allow_branches" value="1" <?= !empty($plan['allow_branches']) ? 'checked' : '' ?> onchange="document.getElementById('maxBranchesWrap').style.display=this.checked?'inline':'none'"> 允许开设分校</label>
        <span id="maxBranchesWrap" style="display:<?= !empty($plan['allow_branches']) ? 'inline' : 'none' ?>;margin-left:12px;">
            分校上限 <input type="number" name="max_branches" min="0" step="1" value="<?= (int)($plan['max_branches'] ?? 0) ?>" style="width:70px;padding:7px 9px;border:1px solid #ccc;border-radius:6px;"> 个
        </span>
    </div>

    <div style="background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;">
        <h3 style="margin:0 0 4px;font-size:15px;">功能模块</h3>
        <p style="color:#666;font-size:12px;margin-top:0;">勾选该套餐包含的功能；已选 <b id="selCount"><?= count($selectedIds) ?></b> / <?= count($selectedIds) + 0 ?> 项。切换租户到此套餐后按新配置生效。</p>
        <p><button type="button" onclick="document.querySelectorAll('.feature-cb').forEach(function(c){c.checked=true;upd()});" style="padding:5px 12px;border:1px solid #ccc;border-radius:5px;background:#f8f9fb;cursor:pointer;font-size:12px;">全选</button>
           <button type="button" onclick="document.querySelectorAll('.feature-cb').forEach(function(c){c.checked=false;upd()});" style="padding:5px 12px;border:1px solid #ccc;border-radius:5px;background:#f8f9fb;cursor:pointer;font-size:12px;margin-left:6px;">清空</button></p>
        <?php foreach ($grouped as $module => $features): ?>
        <div style="border:1px solid #eef1f5;border-radius:8px;padding:12px 14px;margin-bottom:10px;">
            <b style="font-size:13px;"><?= e($module) ?></b>
            <span style="color:#999;font-size:12px;margin-left:8px;"><?= count($features) ?> 项</span>
            <div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:6px;">
            <?php foreach ($features as $f): $checked = in_array((int)$f['id'], $selectedIds, true); ?>
                <label style="border:1px solid <?= $checked ? '#1cc88a' : '#dde3ea' ?>;background:<?= $checked ? '#f0faf5' : '#fff' ?>;border-radius:6px;padding:6px 10px;font-size:12px;cursor:pointer;">
                    <input type="checkbox" class="feature-cb" name="feature_ids[]" value="<?= (int)$f['id'] ?>" <?= $checked ? 'checked' : '' ?> onchange="upd()">
                    <strong><?= e((string)$f['name']) ?></strong> <code style="color:#888;"><?= e((string)$f['code']) ?></code>
                </label>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <p style="margin-top:16px;">
        <button type="submit" style="padding:10px 26px;background:#1cc88a;color:#fff;border:none;border-radius:6px;font-weight:700;cursor:pointer;">保存套餐配置</button>
        <a href="/v2.php?_r=platform/plans" style="margin-left:10px;color:#666;">取消</a>
    </p>
</form>

<script>
function upd() {
    var n = document.querySelectorAll('.feature-cb:checked').length;
    var el = document.getElementById('selCount');
    if (el) el.textContent = n;
}
</script>

<?php platform_layout_footer(); ?>
