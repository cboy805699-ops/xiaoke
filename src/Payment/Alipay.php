<?php
/**
 * 支付宝电脑网站支付（迁移自旧 modules/payment/Alipay.php，等价重写）：
 * page.pay 跳转链接拼参（RSA2 签名）+ 回调验签落账（TRADE_SUCCESS → markPaid → success/fail 文本）。
 * 差异：
 *   - sign() 重写为正常实现：旧版 sign() 曾出现乱码混淆的损坏代码（发起支付会 fatal），
 *     按 verifySign 同款 PEM 拼接模板重写，并增加 PKCS#8（BEGIN PRIVATE KEY）回退；
 *   - return_url/notify_url 未配置时默认指向新框架 checkout/回调（按 D1 双端并存，
 *     已配置的商户 notify_url 不受影响）。
 */
declare(strict_types=1);

namespace App\Payment;

use App\Platform\PlatformSettings;

final class Alipay
{
    public static function isConfigured(): bool
    {
        $cfg = PlatformSettings::getPaymentConfig();
        return $cfg['alipay_app_id'] !== '' && $cfg['alipay_private_key'] !== '';
    }

    /** @return array<string,mixed> */
    public static function createPagePay(array $order): array
    {
        if (!self::isConfigured()) {
            return [
                'success' => true,
                'mode' => 'demo',
                'message' => '支付宝未配置，请使用下方「模拟支付」完成测试',
                'order_no' => (string)$order['order_no'],
            ];
        }

        $cfg = PlatformSettings::getPaymentConfig();
        $notifyUrl = $cfg['alipay_notify_url'] !== '' ? $cfg['alipay_notify_url'] : self::defaultNotifyUrl();
        $returnUrl = self::siteBaseUrl() . '/v2.php?' . http_build_query([
            '_r' => 'platform/site/checkout',
            'order_no' => (string)$order['order_no'],
            'paid' => '1',
        ]);

        $bizContent = json_encode([
            'out_trade_no' => (string)$order['order_no'],
            'product_code' => 'FAST_INSTANT_TRADE_PAY',
            'total_amount' => number_format((float)$order['amount'], 2, '.', ''),
            'subject' => '销课系统订阅',
        ], JSON_UNESCAPED_UNICODE);

        $params = [
            'app_id' => $cfg['alipay_app_id'],
            'method' => 'alipay.trade.page.pay',
            'format' => 'JSON',
            'charset' => 'utf-8',
            'sign_type' => 'RSA2',
            'timestamp' => date('Y-m-d H:i:s'),
            'version' => '1.0',
            'notify_url' => $notifyUrl,
            'return_url' => $returnUrl,
            'biz_content' => $bizContent,
        ];
        $params['sign'] = self::sign($params, $cfg['alipay_private_key']);

        $gateway = 'https://openapi.alipay.com/gateway.do?' . http_build_query($params);
        return [
            'success' => true,
            'mode' => 'redirect',
            'pay_url' => $gateway,
            'order_no' => (string)$order['order_no'],
        ];
    }

    /**
     * 回调处理：RSA2 验签 → markPaid（幂等）→ success/fail 纯文本。
     *
     * @param array<string,mixed> $params
     * @return array{success:bool,response:string}
     */
    public static function handleNotify(array $params): array
    {
        $cfg = PlatformSettings::getPaymentConfig();
        if (!self::verifySign($params, $cfg['alipay_public_key'])) {
            return ['success' => false, 'response' => 'fail'];
        }

        if (($params['trade_status'] ?? '') !== 'TRADE_SUCCESS') {
            // 非成功态（如 TRADE_CLOSED）按支付宝要求也回 success，停止重发
            return ['success' => false, 'response' => 'success'];
        }

        $result = PaymentService::markPaid(
            (string)($params['out_trade_no'] ?? ''),
            (string)($params['trade_no'] ?? ''),
            'alipay'
        );

        return ['success' => (bool)$result['success'], 'response' => $result['success'] ? 'success' : 'fail'];
    }

    /** @param array<string,mixed> $params */
    private static function sign(array $params, string $privateKey): string
    {
        ksort($params);
        $parts = [];
        foreach ($params as $k => $v) {
            if ($v !== '' && $v !== null && $k !== 'sign') {
                $parts[] = $k . '=' . $v;
            }
        }
        $data = implode('&', $parts);
        $body = wordwrap(str_replace(["\r", "\n", ' '], '', $privateKey), 64, "\n", true);

        // 兼容 PKCS#1（BEGIN RSA PRIVATE KEY）与 PKCS#8（BEGIN PRIVATE KEY）两种私钥格式
        $candidates = [
            "-----BEGIN RSA PRIVATE KEY-----\n" . $body . "\n-----END RSA PRIVATE KEY-----",
            "-----BEGIN PRIVATE KEY-----\n" . $body . "\n-----END PRIVATE KEY-----",
        ];
        foreach ($candidates as $key) {
            $signature = '';
            if (@openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA256)) {
                return base64_encode($signature);
            }
        }
        throw new \RuntimeException('支付宝私钥格式无法识别（需 PKCS#1 或 PKCS#8）');
    }

    /** @param array<string,mixed> $params */
    private static function verifySign(array $params, string $publicKey): bool
    {
        $sign = (string)($params['sign'] ?? '');
        if ($sign === '' || $publicKey === '') {
            return false;
        }
        unset($params['sign'], $params['sign_type']);
        ksort($params);
        $parts = [];
        foreach ($params as $k => $v) {
            if ($v !== '' && $v !== null) {
                $parts[] = $k . '=' . $v;
            }
        }
        $data = implode('&', $parts);
        $key = "-----BEGIN PUBLIC KEY-----\n"
            . wordwrap(str_replace(["\r", "\n", ' '], '', $publicKey), 64, "\n", true)
            . "\n-----END PUBLIC KEY-----";
        return openssl_verify($data, base64_decode($sign), $key, OPENSSL_ALGO_SHA256) === 1;
    }

    private static function siteBaseUrl(): string
    {
        return ($_SERVER['REQUEST_SCHEME'] ?? 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    private static function defaultNotifyUrl(): string
    {
        return self::siteBaseUrl() . '/v2.php?_r=platform/site/pay-notify/alipay';
    }
}
