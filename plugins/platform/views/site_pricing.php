<?php
/**
 * 官网价格页（迁移自旧 platform/pages/website/pricing.php）：
 * 按 plans（status=1，sort_order）渲染价格卡，与注册页套餐一致。
 * 变量：$pageTitle, $plans
 */
require __DIR__ . '/_site.php';
site_header($pageTitle);
?>
<section style="max-width:1080px;margin:0 auto;padding:48px 20px;">
    <h1 style="text-align:center;font-size:28px;margin:0 0 8px;"><?= e($pageTitle) ?></h1>
    <p style="text-align:center;color:#6b7a8c;margin:0 0 36px;">所有套餐均含 14 天免费试用，随时可升级</p>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:20px;">
        <?php foreach ($plans as $p): ?>
        <div style="border:1px solid #e3e8ee;border-radius:10px;padding:28px;display:flex;flex-direction:column;">
            <h2 style="margin:0 0 6px;font-size:20px;color:#1cc88a;"><?= e($p['name']) ?></h2>
            <div style="margin-bottom:18px;">
                <div><span style="font-size:32px;font-weight:bold;">¥<?= (int)$p['price_monthly'] ?></span><span style="font-size:13px;color:#6b7a8c;">/月</span></div>
                <div style="font-size:13px;color:#6b7a8c;margin-top:4px;">年付 ¥<?= (int)$p['price_yearly'] ?>/年（约合 ¥<?= round((float)$p['price_yearly'] / 12) ?>/月）</div>
            </div>
            <ul style="list-style:none;margin:0 0 22px;padding:0;font-size:14px;line-height:2.1;color:#4a5866;">
                <li>✓ 学员上限 <?= (int)$p['max_students'] ?> 人</li>
                <li>✓ 教师上限 <?= (int)$p['max_teachers'] ?> 人</li>
                <li>✓ <?= (int)($p['allow_branches'] ?? 0) === 1 ? '支持 ' . (int)$p['max_branches'] . ' 个分校' : '单校区' ?></li>
                <?php if (!empty($p['description'])): ?>
                <li style="color:#6b7a8c;font-size:13px;"><?= e($p['description']) ?></li>
                <?php endif; ?>
            </ul>
            <a href="/v2.php?_r=platform/site/register&plan=<?= e($p['code']) ?>"
               style="margin-top:auto;display:block;text-align:center;background:#1cc88a;color:#fff;padding:10px;border-radius:6px;text-decoration:none;font-weight:bold;">开通 <?= e($p['name']) ?></a>
        </div>
        <?php endforeach; ?>
        <?php if (!$plans): ?>
        <div style="background:#f4f6f9;border-radius:8px;padding:32px;text-align:center;color:#6b7a8c;">
            套餐暂未开放，请稍后再试或联系我们。
        </div>
        <?php endif; ?>
    </div>
</section>
<?php site_footer();
