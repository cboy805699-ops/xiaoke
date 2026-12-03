<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Platform\PlatformSettings;
use Plugin\mp\MpPlugin;

/**
 * 平台运维（迁移自旧 platform/pages/admin/ops.php + cloud_migrate.php）：
 *   index          五维巡检看板：到期/滞留订单/短信失败/待提现/PHP 错误日志（只读）；
 *   cloudMigrate   存量 uploads/ 文件分批迁移到云存储（进度存 platform_settings，可中断续传）。
 * 云上传函数（uploadToQiniu/uploadToTencent）经 MpPlugin::bootLegacyServices() 只读引入。
 */
final class OpsController
{
    public function index(Request $req): never
    {
        $expiringSoon = [];
        $expired = [];
        try {
            $expiringSoon = Db::select(
                'SELECT id, name, slug, expires_at, status FROM tenants
                 WHERE expires_at IS NOT NULL AND expires_at > NOW() AND expires_at <= DATE_ADD(NOW(), INTERVAL 7 DAY)
                 ORDER BY expires_at ASC LIMIT 30'
            );
            $expired = Db::select(
                'SELECT id, name, slug, expires_at, status FROM tenants
                 WHERE expires_at IS NOT NULL AND expires_at <= NOW()
                 ORDER BY expires_at DESC LIMIT 30'
            );
        } catch (\Throwable $e) {
        }

        $stuckOrders = [];
        $unpaidCount = 0;
        try {
            $unpaidCount = (int)Db::scalar(
                'SELECT COUNT(*) FROM orders WHERE pay_status = 0 AND created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)'
            );
            $stuckOrders = Db::select(
                'SELECT o.id, o.order_no, o.amount, o.created_at, o.pay_status, t.name AS tenant_name, t.slug
                 FROM orders o
                 LEFT JOIN tenants t ON t.id = o.tenant_id
                 WHERE o.pay_status = 0 AND o.created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)
                 ORDER BY o.created_at DESC LIMIT 20'
            );
        } catch (\Throwable $e) {
        }

        $smsFailCount = 0;
        $smsFails = [];
        try {
            $smsFailCount = (int)Db::scalar(
                'SELECT COUNT(*) FROM sms_logs WHERE status <> 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)'
            );
            $smsFails = Db::select(
                'SELECT id, phone, scene, status, provider_response, created_at
                 FROM sms_logs WHERE status <> 1
                 ORDER BY id DESC LIMIT 15'
            );
        } catch (\Throwable $e) {
        }

        $pendingWithdraw = 0;
        $withdrawRows = [];
        try {
            $pendingWithdraw = (int)Db::scalar(
                'SELECT COUNT(*) FROM commission_withdrawals WHERE status IN (0, 1)'
            );
            $withdrawRows = Db::select(
                'SELECT w.id, w.amount, w.status, w.created_at, w.tenant_id, t.name AS tenant_name, u.real_name
                 FROM commission_withdrawals w
                 LEFT JOIN tenants t ON t.id = w.tenant_id
                 LEFT JOIN users u ON u.id = w.user_id
                 WHERE w.status IN (0, 1)
                 ORDER BY w.id DESC LIMIT 20'
            );
        } catch (\Throwable $e) {
        }

        // PHP 错误日志（新框架 data/logs 或旧站 logs）
        $logDir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'logs';
        $errorLogPath = $logDir . DIRECTORY_SEPARATOR . 'php_errors.log';
        $altLog = $logDir . DIRECTORY_SEPARATOR . 'php-stderr.log';
        if (!is_file($errorLogPath) && is_file($altLog)) {
            $errorLogPath = $altLog;
        }
        $phpErrors = self::tailLog($errorLogPath, 35);
        $alertCount = count($expired) + count($expiringSoon) + ($unpaidCount > 0 ? 1 : 0)
            + ($smsFailCount > 0 ? 1 : 0) + ($pendingWithdraw > 0 ? 1 : 0) + (count($phpErrors) > 0 ? 1 : 0);

        Response::html(view('platform::ops', [
            'pageTitle' => '运维监控',
            'active' => 'ops',
            'alertCount' => $alertCount,
            'expiringSoon' => $expiringSoon,
            'expired' => $expired,
            'stuckOrders' => $stuckOrders,
            'unpaidCount' => $unpaidCount,
            'smsFailCount' => $smsFailCount,
            'smsFails' => $smsFails,
            'pendingWithdraw' => $pendingWithdraw,
            'withdrawRows' => $withdrawRows,
            'phpErrors' => $phpErrors,
            'errorLogPath' => $errorLogPath,
        ]));
    }

    public function cloudMigrate(Request $req): never
    {
        MpPlugin::bootLegacyServices(); // uploadToQiniu / uploadToTencent

        $migBatch = 20;
        $doneKey = 'cloud_migrate_done_keys';
        $failKey = 'cloud_migrate_fail_keys';

        $error = '';
        $success = '';
        $infoMsg = '';
        $cfg = PlatformSettings::getUploadConfig();
        $type = (string)($cfg['storage_type'] ?? STORAGE_TYPE_LOCAL);

        $doneMap = [];
        $failMap = [];
        if ($type === STORAGE_TYPE_QINIU || $type === STORAGE_TYPE_TENCENT) {
            foreach (array_filter(array_map('trim', explode("\n", (string)PlatformSettings::get($doneKey, '')))) as $k) {
                $doneMap[$k] = 1;
            }
            foreach (array_filter(array_map('trim', explode("\n", (string)PlatformSettings::get($failKey, '')))) as $k) {
                $failMap[$k] = 1;
            }
        }

        $uploadedThisRun = [];
        $failedThisRun = [];
        $remaining = 0;
        $criticalErr = '';

        if ($req->isPost() && $req->input('migrate_retry_fail') !== null
            && ($type === STORAGE_TYPE_QINIU || $type === STORAGE_TYPE_TENCENT)) {
            // 重置失败记录：把失败文件从完成表里移出，下批重试
            foreach (array_keys($failMap) as $rel) {
                unset($doneMap[$rel]);
            }
            $failMap = [];
            PlatformSettings::set($doneKey, implode("\n", array_keys($doneMap)));
            PlatformSettings::set($failKey, '');
            $infoMsg = '已重置失败记录，重新点击「执行一批」即可重试。';
        }

        if ($req->isPost() && $req->input('migrate_reset') !== null
            && ($type === STORAGE_TYPE_QINIU || $type === STORAGE_TYPE_TENCENT)) {
            $doneMap = [];
            $failMap = [];
            PlatformSettings::set($doneKey, '');
            PlatformSettings::set($failKey, '');
            $infoMsg = '已清空迁移记录，重新统计全部文件。';
        }

        if ($type !== STORAGE_TYPE_QINIU && $type !== STORAGE_TYPE_TENCENT) {
            $criticalErr = '当前不是云存储模式。请先在「上传设置」选择七牛云或腾讯云并保存配置。';
        } else {
            $uploadsDir = rtrim(UPLOAD_PATH, '/\\');
            if (!is_dir($uploadsDir)) {
                $criticalErr = '未找到 uploads 目录：' . $uploadsDir;
            } else {
                $all = self::collectFiles($uploadsDir);
                $pending = array_values(array_filter($all, fn($rel) => !isset($doneMap[$rel])));
                $remaining = count($pending);

                if ($req->isPost() && $req->input('migrate_run') !== null && $remaining > 0) {
                    @set_time_limit(120);
                    $budgetSec = 25; // 单批时间预算，避免大文件把请求拖到网关超时
                    $startTs = microtime(true);
                    $batch = array_slice($pending, 0, $migBatch);
                    foreach ($batch as $rel) {
                        if (microtime(true) - $startTs > $budgetSec) {
                            break;
                        }
                        $localPath = $uploadsDir . '/' . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                        if (!is_file($localPath)) {
                            // 文件已不存在（可能迁移中被删），标记完成避免死循环
                            $doneMap[$rel] = 1;
                            continue;
                        }
                        $cloudErr = '';
                        $url = null;
                        if ($type === STORAGE_TYPE_QINIU) {
                            $url = uploadToQiniu($localPath, $rel, $cfg, $cloudErr);
                        } elseif ($type === STORAGE_TYPE_TENCENT) {
                            $url = uploadToTencent($localPath, $rel, $cfg, $cloudErr);
                        }
                        if ($url) {
                            $doneMap[$rel] = 1;
                            unset($failMap[$rel]);
                            $uploadedThisRun[] = $rel . ' → ' . $url;
                        } else {
                            $failMap[$rel] = 1;
                            // 失败也记入完成表避免同一批反复卡住，失败清单单独展示以便排查后重试
                            $doneMap[$rel] = 1;
                            $failedThisRun[] = $rel . '：' . ($cloudErr !== '' ? $cloudErr : '未知错误');
                        }
                    }
                    PlatformSettings::set($doneKey, implode("\n", array_keys($doneMap)));
                    PlatformSettings::set($failKey, implode("\n", array_keys($failMap)));

                    $all = self::collectFiles($uploadsDir);
                    $remaining = count(array_filter($all, fn($rel) => !isset($doneMap[$rel])));
                }
            }
        }

        $totalDone = count($doneMap);
        $totalFail = count($failMap);
        $finished = ($criticalErr === '' && $remaining === 0);
        $percent = ($totalDone + $remaining) > 0 ? (int)round($totalDone * 100 / ($totalDone + $remaining)) : 100;

        Response::html(view('platform::cloud_migrate', [
            'pageTitle' => '存量文件迁移',
            'active' => 'ops',
            'error' => $error,
            'success' => $success,
            'infoMsg' => $infoMsg,
            'criticalErr' => $criticalErr,
            'uploadedThisRun' => $uploadedThisRun,
            'failedThisRun' => $failedThisRun,
            'storageType' => $type,
            'remaining' => $remaining,
            'totalDone' => $totalDone,
            'totalFail' => $totalFail,
            'failMap' => $failMap,
            'finished' => $finished,
            'percent' => $percent,
            'migBatch' => $migBatch,
            'csrfField' => Csrf::field(),
        ]));
    }

    /** 递归扫描 uploads/ 返回相对路径列表（相对 uploads，/ 分隔，跳过 index.html 与隐藏文件） */
    private static function collectFiles(string $uploadsDir): array
    {
        $files = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($uploadsDir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $base = $f->getBasename();
            if ($base === '' || $base[0] === '.') {
                continue;
            }
            if (strtolower($base) === 'index.html' || strtolower($base) === 'index.htm') {
                continue;
            }
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($uploadsDir)));
            $rel = ltrim($rel, '/');
            if ($rel !== '') {
                $files[] = $rel;
            }
        }
        sort($files);
        return $files;
    }

    /** @return list<string> */
    private static function tailLog(string $path, int $maxLines = 40): array
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return [];
        }
        $lines = @file($path, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines) || $lines === []) {
            return [];
        }
        $slice = array_slice($lines, -$maxLines);
        return array_values(array_filter(array_map('strval', $slice), static fn($l) => trim($l) !== ''));
    }
}
