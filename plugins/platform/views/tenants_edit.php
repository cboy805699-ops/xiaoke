<?php include __DIR__ . '/_layout.php'; platform_layout_header($pageTitle, $active); ?>

<p><a href="/v2.php?_r=platform/tenants" style="color:#4e73df;text-decoration:none;">← 返回租户列表</a></p>
<?php if ($error): ?><p style="color:#e74a3b;"><b><?= e($error) ?></b></p><?php endif; ?>
<?php if ($success): ?><p style="color:#1cc88a;"><b><?= e($success) ?></b></p><?php endif; ?>

<div style="background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;margin-bottom:16px;">
    <strong style="font-size:16px;"><?= e($tenant['name']) ?></strong>
    <code style="margin-left:10px;"><?= e($tenant['slug']) ?></code>
    <span style="color:#999;margin-left:10px;">#<?= (int)$tenant['id'] ?></span>
    <span style="margin-left:10px;color:#fff;background:<?= [0 => '#8a94a6', 1 => '#1cc88a', 2 => '#4e73df'][(int)$tenant['status']] ?>;padding:2px 10px;border-radius:10px;font-size:12px;"><?= e([0 => '停用', 1 => '正常', 2 => '试用'][(int)$tenant['status']] ?? '-') ?></span>
    <span style="margin-left:10px;color:#666;font-size:13px;"><?= !empty($tenant['plan_name']) ? e($tenant['plan_name']) : '未分配套餐' ?> · <?= empty($tenant['expires_at']) ? '永久有效' : '到期 ' . e((string)$tenant['expires_at']) ?></span>
    <a href="<?= e(\App\Tenant\TenantResolver::legacyUrl('login', ['tenant' => (string)$tenant['slug']])) ?>" target="_blank" rel="noopener" style="float:right;color:#4e73df;">进入机构后台 ↗</a>
</div>

<div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-start;">
    <aside style="flex:1;min-width:320px;background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;">
        <h3 style="margin:0 0 12px;font-size:15px;">归属与账号</h3>
        <p style="font-size:13px;"><b>机构标识：</b><code><?= e($tenant['slug']) ?></code></p>
        <p style="font-size:13px;"><b>平台注册用户：</b>
            <?php if ($owner): ?>
                <?= e((string)($owner['real_name'] ?: '未命名')) ?>
                <?php if (!empty($owner['phone'])): ?>（<?= e((string)$owner['phone']) ?>）<?php endif; ?>
                <br><span style="color:#999;font-size:12px;">通过官网注册开通，拥有该机构所有权</span>
            <?php else: ?>
                <span style="color:#999;">未绑定</span>
                <br><span style="color:#999;font-size:12px;">演示机构由安装脚本创建，不关联平台注册用户</span>
            <?php endif; ?>
        </p>
        <p style="font-size:13px;"><b>机构教务账号：</b></p>
        <?php if (!$admins): ?>
            <p style="color:#999;font-size:13px;">暂无教务账号</p>
        <?php else: ?>
            <ul style="padding-left:18px;font-size:13px;line-height:1.9;">
            <?php foreach ($admins as $a): ?>
                <li>
                    <strong><?= e((string)($a['real_name'] ?: $a['username'])) ?></strong>
                    （登录名 <?= e((string)$a['username']) ?><?= !empty($a['phone']) ? ' / ' . e((string)$a['phone']) : '' ?>）
                    <details <?= $resetDoneUserId === (int)$a['id'] ? 'open' : '' ?>>
                        <summary style="color:#4e73df;cursor:pointer;font-size:12px;">重置密码</summary>
                        <form method="post" action="/v2.php?_r=platform/tenants/edit/<?= (int)$tenant['id'] ?>" style="margin:8px 0;" onsubmit="return confirm('确认重置该账号密码？');">
                            <input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">
                            <input type="hidden" name="form_action" value="reset_password">
                            <input type="hidden" name="user_id" value="<?= (int)$a['id'] ?>">
                            <input type="password" name="new_password" required minlength="6" placeholder="新密码（至少6位）" style="padding:6px 8px;border:1px solid #ccc;border-radius:4px;">
                            <input type="password" name="confirm_password" required minlength="6" placeholder="确认密码" style="padding:6px 8px;border:1px solid #ccc;border-radius:4px;">
                            <button type="submit" style="padding:6px 12px;background:#4e73df;color:#fff;border:none;border-radius:4px;cursor:pointer;">确认重置</button>
                        </form>
                    </details>
                </li>
            <?php endforeach; ?>
            </ul>
            <p style="color:#999;font-size:12px;">密码加密存储不可查看；重置后同步官网登录密码（若绑定平台注册用户）。</p>
        <?php endif; ?>
    </aside>

    <section style="flex:1.4;min-width:360px;background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;">
        <h3 style="margin:0 0 12px;font-size:15px;">编辑配置</h3>
        <form method="post" action="/v2.php?_r=platform/tenants/edit/<?= (int)$tenant['id'] ?>">
            <input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">
            <input type="hidden" name="form_action" value="save_tenant">
            <p><label><b>机构名称</b><br>
                <input type="text" name="name" value="<?= e((string)$tenant['name']) ?>" required style="width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #ccc;border-radius:6px;margin-top:4px;">
            </label></p>
            <p><label><b>套餐版本</b><br>
                <select name="plan_id" required style="width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #ccc;border-radius:6px;margin-top:4px;">
                    <?php foreach ($plans as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= (int)$tenant['plan_id'] === (int)$p['id'] ? 'selected' : '' ?>><?= e((string)$p['name']) ?>（<?= e((string)$p['code']) ?>）</option>
                    <?php endforeach; ?>
                </select>
                <br><span style="color:#999;font-size:12px;">切换后机构可用功能与人数/分校额度以新套餐为准</span>
            </label></p>
            <p><b>运营状态</b>
                <?php foreach ([1 => '正常', 2 => '试用', 0 => '停用'] as $val => $label): ?>
                <label style="margin-right:14px;font-weight:normal;">
                    <input type="radio" name="status" value="<?= $val ?>" <?= (int)$tenant['status'] === $val ? 'checked' : '' ?>> <?= e($label) ?>
                </label>
                <?php endforeach; ?>
            </p>
            <p><label><b>到期时间</b><br>
                <input type="datetime-local" name="expires_at" id="expiresAt" value="<?= !empty($tenant['expires_at']) ? e(date('Y-m-d\TH:i', strtotime((string)$tenant['expires_at']))) : '' ?>"
                       <?= empty($tenant['expires_at']) ? 'disabled' : '' ?> style="padding:8px 10px;border:1px solid #ccc;border-radius:6px;margin-top:4px;">
                <label style="font-weight:normal;margin-left:10px;"><input type="checkbox" name="expires_forever" id="expiresForever" <?= empty($tenant['expires_at']) ? 'checked' : '' ?>> 永久有效</label>
                <br><span style="color:#999;font-size:12px;">勾选「永久有效」将清空到期时间</span>
            </label></p>
            <button type="submit" style="padding:10px 22px;background:#1cc88a;color:#fff;border:none;border-radius:6px;font-weight:700;cursor:pointer;">保存更改</button>
            <a href="/v2.php?_r=platform/tenants" style="margin-left:10px;color:#666;">取消</a>
        </form>
    </section>
</div>

<script>
(function () {
    var f = document.getElementById('expiresForever'), i = document.getElementById('expiresAt');
    if (!f || !i) return;
    f.addEventListener('change', function () { i.disabled = f.checked; if (f.checked) i.value = ''; });
})();
</script>

<?php platform_layout_footer(); ?>
