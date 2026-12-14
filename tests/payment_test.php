<?php
/**
 * P11a 支付域回归（PaymentService / WechatPay / Alipay / PlatformSettings / SmsService）。
 *
 * 运行：export OPENSSL_CONF="D:/phpstudy_pro/Extensions/php/php8.2.9nts/extras/ssl/openssl.cnf"
 *       D:/phpstudy_pro/Extensions/php/php8.2.9nts/php.exe tests/payment_test.php
 *       （OPENSSL_CONF 必须先 export：脚本内 putenv 对 openssl 扩展初始化太晚，
 *         否则支付宝 RSA2 两个用例因 openssl_pkey_new 失败而挂）
 * 前置：测试服务器已在 127.0.0.1:8910 常驻（回调用例走 HTTP 打到 /v2.php?_r=platform/site/pay-notify/*）。
 *
 * 覆盖：下单取价 / 模拟支付落账与订阅续期 / markPaid 幂等与并发抢占（两子进程真并发） / 月付年付与过期基准 /
 *       PlatformSettings 读写 / 短信发送校验（purpose=renew）/ 微信回调验签+幂等+篡改 /
 *       支付宝回调验签+非成功态+篡改 / checkout 页面渲染。
 *
 * 数据约束：测试订单号前缀 PT_、手机号前缀 139、plan code pt_，注册 shutdown 统一清理，
 *           platform_settings 涉改 key 先存原值后还原。
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/Core/Autoloader.php';
(new App\Core\Autoloader(dirname(__DIR__)))->register();

use App\Core\Db;
use App\Payment\Alipay;
use App\Payment\PaymentService;
use App\Payment\WechatPay;
use App\Platform\PlatformSettings;
use App\Sms\SmsService;
use function MiniT\assert_false;
use function MiniT\assert_same;
use function MiniT\assert_true;
use function MiniT\run;
use function MiniT\test;

// 开发环境标记（simulatePay / SmsService 调试行为依赖）
putenv('APP_DEBUG=1');
putenv('APP_ENV=development');
// Windows CLI 下 openssl 需显式 conf（openssl_pkey_new 否则返回 false）
putenv('OPENSSL_CONF=D:/phpstudy_pro/Extensions/php/php8.2.9nts/extras/ssl/openssl.cnf');

$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
Db::boot($pdo);

const BASE = 'http://127.0.0.1:8910';

// ---- 测试数据 ----
$ptSeq = 0;
$cleanupOrders = [];
$cleanupTenants = [];
$cleanupPlans = [];
$cleanupPlatformUsers = [];
$cleanupSettingKeys = [];

register_shutdown_function(function () use (&$cleanupOrders, &$cleanupTenants, &$cleanupPlans, &$cleanupPlatformUsers, &$cleanupSettingKeys): void {
    foreach ($cleanupOrders as $no) {
        Db::execute('DELETE FROM orders WHERE order_no = ?', [$no]);
    }
    foreach ($cleanupPlatformUsers as $id) {
        Db::execute('DELETE FROM tenant_members WHERE platform_user_id = ?', [$id]);
        Db::execute('DELETE FROM platform_users WHERE id = ?', [$id]);
    }
    foreach ($cleanupTenants as $id) {
        Db::execute('DELETE FROM tenant_group_features WHERE group_id IN (SELECT id FROM tenant_role_groups WHERE tenant_id = ?)', [$id]);
        Db::execute('DELETE FROM tenant_role_groups WHERE tenant_id = ?', [$id]);
        Db::execute('DELETE FROM tenant_campuses WHERE tenant_id = ?', [$id]);
        Db::execute('DELETE FROM tenant_members WHERE tenant_id = ?', [$id]);
        Db::execute('DELETE FROM users WHERE tenant_id = ?', [$id]);
        Db::execute('DELETE FROM tenants WHERE id = ?', [$id]);
    }
    foreach ($cleanupPlans as $id) {
        Db::execute('DELETE FROM plan_features WHERE plan_id = ?', [$id]);
        Db::execute('DELETE FROM plans WHERE id = ?', [$id]);
    }
    Db::execute("DELETE FROM sms_verification_codes WHERE phone LIKE '139%'");
    Db::execute("DELETE FROM sms_logs WHERE phone LIKE '139%'");
    foreach ($cleanupSettingKeys as [$key, $old]) {
        if ($old === null) {
            Db::execute('DELETE FROM platform_settings WHERE setting_key = ?', [$key]);
        } else {
            Db::execute('UPDATE platform_settings SET setting_value = ? WHERE setting_key = ?', [$old, $key]);
        }
    }
});

function setSetting(string $key, string $value): void
{
    global $cleanupSettingKeys;
    static $saved = [];
    if (!isset($saved[$key])) {
        $row = Db::first('SELECT setting_value FROM platform_settings WHERE setting_key = ?', [$key]);
        $saved[$key] = true;
        $cleanupSettingKeys[] = [$key, $row['setting_value'] ?? null];
    }
    PlatformSettings::set($key, $value);
}

/** 造套餐 + 租户 + 平台用户，返回 [planId, tenantId, platformUserId] */
function ptFixture(): array
{
    global $ptSeq, $cleanupPlans, $cleanupTenants, $cleanupPlatformUsers;
    $ptSeq++;
    $planId = (int)Db::insert('plans', [
        'name' => 'PT测试套餐' . $ptSeq, 'code' => 'pt_' . $ptSeq . '_' . getmypid(),
        'price_monthly' => 100, 'price_yearly' => 1000,
        'max_students' => 50, 'max_teachers' => 5,
        'allow_branches' => 0, 'max_branches' => 0,
        'status' => 1, 'sort_order' => 99,
    ]);
    $cleanupPlans[] = $planId;
    $puId = (int)Db::insert('platform_users', [
        'phone' => '139' . str_pad((string)$ptSeq, 8, '0', STR_PAD_LEFT) . rand(10, 99),
        'password' => 'x', 'real_name' => 'PT用户' . $ptSeq, 'status' => 1,
    ]);
    $cleanupPlatformUsers[] = $puId;
    $tenantId = (int)Db::insert('tenants', [
        'name' => 'PT测试机构' . $ptSeq, 'slug' => 'pt_' . $ptSeq . '_' . getmypid(),
        'owner_platform_user_id' => $puId, 'plan_id' => $planId, 'status' => 2,
        'trial_ends_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
        'expires_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
        'max_students' => 50, 'max_teachers' => 5, 'allow_branches' => 0, 'max_branches' => 0,
    ]);
    $cleanupTenants[] = $tenantId;
    Db::insert('tenant_members', ['platform_user_id' => $puId, 'tenant_id' => $tenantId, 'role' => 'owner']);
    return [$planId, $tenantId, $puId];
}

function ptOrder(int $tenantId, int $planId, string $period = 'yearly', string $method = 'wechat'): array
{
    global $cleanupOrders;
    $r = PaymentService::createOrder(0, $tenantId, $planId, $period, $method);
    assert_true($r['success'] === true, '造单失败：' . ($r['message'] ?? ''));
    $cleanupOrders[] = (string)$r['order_no'];
    return $r;
}

function httpPost(string $url, string $body, string $contentType): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: ' . $contentType],
    ]);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return $code . '|' . (is_string($resp) ? $resp : '');
}

// ================= 用例 =================

test('createOrder：取年付价、订单号 XK 前缀、初始待付', function () {
    [$planId, $tenantId] = ptFixture();
    $r = ptOrder($tenantId, $planId, 'yearly', 'wechat');
    assert_true(str_starts_with((string)$r['order_no'], 'XK'), '订单号前缀错误');
    assert_same(1000.0, (float)$r['amount'], '年付金额应取 price_yearly');
    $row = Db::first('SELECT * FROM orders WHERE order_no = ?', [(string)$r['order_no']]);
    assert_same(0, (int)$row['pay_status'], '新订单应为待付');
});

test('createOrder：套餐不存在返回失败', function () {
    $r = PaymentService::createOrder(0, 0, 99999999, 'yearly', 'wechat');
    assert_false($r['success'], '应返回失败');
});

test('simulatePay：落账 + 订阅续期（年付 +1 年、清试用、状态转正常）', function () {
    [$planId, $tenantId] = ptFixture();
    $before = Db::first('SELECT * FROM tenants WHERE id = ?', [$tenantId]);
    $r = ptOrder($tenantId, $planId, 'yearly', 'wechat');
    $sim = PaymentService::simulatePay((string)$r['order_no']);
    assert_true($sim['success'], '模拟支付失败：' . ($sim['message'] ?? ''));
    $order = Db::first('SELECT * FROM orders WHERE order_no = ?', [(string)$r['order_no']]);
    assert_same(1, (int)$order['pay_status'], '订单应转已付');
    assert_same('simulate', (string)$order['pay_method']);
    $tenant = Db::first('SELECT * FROM tenants WHERE id = ?', [$tenantId]);
    assert_same(1, (int)$tenant['status'], '租户应转正常');
    assert_true($tenant['trial_ends_at'] === null, '试用标记应清空');
    // 基准 = max(now, 旧到期 +7天)，年付应约 +1 年（允许 1 分钟误差）
    $expect = strtotime('+1 year', strtotime((string)$before['expires_at']));
    assert_true(abs(strtotime((string)$tenant['expires_at']) - $expect) <= 60, '续期基准错误');
});

test('markPaid 幂等：重复回调第二次失败，expires_at 不变', function () {
    [$planId, $tenantId] = ptFixture();
    $r = ptOrder($tenantId, $planId, 'monthly', 'wechat');
    PaymentService::simulatePay((string)$r['order_no']);
    $t1 = Db::first('SELECT expires_at FROM tenants WHERE id = ?', [$tenantId]);
    $again = PaymentService::markPaid((string)$r['order_no'], 'TRADE_DUP', 'wechat');
    assert_false($again['success'], '重复 markPaid 应失败');
    $t2 = Db::first('SELECT expires_at FROM tenants WHERE id = ?', [$tenantId]);
    assert_same((string)$t1['expires_at'], (string)$t2['expires_at'], '重复支付不应再续期');
});

test('markPaid 并发抢占：两个回调同时落账，仅一方成功、租户只续期一次', function () {
    [$planId, $tenantId] = ptFixture();
    $r = ptOrder($tenantId, $planId, 'monthly', 'wechat');
    $no = (string)$r['order_no'];

    $before = Db::first('SELECT expires_at FROM tenants WHERE id = ?', [$tenantId]);
    $base = strtotime((string)$before['expires_at']);

    // 两个独立子进程共用一个 worker 脚本，等发令枪同时冲 markPaid，各自落结果文件。
    $tmp = sys_get_temp_dir();
    $tag = 'ptcw_' . getmypid() . '_' . mt_rand(1000, 9999);
    $worker = $tmp . '/' . $tag . '.php';
    $gun = $tmp . '/' . $tag . '.gun';
    $out1 = $tmp . '/' . $tag . '.1';
    $out2 = $tmp . '/' . $tag . '.2';
    $root = dirname(__DIR__);
    $code = <<<'PHP'
<?php
[$root, $no, $gun, $out] = array_slice($argv, 1);
require $root . '/src/Core/Autoloader.php';
(new App\Core\Autoloader($root))->register();
$pdo = new PDO('mysql:host=127.0.0.1;dbname=school_hdbjwl_cn;charset=utf8mb4', 'root', '123456', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
App\Core\Db::boot($pdo);
while (!file_exists($gun)) { usleep(500); }
$res = App\Payment\PaymentService::markPaid($no, 'CONC_' . getmypid(), 'wechat');
file_put_contents($out, $res['success'] ? 'OK' : 'FAIL');
PHP;
    file_put_contents($worker, $code);

    $php = PHP_BINARY;
    $procs = [];
    foreach ([$out1, $out2] as $out) {
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg($worker) . ' '
            . escapeshellarg($root) . ' ' . escapeshellarg($no) . ' '
            . escapeshellarg($gun) . ' ' . escapeshellarg($out);
        $procs[] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    }
    file_put_contents($gun, 'go'); // 同时放行
    for ($i = 0; $i < 2000 && !(file_exists($out1) && file_exists($out2)); $i++) {
        usleep(10000); // 最多等 20s
    }
    foreach ($procs as $p) {
        if (is_resource($p)) {
            proc_terminate($p);
            proc_close($p);
        }
    }

    $r1 = is_file($out1) ? trim((string)file_get_contents($out1)) : 'TIMEOUT';
    $r2 = is_file($out2) ? trim((string)file_get_contents($out2)) : 'TIMEOUT';
    foreach ([$worker, $gun, $out1, $out2] as $f) {
        @unlink($f);
    }

    assert_true(
        ($r1 === 'OK' && $r2 === 'FAIL') || ($r1 === 'FAIL' && $r2 === 'OK'),
        "并发应恰好一方成功（实际 {$r1}/{$r2}）"
    );
    $after = Db::first('SELECT expires_at FROM tenants WHERE id = ?', [$tenantId]);
    $expect = strtotime('+1 month', $base);
    assert_true(abs(strtotime((string)$after['expires_at']) - $expect) <= 120, '并发下租户被重复续期');
    $ord = Db::first('SELECT pay_status, trade_no FROM orders WHERE order_no = ?', [$no]);
    assert_same(1, (int)$ord['pay_status'], '订单应已付');
    assert_true(str_starts_with((string)$ord['trade_no'], 'CONC_'), 'trade_no 应为并发赢家写入');
});

test('activateSubscription：月付 +1 月；已过期租户以当前时间为基准', function () {
    [$planId, $tenantId] = ptFixture();
    // 过期租户：expires_at 设为 10 天前
    Db::execute('UPDATE tenants SET expires_at = DATE_SUB(NOW(), INTERVAL 10 DAY), status = 1 WHERE id = ?', [$tenantId]);
    $r = ptOrder($tenantId, $planId, 'monthly', 'alipay');
    PaymentService::simulatePay((string)$r['order_no']);
    $tenant = Db::first('SELECT expires_at FROM tenants WHERE id = ?', [$tenantId]);
    $now = time();
    $got = strtotime((string)$tenant['expires_at']);
    // 基准应为 now（而非过期时间），+1 月
    assert_true(abs($got - strtotime('+1 month', $now)) <= 120, '过期租户应从当前时间起 +1 月');
});

test('PlatformSettings：set/get 回环 + 支付/短信配置读取', function () {
    setSetting('pt_probe_key', 'v1');
    assert_same('v1', PlatformSettings::get('pt_probe_key'));
    PlatformSettings::set('pt_probe_key', 'v2');
    assert_same('v2', PlatformSettings::get('pt_probe_key'), '重复 set 应覆盖');
    $cfg = PlatformSettings::getPaymentConfig();
    assert_true(array_key_exists('wechat_appid', $cfg) && array_key_exists('alipay_private_key', $cfg));
    $sms = PlatformSettings::getSmsConfig();
    assert_true(array_key_exists('provider', $sms));
    // 清理探针 key
    Db::execute("DELETE FROM platform_settings WHERE setting_key = 'pt_probe_key'");
});

test('SmsService：发送（debug_code）+ renew purpose 校验 + 已用失效 + 60 秒频控', function () {
    // 临时开启短信服务（isEnabled=false 时 verifyCode 直接放行，无法测真实校验链路）
    setSetting('sms_provider', 'aliyun');
    setSetting('sms_access_key', 'pt_ak_' . bin2hex(random_bytes(3)));
    setSetting('sms_access_secret', 'pt_sk_' . bin2hex(random_bytes(3)));
    assert_true(SmsService::isEnabled(), '短信配置应生效');
    $phone = '139' . str_pad((string)rand(0, 99999999), 8, '0', STR_PAD_LEFT);
    $send = SmsService::sendCode($phone, SmsService::PURPOSE_RENEW);
    assert_true($send['success'], '发送失败：' . ($send['message'] ?? ''));
    assert_true(isset($send['debug_code']), '开发环境应回传 debug_code');
    assert_true(SmsService::verifyCode($phone, (string)$send['debug_code'], SmsService::PURPOSE_RENEW), '正确验证码应通过');
    assert_false(SmsService::verifyCode($phone, (string)$send['debug_code'], SmsService::PURPOSE_RENEW), '已用验证码应失效');
    $dup = SmsService::sendCode($phone, SmsService::PURPOSE_RENEW);
    assert_false($dup['success'], '60 秒内重发应被频控');
    // purpose 隔离：register 的验证码不能过 renew 校验
    $send2 = SmsService::sendCode('139' . str_pad((string)rand(0, 99999999), 8, '0', STR_PAD_LEFT), SmsService::PURPOSE_REGISTER);
    assert_false(SmsService::verifyCode($phone, '000000', SmsService::PURPOSE_RENEW));
    assert_false(SmsService::verifyCode('139' . str_pad((string)rand(0, 99999999), 8, '0', STR_PAD_LEFT), (string)$send2['debug_code'], SmsService::PURPOSE_RENEW), 'register 验证码不应通过 renew 校验');
});

function wxSignedXml(array $params, string $key): string
{
    ksort($params);
    $params['sign'] = strtoupper(md5(implode('&', array_map(
        fn($k) => $k . '=' . $params[$k],
        array_filter(array_keys($params), fn($k) => $k !== 'sign' && $params[$k] !== '')
    )) . '&key=' . $key));
    $xml = '<xml>';
    foreach ($params as $k => $v) {
        $xml .= '<' . $k . '><![CDATA[' . $v . ']]></' . $k . '>';
    }
    return $xml . '</xml>';
}

test('微信回调（HTTP）：合法签名落账 + SUCCESS XML', function () {
    [$planId, $tenantId] = ptFixture();
    setSetting('wechat_pay_key', 'ptwxkey_' . bin2hex(random_bytes(4)));
    $key = (string)PlatformSettings::get('wechat_pay_key');
    $r = ptOrder($tenantId, $planId, 'yearly', 'wechat');
    $xml = wxSignedXml([
        'appid' => 'wx_pt', 'mch_id' => '1900pt', 'nonce_str' => bin2hex(random_bytes(8)),
        'out_trade_no' => (string)$r['order_no'], 'total_fee' => '100000',
        'result_code' => 'SUCCESS', 'return_code' => 'SUCCESS',
        'transaction_id' => '4200PT' . random_int(100000, 999999),
    ], $key);
    $resp = httpPost(BASE . '/v2.php?_r=platform/site/pay-notify/wechat', $xml, 'text/xml');
    assert_true(str_contains($resp, 'SUCCESS'), '应答应含 SUCCESS：' . $resp);
    $order = Db::first('SELECT * FROM orders WHERE order_no = ?', [(string)$r['order_no']]);
    assert_same(1, (int)$order['pay_status'], '回调后订单应已付');
    assert_same('wechat', (string)$order['pay_method']);
});

test('微信回调（HTTP）：重复通知幂等（第二次 FAIL XML，不重复续期）', function () {
    [$planId, $tenantId] = ptFixture();
    $key = (string)PlatformSettings::get('wechat_pay_key');
    assert_true($key !== '', '微信 key 应已由上一用例写入');
    $r = ptOrder($tenantId, $planId, 'yearly', 'wechat');
    $xml = wxSignedXml([
        'appid' => 'wx_pt', 'mch_id' => '1900pt', 'nonce_str' => bin2hex(random_bytes(8)),
        'out_trade_no' => (string)$r['order_no'], 'total_fee' => '100000',
        'result_code' => 'SUCCESS', 'return_code' => 'SUCCESS', 'transaction_id' => '4200DUP1',
    ], $key);
    $resp1 = httpPost(BASE . '/v2.php?_r=platform/site/pay-notify/wechat', $xml, 'text/xml');
    assert_true(str_contains($resp1, 'SUCCESS'), '首次回调应成功：' . $resp1);
    $t1 = Db::first('SELECT expires_at FROM tenants WHERE id = ?', [$tenantId]);
    $resp2 = httpPost(BASE . '/v2.php?_r=platform/site/pay-notify/wechat', $xml, 'text/xml');
    assert_true(str_contains($resp2, 'FAIL'), '重复回调应答 FAIL：' . $resp2);
    $t2 = Db::first('SELECT expires_at FROM tenants WHERE id = ?', [$tenantId]);
    assert_same((string)$t1['expires_at'], (string)$t2['expires_at'], '重复回调不应再续期');
});

test('微信回调（HTTP）：篡改签名 → FAIL XML，订单不变', function () {
    [$planId, $tenantId] = ptFixture();
    $key = (string)PlatformSettings::get('wechat_pay_key');
    $r = ptOrder($tenantId, $planId, 'yearly', 'wechat');
    $xml = wxSignedXml([
        'appid' => 'wx_pt', 'mch_id' => '1900pt', 'nonce_str' => bin2hex(random_bytes(8)),
        'out_trade_no' => (string)$r['order_no'], 'total_fee' => '100000',
        'result_code' => 'SUCCESS', 'return_code' => 'SUCCESS', 'transaction_id' => '4200BAD1',
    ], $key);
    $xml = str_replace('><sign><![CDATA[', '><sign><![CDATA[0', $xml); // 篡改签名
    $resp = httpPost(BASE . '/v2.php?_r=platform/site/pay-notify/wechat', $xml, 'text/xml');
    assert_true(str_contains($resp, 'FAIL') && str_contains($resp, '签名错误'), '篡改签名应 FAIL：' . $resp);
    $order = Db::first('SELECT pay_status FROM orders WHERE order_no = ?', [(string)$r['order_no']]);
    assert_same(0, (int)$order['pay_status'], '验签失败不应落账');
});

test('支付宝回调（HTTP）：RSA2 合法签名落账 + success 文本', function () {
    [$planId, $tenantId] = ptFixture();
    $ptOpts = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    if ($cnf = \MiniT\opensslConf()) {
        $ptOpts['config'] = $cnf; // Windows CLI openssl 默认 config 缺失时显式注入（见 lib.php opensslConf）
    }
    $priv = openssl_pkey_new($ptOpts);
    $exportOpts = $cnf ? ['config' => $cnf] : []; // export 同样读 config（OpenSSL 3 Windows CLI）
    openssl_pkey_export($priv, $privPem, null, $exportOpts);
    // OpenSSL 3 默认导出 PKCS#8（BEGIN PRIVATE KEY），通用提取 base64 body
    if (!preg_match('/-----BEGIN [A-Z ]+-----\s*(.+?)\s*-----END [A-Z ]+-----/s', $privPem, $m)) {
        throw new RuntimeException('测试私钥导出失败');
    }
    $privBody = str_replace(["\n", "\r"], '', $m[1]);
    $pubDetails = openssl_pkey_get_details($priv);
    // 存 SPKI DER 的 base64 body（verifySign 按 PUBLIC KEY 模板重拼，与真实后台存储格式一致）
    $pubBody = trim(str_replace(["-----BEGIN PUBLIC KEY-----", "-----END PUBLIC KEY-----", "\n", "\r"], '', $pubDetails['key']));
    setSetting('alipay_app_id', '2021pt');
    setSetting('alipay_private_key', $privBody);
    setSetting('alipay_public_key', $pubBody);
    $r = ptOrder($tenantId, $planId, 'yearly', 'alipay');

    $params = [
        'app_id' => '2021pt',
        'trade_status' => 'TRADE_SUCCESS',
        'out_trade_no' => (string)$r['order_no'],
        'trade_no' => '2021PTALI' . random_int(100000, 999999),
        'total_amount' => '1000.00',
        'sign_type' => 'RSA2',
    ];
    // 签名数据须与支付宝回调验签一致：剔除 sign_type 后排序拼接
    $signParams = $params;
    unset($signParams['sign_type']);
    ksort($signParams);
    $data = implode('&', array_map(fn($k) => $k . '=' . $signParams[$k], array_keys($signParams)));
    openssl_sign($data, $sig, $privPem, OPENSSL_ALGO_SHA256);
    $params['sign'] = base64_encode($sig);
    $resp = httpPost(BASE . '/v2.php?_r=platform/site/pay-notify/alipay', http_build_query($params), 'application/x-www-form-urlencoded');
    assert_true(str_contains($resp, '|success'), '应答应为 success：' . $resp);
    $order = Db::first('SELECT * FROM orders WHERE order_no = ?', [(string)$r['order_no']]);
    assert_same(1, (int)$order['pay_status'], '回调后订单应已付');
});

test('支付宝回调（HTTP）：非成功态回 success 且不落账；篡改签名回 fail', function () {
    [$planId, $tenantId] = ptFixture();
    $r = ptOrder($tenantId, $planId, 'yearly', 'alipay');
    $mk = function (array $overrides) use ($r): array {
        $params = array_merge([
            'app_id' => '2021pt', 'trade_status' => 'TRADE_FINISHED',
            'out_trade_no' => (string)$r['order_no'], 'trade_no' => '2021CLOSE1',
            'total_amount' => '1000.00', 'sign_type' => 'RSA2',
        ], $overrides);
        return $params;
    };
    // 非成功态：需要合法签名才能走到 trade_status 分支（库里存的是去头 body，重包 PEM 再签）
    $privBody = (string)PlatformSettings::get('alipay_private_key');
    $privPem2 = "-----BEGIN RSA PRIVATE KEY-----\n" . $privBody . "\n-----END RSA PRIVATE KEY-----";
    $sign = function (array $params) use ($privPem2): array {
        $signParams = $params;
        unset($signParams['sign_type']);
        ksort($signParams);
        $data = implode('&', array_map(fn($k) => $k . '=' . $signParams[$k], array_keys($signParams)));
        openssl_sign($data, $sig, $privPem2, OPENSSL_ALGO_SHA256);
        $params['sign'] = base64_encode($sig);
        return $params;
    };
    $closed = $sign($mk([]));
    $respClosed = httpPost(BASE . '/v2.php?_r=platform/site/pay-notify/alipay', http_build_query($closed), 'application/x-www-form-urlencoded');
    assert_true(str_contains($respClosed, '|success'), '非成功态应回 success：' . $respClosed);
    $order = Db::first('SELECT pay_status FROM orders WHERE order_no = ?', [(string)$r['order_no']]);
    assert_same(0, (int)$order['pay_status'], '非成功态不应落账');

    $bad = $mk(['trade_status' => 'TRADE_SUCCESS']);
    $bad['sign'] = 'AAAA' . base64_encode('junk');
    $respBad = httpPost(BASE . '/v2.php?_r=platform/site/pay-notify/alipay', http_build_query($bad), 'application/x-www-form-urlencoded');
    assert_true(str_contains($respBad, '|fail'), '篡改签名应 fail：' . $respBad);
});

test('checkout 页面（HTTP）：GET 渲染套餐与表单', function () {
    $ch = curl_init(BASE . '/v2.php?_r=platform/site/checkout&tenant=demo&plan=pro&period=yearly');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $html = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    assert_same(200, $code, 'checkout 应 200');
    assert_true(str_contains($html, '订阅续费'), '应含标题');
    assert_true(str_contains($html, 'name="create_order"'), '应含下单表单');
    assert_true(str_contains($html, 'name="pay_method"'), '应含支付方式选择');
});

test('checkout 回跳（HTTP）：已支付订单 paid=1 展示成功', function () {
    [$planId, $tenantId] = ptFixture();
    $r = ptOrder($tenantId, $planId, 'yearly', 'wechat');
    PaymentService::simulatePay((string)$r['order_no']);
    $ch = curl_init(BASE . '/v2.php?_r=platform/site/checkout&tenant=pt&order_no=' . urlencode((string)$r['order_no']) . '&paid=1');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $html = (string)curl_exec($ch);
    curl_close($ch);
    assert_true(str_contains($html, '支付成功'), '已付订单回跳应展示成功');
});

test('默认回调地址协议探测（D1 路径 B）：对齐旧站 buildSiteUrl', function () {
    // 反射调用私有 defaultNotifyUrl，验证四种 https 信号 + http 回退（D1 路径 B 不写死，按请求域名动态拼）
    $wx = new ReflectionMethod(WechatPay::class, 'defaultNotifyUrl');
    $wx->setAccessible(true);
    $ali = new ReflectionMethod(Alipay::class, 'defaultNotifyUrl');
    $ali->setAccessible(true);

    $keys = ['REQUEST_SCHEME', 'HTTPS', 'SERVER_PORT', 'HTTP_X_FORWARDED_PROTO', 'HTTP_HOST'];
    $saved = [];
    foreach ($keys as $k) {
        $saved[$k] = $_SERVER[$k] ?? null;
    }
    $set = static function (array $srv) use ($keys): void {
        foreach ($keys as $k) {
            unset($_SERVER[$k]);
        }
        foreach ($srv as $k => $v) {
            $_SERVER[$k] = $v;
        }
    };
    try {
        $httpsCases = [
            'REQUEST_SCHEME=https' => ['REQUEST_SCHEME' => 'https', 'HTTP_HOST' => 'pay.example.com'],
            'HTTPS=on' => ['REQUEST_SCHEME' => 'http', 'HTTPS' => 'on', 'HTTP_HOST' => 'pay.example.com'],
            'SERVER_PORT=443' => ['REQUEST_SCHEME' => 'http', 'SERVER_PORT' => '443', 'HTTP_HOST' => 'pay.example.com'],
            'X-Forwarded-Proto=https' => ['REQUEST_SCHEME' => 'http', 'HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_HOST' => 'pay.example.com'],
            'X-Forwarded-Proto=https,http' => ['REQUEST_SCHEME' => 'http', 'HTTP_X_FORWARDED_PROTO' => 'https,http', 'HTTP_HOST' => 'pay.example.com'],
        ];
        foreach ($httpsCases as $label => $srv) {
            $set($srv);
            assert_same('https://pay.example.com/v2.php?_r=platform/site/pay-notify/wechat', (string)$wx->invoke(null), "微信 https：$label");
            assert_same('https://pay.example.com/v2.php?_r=platform/site/pay-notify/alipay', (string)$ali->invoke(null), "支付宝 https：$label");
        }
        // http 正常场景
        $set(['REQUEST_SCHEME' => 'http', 'HTTP_HOST' => 'pay.example.com']);
        assert_same('http://pay.example.com/v2.php?_r=platform/site/pay-notify/wechat', (string)$wx->invoke(null), '微信 http 保持 http');
        assert_same('http://pay.example.com/v2.php?_r=platform/site/pay-notify/alipay', (string)$ali->invoke(null), '支付宝 http 保持 http');
        // HTTPS=off 不强升 https
        $set(['REQUEST_SCHEME' => 'http', 'HTTPS' => 'off', 'HTTP_HOST' => 'pay.example.com']);
        assert_true(str_starts_with((string)$wx->invoke(null), 'http://'), 'HTTPS=off 不升 https');
        // CLI / 无 host 回退 localhost
        $set([]);
        assert_same('http://localhost/v2.php?_r=platform/site/pay-notify/wechat', (string)$wx->invoke(null), '无 host 回退 localhost');
    } finally {
        foreach ($keys as $k) {
            if ($saved[$k] === null) {
                unset($_SERVER[$k]);
            } else {
                $_SERVER[$k] = $saved[$k];
            }
        }
    }
});

exit(run());
