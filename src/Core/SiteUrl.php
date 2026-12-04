<?php
/**
 * 新框架站点根地址：按当前请求域名动态拼装，不读旧站 SITE_URL
 * （旧站 .env 的 SITE_URL 曾为内网地址，如 192.168.1.4，复制到学员的登录链接会失效）。
 *
 * 协议探测对齐旧站 modules/config.php::buildSiteUrl 的四路信号，供支付回调、
 * 机构登录链接、二维码等所有「对外地址」共用，避免多处口径分裂。
 */
declare(strict_types=1);

namespace App\Core;

final class SiteUrl
{
    /** 站点根地址（含协议与 host，不带尾斜杠），如 http://127.0.0.1:8910 */
    public static function baseUrl(): string
    {
        return self::scheme() . '://' . self::host();
    }

    /** 协议：HTTPS / SERVER_PORT=443 / REQUEST_SCHEME / X-Forwarded-Proto 任一命中即 https */
    public static function scheme(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['REQUEST_SCHEME']) && strtolower((string)$_SERVER['REQUEST_SCHEME']) === 'https')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
                && str_contains(strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']), 'https'));

        return $https ? 'https' : 'http';
    }

    /** 请求域名；CLI 或缺省回退 localhost */
    public static function host(): string
    {
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        return $host !== '' ? $host : 'localhost';
    }
}
