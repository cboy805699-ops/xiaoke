<?php
/**
 * 平台全局配置（迁移自旧 modules/platform/PlatformSettings.php，等价重写）：
 * platform_settings KV 表 + 支付/短信/上传配置读取。
 * 差异：基于 App\Core\Db（共用旧站 PDO 连接，事务互通）。
 */
declare(strict_types=1);

namespace App\Platform;

use App\Core\Db;

final class PlatformSettings
{
    public static function ensureTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            Db::pdo()->exec(
                "CREATE TABLE IF NOT EXISTS `platform_settings` (
                  `setting_key` varchar(100) NOT NULL,
                  `setting_value` mediumtext,
                  PRIMARY KEY (`setting_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='平台全局配置'"
            );
        } catch (\Throwable $e) {
            // ignore
        }
        // 兼容旧 upload_settings：补七牛区域字段（仅兜底迁移用）
        try {
            if (self::tableHasColumn('upload_settings', 'storage_type')
                && !self::tableHasColumn('upload_settings', 'qiniu_region')) {
                Db::pdo()->exec(
                    "ALTER TABLE `upload_settings`
                     ADD COLUMN `qiniu_region` varchar(20) DEFAULT 'z0' COMMENT '七牛存储区域' AFTER `qiniu_domain`"
                );
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::ensureTable();
        try {
            $row = Db::first(
                'SELECT setting_value FROM platform_settings WHERE setting_key = ?',
                [$key]
            );
            return $row ? $row['setting_value'] : $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public static function set(string $key, mixed $value): void
    {
        self::ensureTable();
        // 不用带 tenant 作用域的 update，避免 0 行更新导致“保存不起效”
        Db::execute(
            "INSERT INTO `platform_settings` (`setting_key`, `setting_value`)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)",
            [$key, (string)$value]
        );
    }

    /** @return array<string,string> */
    public static function getPaymentConfig(): array
    {
        return [
            'wechat_appid' => (string)self::get('wechat_pay_appid', ''),
            'wechat_mchid' => (string)self::get('wechat_pay_mchid', ''),
            'wechat_key' => (string)self::get('wechat_pay_key', ''),
            'wechat_notify_url' => (string)self::get('wechat_pay_notify_url', ''),
            'alipay_app_id' => (string)self::get('alipay_app_id', ''),
            'alipay_private_key' => (string)self::get('alipay_private_key', ''),
            'alipay_public_key' => (string)self::get('alipay_public_key', ''),
            'alipay_notify_url' => (string)self::get('alipay_notify_url', ''),
        ];
    }

    /** @return array<string,string> */
    public static function getSmsConfig(): array
    {
        return [
            'provider' => (string)self::get('sms_provider', 'dev'),
            'access_key' => (string)self::get('sms_access_key', ''),
            'access_secret' => (string)self::get('sms_access_secret', ''),
            'sign_name' => (string)self::get('sms_sign_name', ''),
            'template_code' => (string)self::get('sms_template_code', ''),
        ];
    }

    /** 全平台统一上传存储配置（不按机构拆分） */
    public static function getUploadConfig(): array
    {
        $type = (string)self::get('upload_storage_type', '');
        if ($type === '') {
            // 兼容旧租户表：取任意一条有配置的记录做迁移兜底
            try {
                $legacy = Db::first('SELECT * FROM upload_settings ORDER BY id ASC LIMIT 1');
                if ($legacy) {
                    return [
                        'storage_type' => (string)($legacy['storage_type'] ?? 'local'),
                        'qiniu_access_key' => (string)($legacy['qiniu_access_key'] ?? ''),
                        'qiniu_secret_key' => (string)($legacy['qiniu_secret_key'] ?? ''),
                        'qiniu_bucket' => (string)($legacy['qiniu_bucket'] ?? ''),
                        'qiniu_domain' => (string)($legacy['qiniu_domain'] ?? ''),
                        'qiniu_region' => (string)($legacy['qiniu_region'] ?? 'z0'),
                        'tencent_secret_id' => (string)($legacy['tencent_secret_id'] ?? ''),
                        'tencent_secret_key' => (string)($legacy['tencent_secret_key'] ?? ''),
                        'tencent_bucket' => (string)($legacy['tencent_bucket'] ?? ''),
                        'tencent_region' => (string)($legacy['tencent_region'] ?? ''),
                        'tencent_domain' => (string)($legacy['tencent_domain'] ?? ''),
                    ];
                }
            } catch (\Throwable $e) {
            }
            return ['storage_type' => defined('STORAGE_TYPE_LOCAL') ? STORAGE_TYPE_LOCAL : 'local'];
        }

        return [
            'storage_type' => $type,
            'qiniu_access_key' => (string)self::get('upload_qiniu_access_key', ''),
            'qiniu_secret_key' => (string)self::get('upload_qiniu_secret_key', ''),
            'qiniu_bucket' => (string)self::get('upload_qiniu_bucket', ''),
            'qiniu_domain' => (string)self::get('upload_qiniu_domain', ''),
            'qiniu_region' => (string)self::get('upload_qiniu_region', 'z0'),
            'tencent_secret_id' => (string)self::get('upload_tencent_secret_id', ''),
            'tencent_secret_key' => (string)self::get('upload_tencent_secret_key', ''),
            'tencent_bucket' => (string)self::get('upload_tencent_bucket', ''),
            'tencent_region' => (string)self::get('upload_tencent_region', ''),
            'tencent_domain' => (string)self::get('upload_tencent_domain', ''),
        ];
    }

    public static function setUploadConfig(array $data): void
    {
        $map = [
            'storage_type' => 'upload_storage_type',
            'qiniu_access_key' => 'upload_qiniu_access_key',
            'qiniu_secret_key' => 'upload_qiniu_secret_key',
            'qiniu_bucket' => 'upload_qiniu_bucket',
            'qiniu_domain' => 'upload_qiniu_domain',
            'qiniu_region' => 'upload_qiniu_region',
            'tencent_secret_id' => 'upload_tencent_secret_id',
            'tencent_secret_key' => 'upload_tencent_secret_key',
            'tencent_bucket' => 'upload_tencent_bucket',
            'tencent_region' => 'upload_tencent_region',
            'tencent_domain' => 'upload_tencent_domain',
        ];
        foreach ($map as $field => $key) {
            if (array_key_exists($field, $data)) {
                self::set($key, (string)$data[$field]);
            }
        }
    }

    private static function tableHasColumn(string $table, string $column): bool
    {
        $row = Db::first(
            'SELECT COUNT(*) AS n FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );
        return (int)($row['n'] ?? 0) > 0;
    }
}
