<?php
/**
 * 官网功能页（迁移自旧 platform/pages/website/features.php）：
 * 静态功能展示（六大模块），内容与旧版文案一致。
 * 变量：$pageTitle
 */
require __DIR__ . '/_site.php';
site_header($pageTitle);
$features = [
    ['icon' => '🎓', 'title' => '学员管理', 'desc' => '学员档案、报读课程、课时余额一目了然，支持批量导入与跟进记录。'],
    ['icon' => '📅', 'title' => '排课与签到', 'desc' => '班级排课、冲突检测、扫码签到点名，课耗自动结算。'],
    ['icon' => '💰', 'title' => '收费与订单', 'desc' => '报名收费、续费提醒、退费处理，订单流水清晰可查。'],
    ['icon' => '📣', 'title' => '分销裂变', 'desc' => '推广员体系 + 推荐佣金，老带新自动结算，助力招生增长。'],
    ['icon' => '🏫', 'title' => '多校区管理', 'desc' => '总校分校数据隔离与汇总，角色权限按校区精细控制。'],
    ['icon' => '📊', 'title' => '数据报表', 'desc' => '营收、课耗、续费率、教师课时报表，经营状况实时掌握。'],
];
?>
<section style="max-width:1080px;margin:0 auto;padding:48px 20px;">
    <h1 style="text-align:center;font-size:28px;margin:0 0 8px;"><?= e($pageTitle) ?></h1>
    <p style="text-align:center;color:#6b7a8c;margin:0 0 36px;">覆盖教培机构招生、教学、教务、经营全流程</p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:20px;">
        <?php foreach ($features as $f): ?>
        <div style="border:1px solid #e3e8ee;border-radius:10px;padding:24px;">
            <div style="font-size:28px;"><?= $f['icon'] ?></div>
            <h2 style="margin:10px 0 8px;font-size:17px;"><?= e($f['title']) ?></h2>
            <p style="margin:0;font-size:14px;color:#6b7a8c;line-height:1.7;"><?= e($f['desc']) ?></p>
        </div>
        <?php endforeach; ?>
    </div>
    <div style="text-align:center;margin-top:36px;">
        <a href="/v2.php?_r=platform/site/register"
           style="display:inline-block;background:#1cc88a;color:#fff;padding:12px 36px;border-radius:6px;font-size:16px;font-weight:bold;text-decoration:none;">免费试用全部功能</a>
    </div>
</section>
<?php site_footer();
