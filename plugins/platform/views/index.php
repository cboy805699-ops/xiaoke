<?php include __DIR__ . '/_layout.php'; platform_layout_header($pageTitle, $active); ?>

<p style="color:#666;">欢迎回来，<?= e((string)\App\Auth\Session::get('platform_admin_name', '管理员')) ?>。以下是平台运营数据概览。</p>

<div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:24px;">
    <?php
    $cards = [
        ['租户机构', $tenantCount, $activeTenants . ' 个正常运营', '#1cc88a'],
        ['套餐版本', $planCount, '', '#4e73df'],
        ['功能模块', $featureCount, '', '#8b5cf6'],
        ['注册用户', $userCount, '', '#f6a04d'],
    ];
    foreach ($cards as [$label, $num, $meta, $color]): ?>
    <div style="flex:1;min-width:180px;background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;border-top:4px solid <?= $color ?>;">
        <div style="font-size:30px;font-weight:700;"><?= (int)$num ?></div>
        <div style="color:#666;font-size:13px;"><?= e($label) ?></div>
        <?php if ($meta !== ''): ?><div style="color:#999;font-size:12px;margin-top:4px;"><?= e($meta) ?></div><?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<div style="display:flex;gap:16px;flex-wrap:wrap;">
    <div style="flex:1;min-width:300px;background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;">
        <h2 style="margin:0 0 12px;font-size:15px;">快捷操作</h2>
        <?php
        // 未迁移的页面暂指旧站（切流期旧入口继续可用）；批次推进后改为新路由
        $quick = [
            ['运维监控', '/index.php?app=platform&action=platform_ops'],
            ['管理租户', '/index.php?app=platform&action=platform_tenants'],
            ['订单管理', '/index.php?app=platform&action=platform_orders'],
            ['编辑套餐', '/index.php?app=platform&action=platform_plans'],
            ['发布公告', '/index.php?app=platform&action=platform_notices'],
            ['支付配置', '/index.php?app=platform&action=platform_settings'],
        ];
        foreach ($quick as [$label, $href]): ?>
        <a href="<?= e($href) ?>" style="display:inline-block;margin:4px 8px 4px 0;padding:8px 14px;background:#f4f6f9;border:1px solid #e3e8ee;border-radius:6px;color:#4e73df;text-decoration:none;font-size:13px;"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <div style="flex:1;min-width:300px;background:#fff;border:1px solid #e3e8ee;border-radius:8px;padding:18px;">
        <h2 style="margin:0 0 12px;font-size:15px;">常用链接</h2>
        <ul style="margin:0;padding-left:18px;line-height:2;font-size:13px;">
            <li><a href="<?= e(\App\Tenant\TenantResolver::legacyUrl('login')) ?>" target="_blank" rel="noopener">进入演示机构后台</a></li>
            <li><a href="<?= e(\App\Tenant\TenantResolver::legacyUrl('saas_home')) ?>" target="_blank" rel="noopener">访问 SaaS 官网</a></li>
        </ul>
    </div>
</div>

<?php platform_layout_footer(); ?>
