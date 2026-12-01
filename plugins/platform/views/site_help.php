<?php
/**
 * 官网帮助中心（迁移自旧 platform/pages/website/help.php）：
 * 常见自助操作指引（静态内容）。
 * 变量：$pageTitle
 */
require __DIR__ . '/_site.php';
site_header($pageTitle);
$helps = [
    ['q' => '如何开通机构账号？', 'a' => '在注册页填写手机号、机构名称并选择套餐，提交后系统自动创建机构与教务管理员账号，手机号即登录名，试用期 14 天。'],
    ['q' => '忘记密码怎么办？', 'a' => '请联系平台客服或机构超管在「系统设置 → 账号管理」中重置密码。'],
    ['q' => '如何添加教师和教务人员？', 'a' => '机构超管登录后在「系统设置 → 账号管理」新增账号并分配角色，各角色可操作的功能由所属用户组权限决定。'],
    ['q' => '如何创建班级与排课？', 'a' => '先在「课程管理」建课程，再到「班级管理」按课程建班并安排上课时间，学员报读后即可排入班级签到点名。'],
    ['q' => '分销佣金如何结算？', 'a' => '推广员通过专属二维码或链接带来注册与缴费后，佣金按规则计入余额；推广员可在「我的佣金」申请提现，机构审核后打款。'],
    ['q' => '试用期结束会怎样？', 'a' => '试用到期后机构数据保留但无法新增操作，可在官网续费或联系客服开通正式套餐，数据不受影响。'],
];
?>
<section style="max-width:820px;margin:0 auto;padding:48px 20px;">
    <h1 style="text-align:center;font-size:28px;margin:0 0 8px;"><?= e($pageTitle) ?></h1>
    <p style="text-align:center;color:#6b7a8c;margin:0 0 32px;">常见操作指引与问题解答</p>
    <?php foreach ($helps as $h): ?>
    <div style="border-bottom:1px solid #e3e8ee;padding:18px 4px;">
        <h2 style="margin:0 0 8px;font-size:16px;color:#13855c;"><?= e($h['q']) ?></h2>
        <p style="margin:0;font-size:14px;color:#4a5866;line-height:1.8;"><?= e($h['a']) ?></p>
    </div>
    <?php endforeach; ?>
    <div style="text-align:center;margin-top:32px;color:#6b7a8c;font-size:14px;">
        没有找到答案？<a href="/v2.php?_r=platform/site/faq" style="color:#1cc88a;text-decoration:none;">查看常见问题</a>
        或 <a href="/v2.php?_r=platform/site/register" style="color:#1cc88a;text-decoration:none;">注册后联系在线客服</a>
    </div>
</section>
<?php site_footer();
