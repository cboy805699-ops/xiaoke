<?php
/**
 * 租户到期提醒定时任务（迁移自旧 platform/cron/expiry_notify.php）。
 * 建议 crontab: 0 9 * * * php /path/to/xiaoke1/tools/expiry_notify.php
 *
 * 差异：基于新框架 Db（App::boot 加载旧 config/db 与租户上下文），仅 CLI；
 *       到期前 7/3/1 天向机构 owner 手机号写 sms_logs（与旧版一致，真实短信网关随短信域接入）。
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

require_once dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

App\Core\App::boot(dirname(__DIR__));

use App\Core\Db;

$notifyDays = [7, 3, 1];
$sent = 0;

foreach ($notifyDays as $days) {
    $targetDate = date('Y-m-d', strtotime("+{$days} days"));
    $tenants = Db::select(
        'SELECT t.*, pu.phone AS owner_phone
         FROM tenants t
         LEFT JOIN platform_users pu ON pu.id = t.owner_platform_user_id
         WHERE t.status IN (1,2)
           AND DATE(t.expires_at) = ?',
        [$targetDate]
    );

    foreach ($tenants as $tenant) {
        $phone = (string)($tenant['owner_phone'] ?? '');
        if ($phone === '') {
            continue;
        }
        $content = "【销课SaaS】您的机构「{$tenant['name']}」将于 {$days} 天后（{$targetDate}）到期，请及时续费。";
        try {
            Db::insert('sms_logs', [
                'phone' => $phone,
                'content' => $content,
                'status' => 1,
                'provider_response' => 'expiry_notify',
            ]);
            $sent++;
        } catch (\Throwable $e) {
        }
    }
}

echo date('Y-m-d H:i:s') . " expiry_notify done, sent={$sent}\n";
