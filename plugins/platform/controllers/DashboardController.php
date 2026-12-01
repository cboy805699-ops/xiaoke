<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Core\Db;
use App\Core\Response;

/** 平台概览仪表盘（迁移自旧 platform/pages/admin/index.php：4 个 COUNT + 快捷入口） */
final class DashboardController
{
    public function index(): never
    {
        $tenantCount = (int)Db::scalar('SELECT COUNT(*) FROM tenants');
        $activeTenants = (int)Db::scalar('SELECT COUNT(*) FROM tenants WHERE status = 1');
        $planCount = (int)Db::scalar('SELECT COUNT(*) FROM plans');
        $featureCount = (int)Db::scalar('SELECT COUNT(*) FROM features');
        $userCount = (int)Db::scalar('SELECT COUNT(*) FROM platform_users');

        Response::html(view('platform::index', [
            'pageTitle' => '平台概览',
            'active' => 'index',
            'tenantCount' => $tenantCount,
            'activeTenants' => $activeTenants,
            'planCount' => $planCount,
            'featureCount' => $featureCount,
            'userCount' => $userCount,
        ]));
    }
}
