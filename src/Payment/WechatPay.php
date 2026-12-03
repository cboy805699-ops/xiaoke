<?php
/**
 * 微信支付 NATIVE 扫码（迁移自旧 modules/payment/WechatPay.php，等价重写）：
 * 统一下单（MD5 签名，XML）+ 回调验签落账（验签 → markPaid → SUCCESS/FAIL XML）。
 * 差异：
 *   - notify_url 未配置时默认指向新框架回调 /v2.php?_r=platform/site/pay-notify/wechat
 *     （已配置的商户 notify_url 不受影响，按 D1 双端并存）；
 *   - 不再调用 libxml_disable_entity_loader（PHP 8.0+ 已废弃，simplexml 默认不加载外部实体）。
 */
declare(strict_types=1);

namespace App\Payment;

use App\Platform\PlatformSettings;

final class WechatPay
{
    public static function isConfigured(): bool
    {
        $cfg = PlatformSettings::getPaymentConfig();
        return $cfg['wechat_appid'] !== '' && $cfg['wechat_mchid'] !== '' && $cfg['wechat_key'] !== '';
    }

    /** @return array<string,mixed> */
    public static function createNativeOrder(array $order): array
    {
        if (!self::isConfigured()) {
            return [
                'success' => true,
                'mode' => 'demo',
                'message' => '微信支付未配置，请使用下方「模拟支付」完成测试',
                'order_no' => (string)$order['order_no'],
            ];
        }

        $cfg = PlatformSettings::getPaymentConfig();
        $params = [
            'appid' => $cfg['wechat_appid'],
            'mch_id' => $cfg['wechat_mchid'],
            'nonce_str' => bin2hex(random_bytes(8)),
            'body' => '销课系统订阅',
            'out_trade_no' => (string)$order['order_no'],
            'total_fee' => (int)round((float)$order['amount'] * 100),
            'spbill_create_ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            'notify_url' => $cfg['wechat_notify_url'] !== ''
                ? $cfg['wechat_notify_url']
                : self::defaultNotifyUrl(),
            'trade_type' => 'NATIVE',
        ];
        $params['sign'] = self::sign($params, $cfg['wechat_key']);

        $xml = self::arrayToXml($params);
        $response = self::postXml('https://api.mch.weixin.qq.com/pay/unifiedorder', $xml);
        $result = self::xmlToArray($response);

        if (($result['return_code'] ?? '') !== 'SUCCESS' || ($result['result_code'] ?? '') !== 'SUCCESS') {
            return [
                'success' => false,
                'message' => $result['return_msg'] ?? $result['err_code_des'] ?? '微信下单失败',
            ];
        }

        return [
            'success' => true,
            'mode' => 'native',
            'code_url' => (string)$result['code_url'],
            'order_no' => (string)$order['order_no'],
        ];
    }

    /**
     * 回调处理：验签 → markPaid（幂等）→ SUCCESS/FAIL XML。
     *
     * @return array{success:bool,response:string}
     */
    public static function handleNotify(string $xmlBody): array
    {
        $data = self::xmlToArray($xmlBody);
        if (($data['return_code'] ?? '') !== 'SUCCESS') {
            return ['success' => false, 'response' => self::failXml('通信失败')];
        }

        $cfg = PlatformSettings::getPaymentConfig();
        if (!self::verifySign($data, $cfg['wechat_key'])) {
            return ['success' => false, 'response' => self::failXml('签名错误')];
        }

        if (($data['result_code'] ?? '') !== 'SUCCESS') {
            return ['success' => false, 'response' => self::failXml('业务失败')];
        }

        $result = PaymentService::markPaid(
            (string)($data['out_trade_no'] ?? ''),
            (string)($data['transaction_id'] ?? ''),
            'wechat'
        );

        if (!$result['success']) {
            return ['success' => false, 'response' => self::failXml((string)$result['message'])];
        }

        return ['success' => true, 'response' => self::successXml()];
    }

    /** @param array<string,mixed> $params */
    private static function sign(array $params, string $key): string
    {
        ksort($params);
        $parts = [];
        foreach ($params as $k => $v) {
            if ($v !== '' && $v !== null && $k !== 'sign') {
                $parts[] = $k . '=' . $v;
            }
        }
        return strtoupper(md5(implode('&', $parts) . '&key=' . $key));
    }

    /** @param array<string,mixed> $data */
    private static function verifySign(array $data, string $key): bool
    {
        $sign = (string)($data['sign'] ?? '');
        unset($data['sign']);
        return $sign !== '' && hash_equals(self::sign($data, $key), $sign);
    }

    /** @param array<string,mixed> $data */
    private static function arrayToXml(array $data): string
    {
        $xml = '<xml>';
        foreach ($data as $k => $v) {
            $xml .= '<' . $k . '><![CDATA[' . $v . ']]></' . $k . '>';
        }
        return $xml . '</xml>';
    }

    /** @return array<string,mixed> */
    private static function xmlToArray(string $xml): array
    {
        $obj = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        if ($obj === false) {
            return [];
        }
        return json_decode((string)json_encode($obj), true) ?: [];
    }

    private static function postXml(string $url, string $xml): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $xml,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: text/xml'],
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        return is_string($response) ? $response : '';
    }

    private static function successXml(): string
    {
        return '<xml><return_code><![CDATA[SUCCESS]]></return_code><return_msg><![CDATA[OK]]></return_msg></xml>';
    }

    private static function failXml(string $msg): string
    {
        return '<xml><return_code><![CDATA[FAIL]]></return_code><return_msg><![CDATA[' . $msg . ']]></return_msg></xml>';
    }

    private static function defaultNotifyUrl(): string
    {
        $base = ($_SERVER['REQUEST_SCHEME'] ?? 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        return rtrim($base, '/') . '/v2.php?_r=platform/site/pay-notify/wechat';
    }
}
