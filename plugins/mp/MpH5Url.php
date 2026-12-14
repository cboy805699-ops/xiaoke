<?php

declare(strict_types=1);

namespace Plugin\mp;

use App\Core\Db;
use App\Tenant\TenantResolver;

/**
 * 黑D：小程序 H5 地址可配置（租户设置 mp_h5_base_url）。
 *
 * 旧 getTenantPayload 用 SITE_URL 常量拼 h5LoginUrl（旧项目 config 只读），
 * 本服务在 mp/tenant/info 响应前按租户配置重写 H5 地址前缀：
 *  - 未配置 → 原样返回（回落站点默认，与旧版一致）；
 *  - 已配置 → h5LoginUrl 换前缀重拼（拼接格式与旧 MiniProgramService 一致），
 *    h5QrUrl 若存在则按新地址重新生成（复刻旧 buildH5QrDataUri：优先 base64，失败回落 qrserver URL）。
 */
final class MpH5Url
{
    /** 按租户 id 读配置（白R3-1：payload 按 ?tenant= slug 归属，不得用域名解析出的租户） */
    public static function configuredBase(?int $tenantId = null): string
    {
        $tid = $tenantId ?? TenantResolver::id();
        if ($tid <= 0) {
            return '';
        }
        return trim((string)(Db::first(
            "SELECT setting_value FROM system_settings WHERE setting_key = 'mp_h5_base_url' AND tenant_id = ?",
            [$tid]
        )['setting_value'] ?? ''));
    }

    /** @param array<string,mixed> $payload */
    public static function apply(array $payload, string $slug): array
    {
        // 白R3-1：按 slug 反查 payload 归属租户，避免 A 域名 + ?tenant=B 串用 A 的 H5 前缀
        $tid = (int)(Db::first('SELECT id FROM tenants WHERE slug = ?', [$slug])['id'] ?? 0);
        $base = self::configuredBase($tid);
        if ($base === '' || ($payload['h5LoginUrl'] ?? '') === '') {
            return $payload;
        }
        $loginUrl = $base . '/index.php?app=tenant&tenant=' . rawurlencode($slug) . '&action=login';
        $payload['h5LoginUrl'] = $loginUrl;
        if (!empty($payload['h5QrUrl'])) {
            $payload['h5QrUrl'] = self::qrFor($loginUrl, 280);
        }
        return $payload;
    }

    /** 与旧 buildH5QrDataUri 同口径：allow_url_fopen 时转 base64 data URI，否则回落在线 URL */
    private static function qrFor(string $url, int $size): string
    {
        $api = 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&data=' . rawurlencode($url);
        $bin = @file_get_contents($api);
        if ($bin === false || $bin === '') {
            return $api; // 回退为可直接预览的 URL
        }
        return 'data:image/png;base64,' . base64_encode($bin);
    }
}
