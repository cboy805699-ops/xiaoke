<?php
/**
 * 平台后台布局（迁移自旧 platform/templates/admin_header.php + admin_footer.php）：
 * 朴素内联样式版（与 referral/points 等插件视图一致；旧版 platform.css 样式随 UI 重构统一处理）。
 * 用法：视图内 include 本文件后调用 platform_layout_header($title, $active) … platform_layout_footer()。
 */
if (!function_exists('platform_layout_header')) {
    /**
     * @param string $title  页面标题
     * @param string $active 当前导航 path（PlatformPlugin::NAV 的 path）
     */
    function platform_layout_header(string $title, string $active = ''): void
    {
        $nav = \Plugin\platform\PlatformPlugin::NAV;
        $adminName = (string)(\App\Auth\Session::get('platform_admin_name') ?: '管理员');
        ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title) ?> - 销课云平台管理</title>
</head>
<body style="margin:0;font-family:'Microsoft YaHei',sans-serif;background:#f4f6f9;color:#2e3a4d;">
<div style="display:flex;min-height:100vh;">
    <aside style="width:210px;background:#2c3e50;color:#cfd8e3;padding:18px 0;flex-shrink:0;">
        <div style="padding:0 18px 16px;border-bottom:1px solid #3d5166;">
            <strong style="font-size:17px;color:#fff;">销课云</strong>
            <div style="font-size:12px;opacity:.75;">平台管理</div>
        </div>
        <nav style="padding:12px 0;">
            <?php foreach ($nav as $item): ?>
            <a href="/v2.php?_r=platform/<?= e($item['path']) ?>"
               style="display:block;padding:10px 18px;color:<?= $active === $item['path'] ? '#fff;background:#1cc88a;' : '#cfd8e3' ?>;text-decoration:none;font-size:14px;"><?= e($item['label']) ?></a>
            <?php endforeach; ?>
            <div style="margin:12px 18px 4px;padding-top:10px;border-top:1px solid #3d5166;font-size:12px;opacity:.6;">快捷入口</div>
            <a href="/v2.php?_r=platform/site/home" style="display:block;padding:10px 18px;color:#cfd8e3;text-decoration:none;font-size:14px;">官网首页</a>
            <a href="<?= e(\App\Tenant\TenantResolver::legacyUrl('login')) ?>" target="_blank" rel="noopener" style="display:block;padding:10px 18px;color:#cfd8e3;text-decoration:none;font-size:14px;">机构后台</a>
        </nav>
        <div style="position:fixed;bottom:0;width:210px;padding:12px 18px;border-top:1px solid #3d5166;font-size:13px;">
            <span style="display:inline-block;width:26px;height:26px;line-height:26px;text-align:center;border-radius:50%;background:#1cc88a;color:#fff;font-size:12px;"><?= e(mb_substr($adminName, 0, 1)) ?></span>
            <?= e($adminName) ?>
        </div>
    </aside>
    <div style="flex:1;display:flex;flex-direction:column;min-width:0;">
        <header style="background:#fff;padding:14px 24px;border-bottom:1px solid #e3e8ee;display:flex;justify-content:space-between;align-items:center;">
            <h1 style="margin:0;font-size:18px;"><?= e($title) ?></h1>
            <div>
                <a href="/v2.php?_r=platform/site/home" style="margin-right:16px;color:#4e73df;text-decoration:none;font-size:13px;">官网 ↗</a>
                <a href="/v2.php?_r=platform/logout" style="color:#e74a3b;text-decoration:none;font-size:13px;">退出</a>
            </div>
        </header>
        <main style="padding:24px;flex:1;">
        <?php
    }

    function platform_layout_footer(): void
    {
        ?>
        </main>
    </div>
</div>
</body>
</html>
        <?php
    }
}
