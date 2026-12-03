<?php
declare(strict_types=1);

namespace Plugin\platform\controllers;

use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Payment\Alipay;
use App\Payment\PaymentService;
use App\Payment\WechatPay;
use App\Sms\SmsService;
use App\Tenant\TenantResolver;

/**
 * 支付域控制器（迁移自旧 platform/pages/website/checkout.php 与 pay_notify_*.php）：
 *   checkout     官网订阅续费/升级支付页（GET 渲染 + POST 下单 + 开发环境模拟支付）；
 *   notifyWechat 微信回调（POST XML，验签 → markPaid → SUCCESS/FAIL XML，无守卫无 CSRF）；
 *   notifyAlipay 支付宝回调（POST form，RSA2 验签 → success/fail 纯文本，无守卫无 CSRF）。
 *
 * 按 D1 双端并存：旧站同名页面保留，商户后台已配置的 notify_url 不动，
 * 验收后再单独切换商户后台回调地址。
 */
final class PaymentController
{
    public function checkout(Request $req): never
    {
        $error = '';
        $success = '';
        $payResult = null;
        $returnAction = '';

        $tenantSlug = trim((string)$req->input('tenant', ''));
        $planCode = trim((string)$req->input('plan', 'pro'));
        $period = trim((string)$req->input('period', 'yearly'));
        $orderNo = trim((string)$req->query('order_no', ''));
        $returnAction = trim((string)$req->input('from', ''));
        $smsEnabled = SmsService::isEnabled();
        $isUpgrade = $returnAction !== '';

        $tenant = $tenantSlug !== '' ? TenantResolver::loadBySlug($tenantSlug) : null;
        $plan = Db::first('SELECT * FROM plans WHERE code = ? AND status = 1', [$planCode]);
        if (!$plan) {
            $plan = Db::first('SELECT * FROM plans WHERE status = 1 ORDER BY sort_order LIMIT 1');
        }

        $returnUrl = ($tenant && $returnAction !== '')
            ? TenantResolver::legacyUrl($returnAction, ['tenant' => $tenant['slug']])
            : ($tenant ? TenantResolver::legacyUrl('login', ['tenant' => $tenant['slug']]) : TenantResolver::url('platform/site/home'));

        if ($orderNo !== '' && $req->query('paid') !== null) {
            $order = PaymentService::getOrderByNo($orderNo);
            if ($order && (int)$order['pay_status'] === PaymentService::PAY_STATUS_PAID) {
                $tenant = TenantResolver::loadById((int)$order['tenant_id']) ?: $tenant;
                $success = '支付成功！已升级至「' . ($plan['name'] ?? '新套餐') . '」，订阅续期至 ' . ($tenant['expires_at'] ?? '');
            }
        }

        if ($req->isPost() && $req->input('create_order') !== null) {
            $phone = trim((string)$req->input('phone', ''));
            $smsCode = trim((string)$req->input('sms_code', ''));
            $payMethod = trim((string)$req->input('pay_method', 'wechat'));
            $period = in_array((string)$req->input('period', ''), ['monthly', 'yearly'], true)
                ? (string)$req->input('period') : 'yearly';
            $returnAction = trim((string)$req->input('from', ''));

            if (!$tenant) {
                $error = '机构不存在';
            } elseif ($smsEnabled && ($phone === '' || $smsCode === '')) {
                $error = '请填写手机号和验证码';
            } elseif ($smsEnabled && !SmsService::verifyCode($phone, $smsCode, SmsService::PURPOSE_RENEW)) {
                $error = '验证码错误或已过期';
            } else {
                $platformUserId = 0;
                if (!$smsEnabled) {
                    // 短信未开启：取机构 owner（platform_users 主键）
                    $platformUserId = (int)($tenant['owner_platform_user_id'] ?? 0);
                    if ($platformUserId <= 0) {
                        $owner = Db::first(
                            "SELECT platform_user_id FROM tenant_members WHERE tenant_id = ? AND role = 'owner' LIMIT 1",
                            [(int)$tenant['id']]
                        );
                        $platformUserId = (int)($owner['platform_user_id'] ?? 0);
                    }
                } else {
                    $platformUser = Db::first('SELECT id FROM platform_users WHERE phone = ? AND status = 1', [$phone]);
                    if (!$platformUser) {
                        $error = '该手机号未注册平台账号';
                    } else {
                        $platformUserId = (int)$platformUser['id'];
                    }
                }

                if ($error === '' && $platformUserId > 0) {
                    $member = Db::first(
                        'SELECT id FROM tenant_members WHERE tenant_id = ? AND platform_user_id = ?',
                        [(int)$tenant['id'], $platformUserId]
                    );
                    if (!$member && (int)($tenant['owner_platform_user_id'] ?? 0) !== $platformUserId) {
                        $error = '您不是该机构的管理员，无法续费';
                    } else {
                        $created = PaymentService::createOrder(
                            $platformUserId,
                            (int)$tenant['id'],
                            (int)$plan['id'],
                            $period,
                            $payMethod
                        );
                        if (!$created['success']) {
                            $error = (string)$created['message'];
                        } else {
                            $payResult = PaymentService::initiatePay((string)$created['order_no'], $payMethod);
                            if (!$payResult['success']) {
                                $error = (string)$payResult['message'];
                            }
                        }
                    }
                } elseif ($error === '' && $platformUserId <= 0) {
                    $error = '无法确认机构管理员，请填写平台注册手机号';
                }
            }
        }

        if ($req->isPost() && $req->input('simulate_pay') !== null) {
            $simOrderNo = trim((string)$req->input('order_no', ''));
            $returnAction = trim((string)$req->input('from', ''));
            $simResult = PaymentService::simulatePay($simOrderNo);
            if ($simResult['success']) {
                $order = PaymentService::getOrderByNo($simOrderNo);
                $tenant = TenantResolver::loadById((int)($order['tenant_id'] ?? 0)) ?: $tenant;
                $paidPlan = Db::first('SELECT name FROM plans WHERE id = ?', [(int)($order['plan_id'] ?? 0)]);
                $success = '模拟支付成功！已升级至「' . ($paidPlan['name'] ?? '新套餐')
                    . '」，订阅续期至 ' . ($tenant['expires_at'] ?? '');
            } else {
                $error = (string)$simResult['message'];
            }
        }

        $amount = $period === 'yearly' ? (float)($plan['price_yearly'] ?? 0) : (float)($plan['price_monthly'] ?? 0);

        Response::html(view('platform::site_checkout', [
            'pageTitle' => $isUpgrade ? '升级套餐' : '订阅续费',
            'error' => $error,
            'success' => $success,
            'payResult' => $payResult,
            'tenant' => $tenant,
            'tenantSlug' => $tenantSlug,
            'plan' => $plan,
            'planCode' => $planCode,
            'period' => $period,
            'amount' => $amount,
            'returnAction' => $returnAction,
            'returnUrl' => $returnUrl,
            'isUpgrade' => $isUpgrade,
            'smsEnabled' => $smsEnabled,
            'csrfField' => Csrf::field(),
        ]));
    }

    /** 微信支付回调：POST XML（无守卫无 CSRF，输出 SUCCESS/FAIL XML） */
    public function notifyWechat(Request $req): never
    {
        $xmlBody = (string)file_get_contents('php://input');
        $result = WechatPay::handleNotify($xmlBody);
        header('Content-Type: text/xml; charset=utf-8');
        Response::html($result['response']);
    }

    /** 支付宝回调：POST form（无守卫无 CSRF，输出 success/fail 纯文本） */
    public function notifyAlipay(Request $req): never
    {
        $result = Alipay::handleNotify($req->post);
        header('Content-Type: text/plain; charset=utf-8');
        Response::html($result['response']);
    }
}
