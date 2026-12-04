<?php
/**
 * 支付相关 URL 拼装（协议探测对齐旧站 modules/config.php::buildSiteUrl）。
 *
 * 背景（D1 路径 B）：notify_url 留空时走默认新框架回调，默认地址按 HTTP_HOST 动态拼，
 * 协议必须识别反代场景（HTTPS=on / SERVER_PORT=443 / X-Forwarded-Proto:https），
 * 否则在 FastCGI 未透传 REQUEST_SCHEME 时会拼出 http:// 回调而被网关拒收。
 *
 * 刻意不读 SITE_URL：新框架不依赖该配置（旧站 .env 的 SITE_URL 曾为内网地址），
 * 保持「按请求域名动态拼、不写死」，符合 D1 路径 B 决策。
 * 实现已收敛到公共 App\Core\SiteUrl，此类保留为支付域入口，调用方无需改动。
 */
declare(strict_types=1);

namespace App\Payment;

use App\Core\SiteUrl;

final class PaymentUrl
{
    /** 站点根地址（含协议与 host，不带尾斜杠），如 https://xiaoke.hdbjwl.cn */
    public static function baseUrl(): string
    {
        return SiteUrl::baseUrl();
    }

    /** 协议：对齐旧站 buildSiteUrl 的四路探测 */
    public static function scheme(): string
    {
        return SiteUrl::scheme();
    }

    /** 请求域名；CLI 或缺省回退 localhost */
    public static function host(): string
    {
        return SiteUrl::host();
    }
}
