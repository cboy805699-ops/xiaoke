<?php include __DIR__ . '/_layout.php'; platform_layout_header($pageTitle, $active); ?>

<?php if ($error): ?><p style="color:#e74a3b;"><b><?= e($error) ?></b></p><?php endif; ?>
<?php if ($success): ?><p style="color:#1cc88a;"><b><?= e($success) ?></b></p><?php endif; ?>

<form method="get" action="/v2.php" style="margin-bottom:14px;">
    <input type="hidden" name="_r" value="platform/tenant-groups">
    <label>机构：
        <select name="tenant_id" onchange="this.form.submit()" style="padding:8px;border:1px solid #ccc;border-radius:6px;">
            <?php foreach ($tenants as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= $tenantId === (int)$t['id'] ? 'selected' : '' ?>><?= e((string)$t['name']) ?>（#<?= (int)$t['id'] ?>）</option>
            <?php endforeach; ?>
        </select>
    </label>
    <label style="margin-left:16px;">用户组：
        <select name="group_id" onchange="this.form.submit()" style="padding:8px;border:1px solid #ccc;border-radius:6px;">
            <?php if (!$groups): ?><option value="">（该机构无用户组）</option><?php endif; ?>
            <?php foreach ($groups as $g): ?>
            <option value="<?= (int)$g['id'] ?>" <?= $groupId === (int)$g['id'] ? 'selected' : '' ?>><?= e((string)$g['name']) ?>（基础角色 <?= (int)$g['base_role'] ?>）</option>
            <?php endforeach; ?>
        </select>
    </label>
</form>

<?php if ($group): ?>
<form method="post" action="/v2.php?_r=platform/tenant-groups">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">
    <input type="hidden" name="tenant_id" value="<?= $tenantId ?>">
    <input type="hidden" name="group_id" value="<?= $groupId ?>">
    <p style="color:#666;font-size:13px;">为「<?= e((string)$group['name']) ?>」配置功能权限（在该套餐功能范围内生效；保存为全量覆盖）。</p>
    <div style="display:flex;flex-wrap:wrap;gap:6px;background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:16px;">
        <?php foreach ($features as $f): $checked = in_array((int)$f['id'], $selectedIds, true); ?>
        <label style="border:1px solid <?= $checked ? '#1cc88a' : '#dde3ea' ?>;background:<?= $checked ? '#f0faf5' : '#fff' ?>;border-radius:6px;padding:6px 10px;font-size:12px;cursor:pointer;">
            <input type="checkbox" name="features[]" value="<?= (int)$f['id'] ?>" <?= $checked ? 'checked' : '' ?>>
            <strong><?= e((string)$f['name']) ?></strong> <code style="color:#888;"><?= e((string)$f['code']) ?></code>
        </label>
        <?php endforeach; ?>
    </div>
    <p style="margin-top:14px;">
        <button type="submit" style="padding:10px 26px;background:#1cc88a;color:#fff;border:none;border-radius:6px;font-weight:700;cursor:pointer;">保存权限</button>
    </p>
</form>
<?php elseif ($tenantId > 0): ?>
<p style="color:#999;">该机构暂无用户组（tenant_role_groups）。</p>
<?php endif; ?>

<?php platform_layout_footer(); ?>
