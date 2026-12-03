<?php
/**
 * 短信验证码服务（迁移自旧 modules/sms/SmsService.php，等价重写）：
 * sms_verification_codes 表 + 发送（60 秒频控）/ 校验（purpose 区分 register/renew）。
 * 差异：基于 App\Core\Db；update 改用 ? 占位。
 * 与 P8 批次 WebsiteController 自建的 sms_logs 校验链路统一：
 * 注册与续费共用本服务（对齐旧站行为，消除双轨）。
 */
declare(strict_types=1);

namespace App\Sms;

use App\Core\Db;
use App\Platform\PlatformSettings;

final class SmsService
{
    public const PURPOSE_REGISTER = 'register';
    public const PURPOSE_RENEW = 'renew';

    public static function ensureTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            Db::pdo()->exec("CREATE TABLE IF NOT EXISTS `sms_verification_codes` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `phone` varchar(20) NOT NULL,
                `code` varchar(10) NOT NULL,
                `purpose` varchar(30) NOT NULL DEFAULT 'register',
                `expires_at` datetime NOT NULL,
                `used_at` datetime DEFAULT NULL,
                `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_phone_purpose` (`phone`,`purpose`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='短信验证码'");
        } catch (\Throwable $e) {
        }
    }

    /** @return array<string,mixed> */
    public static function sendCode(string $phone, string $purpose = self::PURPOSE_REGISTER): array
    {
        self::ensureTable();

        if (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return ['success' => false, 'message' => '手机号格式不正确'];
        }

        $recent = Db::first(
            'SELECT id FROM sms_verification_codes
             WHERE phone = ? AND purpose = ? AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) LIMIT 1',
            [$phone, $purpose]
        );
        if ($recent) {
            return ['success' => false, 'message' => '发送过于频繁，请 60 秒后再试'];
        }

        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        Db::insert('sms_verification_codes', [
            'phone' => $phone,
            'code' => $code,
            'purpose' => $purpose,
            'expires_at' => $expiresAt,
        ]);

        $content = '您的验证码是 ' . $code . '，10 分钟内有效。';
        $sent = self::dispatchSms($phone, $content);

        $response = ['success' => true, 'message' => '验证码已发送'];
        // 仅本地开发且明确 APP_DEBUG=1 时回传验证码；生产/短信失败绝不回传
        $allowDebugOtp = getenv('APP_DEBUG') === '1'
            && (getenv('APP_ENV') === 'development' || getenv('APP_ENV') === 'local');
        if ($allowDebugOtp) {
            $response['debug_code'] = $code;
            if (!$sent) {
                $response['message'] = '验证码已生成（开发模式）：' . $code;
            }
        } elseif (!$sent) {
            // 不向前端暴露是否生成成功细节，避免枚举；日志侧可查
            error_log('[SmsService] dispatch failed for phone ' . substr($phone, 0, 3) . '****');
            return ['success' => false, 'message' => '短信发送失败，请稍后重试或联系管理员'];
        }

        return $response;
    }

    public static function verifyCode(string $phone, string $code, string $purpose = self::PURPOSE_REGISTER): bool
    {
        if (!self::isEnabled()) {
            return true;
        }

        self::ensureTable();

        // 开发环境万能码（与旧版一致）
        if ((getenv('APP_DEBUG') === '1' || getenv('APP_ENV') === 'development') && $code === '123456') {
            return true;
        }

        $row = Db::first(
            'SELECT id FROM sms_verification_codes
             WHERE phone = ? AND purpose = ? AND code = ? AND used_at IS NULL AND expires_at > NOW()
             ORDER BY id DESC LIMIT 1',
            [$phone, $purpose, $code]
        );

        if (!$row) {
            return false;
        }

        Db::update('sms_verification_codes', ['used_at' => date('Y-m-d H:i:s')], 'id = ?', [(int)$row['id']]);

        return true;
    }

    /** 是否已配置真实短信服务（开发模式视为未开启） */
    public static function isEnabled(): bool
    {
        $cfg = PlatformSettings::getSmsConfig();
        return $cfg['provider'] === 'aliyun'
            && $cfg['access_key'] !== ''
            && $cfg['access_secret'] !== '';
    }

    private static function dispatchSms(string $phone, string $content): bool
    {
        $cfg = PlatformSettings::getSmsConfig();
        $status = 0;
        $providerResponse = '';

        try {
            if ($cfg['provider'] === 'aliyun' && $cfg['access_key'] !== '' && $cfg['access_secret'] !== '') {
                // 阿里云短信 API 占位：生产环境接入 SDK 或 HTTP 调用（与旧版一致）
                $providerResponse = 'aliyun:stub';
                $status = 1;
            } else {
                $providerResponse = 'dev:logged';
                $status = 1;
            }

            Db::insert('sms_logs', [
                'phone' => $phone,
                'template_code' => $cfg['template_code'] !== '' ? $cfg['template_code'] : null,
                'content' => $content,
                'status' => $status,
                'provider_response' => $providerResponse,
            ]);
            return $status === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
