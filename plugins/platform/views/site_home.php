<?php
/**
 * 官网首页（迁移自旧 platform/pages/website/home.php）：
 * 顶部宣传 + 平台数据（学生总数）+ 入驻机构墙（最多 48 家，status 1/2）+ 注册引导。
 * 变量：$pageTitle, $tenants, $studentTotal
 */
require __DIR__ . '/_site.php';
site_header($pageTitle);
?>
<section style="background:linear-gradient(135deg,#1cc88a 0%,#13855c 100%);color:#fff;">
    <div style="max-width:1080px;margin:0 auto;padding:64px 20px;text-align:center;">
        <h1 style="margin:0 0 16px;font-size:36px;">教培机构的课程销售与教务管理系统</h1>
        <p style="margin:0 0 28px;font-size:17px;opacity:.9;">招生获客 · 课耗结算 · 分销裂变 · 多校区管理，一站搞定</p>
        <a href="/v2.php?_r=platform/site/register"
           style="display:inline-block;background:#fff;color:#13855c;padding:12px 36px;border-radius:6px;font-size:16px;font-weight:bold;text-decoration:none;">免费试用 14 天</a>
    </div>
</section>

<section style="max-width:1080px;margin:0 auto;padding:40px 20px 8px;">
    <div style="display:flex;gap:20px;flex-wrap:wrap;text-align:center;">
        <div style="flex:1;min-width:200px;background:#f4f6f9;border-radius:8px;padding:24px;">
            <div style="font-size:28px;font-weight:bold;color:#1cc88a;"><?= number_format((float)$studentTotal) ?></div>
            <div style="font-size:13px;color:#6b7a8c;margin-top:6px;">平台在管学员</div>
        </div>
        <div style="flex:1;min-width:200px;background:#f4f6f9;border-radius:8px;padding:24px;">
            <div style="font-size:28px;font-weight:bold;color:#4e73df;"><?= count($tenants) ?>+</div>
            <div style="font-size:13px;color:#6b7a8c;margin-top:6px;">入驻培训机构</div>
        </div>
        <div style="flex:1;min-width:200px;background:#f4f6f9;border-radius:8px;padding:24px;">
            <div style="font-size:28px;font-weight:bold;color:#f6c23e;">14 天</div>
            <div style="font-size:13px;color:#6b7a8c;margin-top:6px;">全功能免费试用</div>
        </div>
    </div>
</section>

<section style="max-width:1080px;margin:0 auto;padding:40px 20px 16px;">
    <h2 style="font-size:22px;margin:0 0 6px;">入驻机构</h2>
    <p style="margin:0 0 20px;color:#6b7a8c;font-size:13px;">以下机构正在使用销课云开展教学与教务管理</p>
    <?php if (!$tenants): ?>
    <div style="background:#f4f6f9;border-radius:8px;padding:32px;text-align:center;color:#6b7a8c;font-size:14px;">
        暂无展示机构，<a href="/v2.php?_r=platform/site/register" style="color:#1cc88a;text-decoration:none;">立即注册入驻 →</a>
    </div>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px;">
        <?php foreach ($tenants as $t): ?>
        <div style="border:1px solid #e3e8ee;border-radius:8px;padding:16px;">
            <div style="display:flex;justify-content:space-between;align-items:center;">
                <strong style="font-size:15px;"><?= e($t['name']) ?></strong>
                <?php if ((int)$t['status'] === 2): ?>
                <span style="font-size:11px;color:#f6c23e;background:#fdf6e3;padding:2px 8px;border-radius:10px;">试用中</span>
                <?php else: ?>
                <span style="font-size:11px;color:#1cc88a;background:#eafaf3;padding:2px 8px;border-radius:10px;">正式</span>
                <?php endif; ?>
            </div>
            <div style="margin-top:10px;font-size:12px;color:#6b7a8c;">
                <?= e((string)($t['plan_name'] ?? '基础版')) ?> · <?= (int)$t['campus_count'] ?> 个校区
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<section style="max-width:1080px;margin:0 auto;padding:32px 20px;text-align:center;">
    <h2 style="font-size:22px;margin:0 0 12px;">现在开通，立享 14 天全功能试用</h2>
    <p style="color:#6b7a8c;font-size:14px;margin:0 0 20px;">无需绑卡，注册即可使用全部功能</p>
    <a href="/v2.php?_r=platform/site/register"
       style="display:inline-block;background:#1cc88a;color:#fff;padding:12px 36px;border-radius:6px;font-size:16px;font-weight:bold;text-decoration:none;">立即注册</a>
    <a href="/v2.php?_r=platform/site/pricing"
       style="display:inline-block;border:1px solid #1cc88a;color:#1cc88a;padding:12px 36px;border-radius:6px;font-size:16px;text-decoration:none;margin-left:12px;">查看价格</a>
</section>
<?php site_footer();
