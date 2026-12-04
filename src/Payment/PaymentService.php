<?php
/**
 * 订阅支付服务（迁移自旧 modules/payment/PaymentService.php，等价重写）：
 * 订单号生成 / 创建订单 / 发起支付 / 支付成功事务（含租户订阅续期）/ 模拟支付。
 * 差异：基于 App\Core\Db；事务用 Db::transaction 包裹（等价旧 beginTransaction/commit/rollBack）。
 */
declare(strict_types=1);

namespace App\Payment;

use App\Core\Db;

final class PaymentService
{
    public const PAY_STATUS_PENDING = 0;
    public const PAY_STATUS_PAID = 1;
    public const PAY_STATUS_REFUND = 2;

    public static function generateOrderNo(): string
    {
        return 'XK' . date('YmdHis') . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    }

    /** @return array<string,mixed> */
    public static function createOrder(int $platformUserId, int $tenantId, int $planId, string $period, string $payMethod): array
    {
        $plan = Db::first('SELECT * FROM plans WHERE id = ? AND status = 1', [$planId]);
        if (!$plan) {
            return ['success' => false, 'message' => '套餐不存在'];
        }

        if (!in_array($period, ['monthly', 'yearly'], true)) {
            $period = 'monthly';
        }

        $amount = $period === 'yearly' ? (float)$plan['price_yearly'] : (float)$plan['price_monthly'];
        $orderNo = self::generateOrderNo();

        $orderId = Db::insert('orders', [
            'order_no' => $orderNo,
            'platform_user_id' => $platformUserId,
            'tenant_id' => $tenantId,
            'plan_id' => $planId,
            'amount' => $amount,
            'period' => $period,
            'pay_method' => $payMethod,
            'pay_status' => self::PAY_STATUS_PENDING,
        ]);

        return [
            'success' => true,
            'order_id' => $orderId,
            'order_no' => $orderNo,
            'amount' => $amount,
            'period' => $period,
            'plan' => $plan,
        ];
    }

    /** @return array<string,mixed>|null */
    public static function getOrderByNo(string $orderNo): ?array
    {
        return Db::first('SELECT * FROM orders WHERE order_no = ?', [$orderNo]);
    }

    /** @return array<string,mixed> */
    public static function initiatePay(string $orderNo, string $payMethod): array
    {
        $order = self::getOrderByNo($orderNo);
        if (!$order || (int)$order['pay_status'] !== self::PAY_STATUS_PENDING) {
            return ['success' => false, 'message' => '订单无效或已支付'];
        }

        if ($payMethod === 'wechat') {
            return WechatPay::createNativeOrder($order);
        }
        if ($payMethod === 'alipay') {
            return Alipay::createPagePay($order);
        }

        return ['success' => false, 'message' => '不支持的支付方式'];
    }

    /**
     * 支付成功落账：事务内更新订单 + 续期租户订阅。
     *
     * 幂等（含并发）：以「带 pay_status=0 条件的 UPDATE 影响行数」做原子抢占——
     * 只有把待付订单真正改成已付的那一方才续期；并发回调下另一方阻塞等待后
     * 当前读重新判定条件，影响 0 行，直接返回失败，不会重复续期。
     * 曾有的隐患：SELECT 在事务外 + UPDATE 只按 id，两个并发回调可各自读到待付而重复续期。
     *
     * @return array<string,mixed>
     */
    public static function markPaid(string $orderNo, string $tradeNo, string $payMethod): array
    {
        try {
            return Db::transaction(function () use ($orderNo, $tradeNo, $payMethod): array {
                $affected = Db::update('orders', [
                    'pay_status' => self::PAY_STATUS_PAID,
                    'trade_no' => $tradeNo,
                    'paid_at' => date('Y-m-d H:i:s'),
                    'pay_method' => $payMethod,
                ], 'order_no = ? AND pay_status = ?', [$orderNo, self::PAY_STATUS_PENDING]);

                if ($affected !== 1) {
                    return ['success' => false, 'message' => '订单不存在或已支付'];
                }

                // 取更新后的订单（含 tenant_id / plan_id / period）用于续期。
                $order = Db::first('SELECT * FROM orders WHERE order_no = ?', [$orderNo]);
                if ($order) {
                    self::activateSubscription($order);
                }
                return ['success' => true, 'order' => $order];
            });
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** 租户订阅续期：以 max(当前时间, 当前到期) 为基准 +1月/+1年，并同步套餐配额、清试用标记 */
    public static function activateSubscription(array $order): void
    {
        $tenant = Db::first('SELECT * FROM tenants WHERE id = ?', [(int)$order['tenant_id']]);
        $plan = Db::first('SELECT * FROM plans WHERE id = ?', [(int)$order['plan_id']]);
        if (!$tenant || !$plan) {
            return;
        }

        $currentExpiry = !empty($tenant['expires_at']) ? strtotime((string)$tenant['expires_at']) : time();
        $baseTime = max(time(), $currentExpiry);
        $extend = ($order['period'] ?? 'monthly') === 'yearly' ? '+1 year' : '+1 month';
        $newExpiry = date('Y-m-d H:i:s', strtotime($extend, $baseTime));

        Db::update('tenants', [
            'status' => 1,
            'plan_id' => (int)$plan['id'],
            'expires_at' => $newExpiry,
            'trial_ends_at' => null,
            'max_students' => (int)$plan['max_students'],
            'max_teachers' => (int)$plan['max_teachers'],
            'allow_branches' => (int)($plan['allow_branches'] ?? 0),
            'max_branches' => (int)($plan['max_branches'] ?? 0),
        ], 'id = ?', [(int)$tenant['id']]);
    }

    /** 模拟支付（仅开发环境；网关未配置时的测试通道） */
    public static function simulatePay(string $orderNo): array
    {
        if (getenv('APP_DEBUG') !== '1' && getenv('APP_ENV') !== 'development') {
            return ['success' => false, 'message' => '模拟支付仅在开发环境可用'];
        }
        return self::markPaid($orderNo, 'SIM_' . time(), 'simulate');
    }
}
