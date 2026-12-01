<?php
/**
 * 官网 FAQ（迁移自旧 platform/pages/website/faq.php）：静态问答列表。
 * 变量：$pageTitle
 */
require __DIR__ . '/_site.php';
site_header($pageTitle);
$faqs = [
    ['q' => '销课云是什么？', 'a' => '面向中小学课外培训、艺术、体育、托管等教培机构的一体化管理系统，覆盖招生、收费、排课、教务、分销全流程。'],
    ['q' => '数据安全如何保障？', 'a' => '每个机构数据独立隔离，账号密码加密存储，支持按角色与校区精细授权，敏感操作留有审计日志。'],
    ['q' => '可以免费试用吗？', 'a' => '可以。注册即享 14 天全功能试用，无需绑定支付方式，试用期内可使用全部功能与数据。'],
    ['q' => '支持多校区吗？', 'a' => '支持。开通分校功能的套餐可创建多个分校，各校区学员、班级、收支独立核算，总部可汇总查看。'],
    ['q' => '学员如何续费？', 'a' => '学员课时不足时系统自动提示，教务可在学员详情发起续费并生成订单，支持现金、微信、支付宝等多种方式登记。'],
    ['q' => '佣金提现多久到账？', 'a' => '推广员提交提现申请后由机构审核，审核通过并打款后佣金到账，具体周期以机构设置为准。'],
    ['q' => '如何升级或更换套餐？', 'a' => '联系平台客服即可升级套餐，学员与教师上限即时生效，已产生的数据与配置不受影响。'],
];
?>
<section style="max-width:820px;margin:0 auto;padding:48px 20px;">
    <h1 style="text-align:center;font-size:28px;margin:0 0 8px;"><?= e($pageTitle) ?></h1>
    <p style="text-align:center;color:#6b7a8c;margin:0 0 32px;">关于销课云，你想知道的都在这里</p>
    <?php foreach ($faqs as $f): ?>
    <div style="border-bottom:1px solid #e3e8ee;padding:18px 4px;">
        <h2 style="margin:0 0 8px;font-size:16px;color:#13855c;"><?= e($f['q']) ?></h2>
        <p style="margin:0;font-size:14px;color:#4a5866;line-height:1.8;"><?= e($f['a']) ?></p>
    </div>
    <?php endforeach; ?>
    <div style="text-align:center;margin-top:32px;">
        <a href="/v2.php?_r=platform/site/register"
           style="display:inline-block;background:#1cc88a;color:#fff;padding:12px 36px;border-radius:6px;font-size:16px;font-weight:bold;text-decoration:none;">免费试用 14 天</a>
    </div>
</section>
<?php site_footer();
