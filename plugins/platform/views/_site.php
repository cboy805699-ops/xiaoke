<?php
/**
 * SaaS 官网公开布局（迁移自旧 platform/templates/site_header.php + site_footer.php 的朴素等价版）：
 * 用法：视图内 include 本文件后调用 site_header($title) … site_footer()。
 * 官网不依赖登录态，与平台后台布局（_layout.php）完全独立。
 */
if (!function_exists('site_header')) {
    function site_header(string $title): void
    {
        ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title) ?> - 销课教学管理系统</title>
</head>
<body style="margin:0;font-family:'Microsoft YaHei',sans-serif;background:#fff;color:#2e3a4d;">
<header style="background:#fff;border-bottom:1px solid #e3e8ee;">
    <div style="max-width:1080px;margin:0 auto;padding:14px 20px;display:flex;justify-content:space-between;align-items:center;">
        <a href="/v2.php?_r=platform/site/home" style="font-size:20px;font-weight:bold;color:#1cc88a;text-decoration:none;">销课云</a>
        <nav style="display:flex;gap:22px;font-size:14px;">
            <a href="/v2.php?_r=platform/site/home" style="color:#2e3a4d;text-decoration:none;">首页</a>
            <a href="/v2.php?_r=platform/site/features" style="color:#2e3a4d;text-decoration:none;">功能</a>
            <a href="/v2.php?_r=platform/site/pricing" style="color:#2e3a4d;text-decoration:none;">价格</a>
            <a href="/v2.php?_r=platform/site/help" style="color:#2e3a4d;text-decoration:none;">帮助</a>
            <a href="/v2.php?_r=platform/site/faq" style="color:#2e3a4d;text-decoration:none;">FAQ</a>
        </nav>
        <a href="/v2.php?_r=platform/site/register" style="background:#1cc88a;color:#fff;padding:8px 18px;border-radius:4px;text-decoration:none;font-size:14px;">免费开通</a>
    </div>
</header>
        <?php
    }

    function site_footer(): void
    {
        ?>
<footer style="background:#2c3e50;color:#9aa8b6;margin-top:48px;">
    <div style="max-width:1080px;margin:0 auto;padding:24px 20px;font-size:13px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:12px;">
        <div>© 销课云 · 教培机构课程销售与教务管理系统</div>
        <div>
            <a href="/v2.php?_r=platform/site/register" style="color:#cfd8e3;text-decoration:none;margin-right:16px;">机构注册</a>
            <a href="<?= e(\App\Tenant\TenantResolver::legacyUrl('login')) ?>" style="color:#cfd8e3;text-decoration:none;">机构登录</a>
        </div>
    </div>
</footer>
</body>
</html>
        <?php
    }
}
